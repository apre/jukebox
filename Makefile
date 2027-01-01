DB_CONTAINER := jukebox-mariadb
DB_VOLUME    := jukebox-mariadb-data
DB_IMAGE     := mariadb:11.4
TEST_DB      := jukebox-mariadb-test
export TEST_DB_PORT ?= 3308
PORT         ?= 8000
AUDIO_WORKER := jukebox-audio-worker
AUDIO_SECRET := jukebox-audio-secret
# Adresse du site pour le conteneur audio : en HTTPS, sauf s'il est sur cette machine.
JUKEBOX_URL  ?= http://localhost:$(PORT)
# Réglage lu comme le fait l'application : environnement, puis config.php, puis valeur par défaut.
config        = $$(php -r 'require "connect_inc.php"; echo config_value($$argv[1], $$argv[2] ?? "");' $(1))

.PHONY: help setup run migrate db-up db-down db-shell audio-worker audio-worker-once audio-worker-stop test lint test-unit test-worker test-integration test-mysql test-db test-db-down

help: ## Affiche cette aide
	@grep -E '^[a-z-]+:.*##' $(MAKEFILE_LIST) | sed -E 's/:.*## /\t/' | expand -t 20

setup: ## Installe les outils (asdf) et crée config.php
	./bin/setup

run: ## Lance l'application, avec un QR code pour le téléphone (LAN=0 : en local seulement)
	@PORT=$(PORT) ./bin/serve

migrate: ## Met à jour le schéma de la base (automatique avec SQLite)
	./bin/admin migrate

db-up: ## Démarre MariaDB, si DB_DRIVER=mysql (puis : make migrate)
	@docker start $(DB_CONTAINER) >/dev/null 2>&1 || { \
	  user="$(call config,DB_USER)"; pass="$(call config,DB_PASS)"; \
	  [ -n "$$user" ] && [ -n "$$pass" ] || { echo "Renseigne DB_USER et DB_PASS dans config.php." >&2; exit 1; }; \
	  docker run -d --name $(DB_CONTAINER) \
	    -p "127.0.0.1:$(call config,DB_PORT 3306):3306" \
	    -e MARIADB_RANDOM_ROOT_PASSWORD=1 \
	    -e MARIADB_DATABASE="$(call config,DB_NAME jukebox)" -e MARIADB_USER="$$user" -e MARIADB_PASSWORD="$$pass" \
	    -v $(DB_VOLUME):/var/lib/mysql \
	    $(DB_IMAGE) >/dev/null; }
	@for i in $$(seq 60); do \
	  docker exec $(DB_CONTAINER) healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && echo "MariaDB prête." && exit 0; \
	  sleep 1; \
	done; echo "MariaDB ne répond pas : docker logs $(DB_CONTAINER)" >&2; exit 1

db-down: ## Arrête MariaDB (données conservées)
	docker stop $(DB_CONTAINER)

db-shell: ## Ouvre un client SQL sur MariaDB
	docker exec -it $(DB_CONTAINER) sh -c 'mariadb -u"$$MARIADB_USER" -p"$$MARIADB_PASSWORD" "$$MARIADB_DATABASE"'

# Lance le conteneur : disque en lecture seule, audio en clair en mémoire seulement.
# Le jeton passe par l'environnement : il n'apparaît pas dans la liste des processus.
define run_audio_worker
	docker build -t $(AUDIO_WORKER) --build-arg YTDLP_DATE=$$(date +%F) -f worker/Dockerfile .
	@export AUDIO_WORKER_TOKEN="$${AUDIO_WORKER_TOKEN:-$(call config,AUDIO_WORKER_TOKEN)}" JUKEBOX_URL="$(JUKEBOX_URL)"; \
	  [ -n "$$AUDIO_WORKER_TOKEN" ] || { echo "Renseigne AUDIO_WORKER_TOKEN (openssl rand -hex 32), dans config.php ou dans l'environnement." >&2; exit 1; }; \
	  case "$$JUKEBOX_URL" in http://localhost*|http://127.0.0.1*) network=host ;; *) network=bridge ;; esac; \
	  docker run $(1) --network "$$network" \
	    --read-only --cap-drop ALL --security-opt no-new-privileges \
	    --tmpfs /work:size=250m,uid=1000,gid=1000,mode=700 \
	    -v $(AUDIO_SECRET):/data \
	    -e AUDIO_WORKER_TOKEN -e JUKEBOX_URL -e WORKER_PAUSE \
	    $(AUDIO_WORKER) $(2)
endef

audio-worker: ## Construit et démarre le conteneur audio (JUKEBOX_URL=https://… s'il est ailleurs)
	@docker rm -f $(AUDIO_WORKER) >/dev/null 2>&1 || true
	$(call run_audio_worker,-d --name $(AUDIO_WORKER) --restart unless-stopped,)
	@echo "Journaux : docker logs -f $(AUDIO_WORKER)"

audio-worker-once: ## Prépare les titres en attente puis s'arrête, pour cron
	$(call run_audio_worker,--rm --name $(AUDIO_WORKER)-once,--once)

audio-worker-stop: ## Arrête le conteneur audio (secret conservé)
	docker rm -f $(AUDIO_WORKER)

test: lint test-unit test-worker test-integration ## Lance toutes les vérifications

lint: ## Vérifie la syntaxe PHP et JavaScript
	@find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 -P4 php -l >/dev/null
	@for file in assets/*.js sw.js worker/*.mjs; do node --check "$$file" || exit 1; done
	@echo "Syntaxe OK."

test-unit: ## Lance les tests unitaires (sans base)
	vendor/bin/phpunit --testsuite unit --testdox

test-worker: ## Lance les tests du conteneur audio (Node, faux yt-dlp, sans réseau)
	node --test tests/worker/*.test.mjs

test-integration: ## Lance les tests sur une base SQLite jetable
	vendor/bin/phpunit --testsuite integration --testdox

test-mysql: test-db ## Lance les mêmes tests sur MariaDB (Docker)
	TEST_DB_DRIVER=mysql vendor/bin/phpunit --testsuite integration --testdox

test-db: ## Démarre la base de test MariaDB (en mémoire, séparée de la base locale)
	@docker inspect $(TEST_DB) >/dev/null 2>&1 || docker run -d --rm --name $(TEST_DB) \
	  -p 127.0.0.1:$(TEST_DB_PORT):3306 --tmpfs /var/lib/mysql \
	  -e MARIADB_RANDOM_ROOT_PASSWORD=1 -e MARIADB_DATABASE=jukebox_test \
	  -e MARIADB_USER=jukebox_test -e MARIADB_PASSWORD=jukebox_test \
	  $(DB_IMAGE) >/dev/null
	@for i in $$(seq 60); do \
	  docker exec $(TEST_DB) healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && exit 0; \
	  sleep 1; \
	done; echo "Base de test muette : docker logs $(TEST_DB)" >&2; exit 1

test-db-down: ## Arrête la base de test MariaDB
	docker stop $(TEST_DB)
