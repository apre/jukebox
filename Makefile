DB_CONTAINER := jukebox-mariadb
DB_VOLUME    := jukebox-mariadb-data
DB_IMAGE     := mariadb:11.4
TEST_DB      := jukebox-mariadb-test
export TEST_DB_PORT ?= 3308
PORT         ?= 8000
ENV          := dotenvx run --strict --

.PHONY: help setup run db-up db-down db-shell test lint test-unit test-integration test-mysql test-db test-db-down

help: ## Affiche cette aide
	@grep -E '^[a-z-]+:.*##' $(MAKEFILE_LIST) | sed -E 's/:.*## /\t/' | expand -t 20

setup: ## Installe les outils (asdf) et crée .env
	./bin/setup

run: ## Lance l'application sur http://127.0.0.1:8000
	$(ENV) php -S 127.0.0.1:$(PORT) -t . bin/router.php

db-up: ## Démarre MariaDB, si DB_DRIVER=mysql (schéma importé au premier lancement)
	@docker start $(DB_CONTAINER) >/dev/null 2>&1 || $(ENV) sh -c 'docker run -d --name $(DB_CONTAINER) \
	  -p 127.0.0.1:$$DB_PORT:3306 \
	  -e MARIADB_RANDOM_ROOT_PASSWORD=1 \
	  -e MARIADB_DATABASE="$$DB_NAME" -e MARIADB_USER="$$DB_USER" -e MARIADB_PASSWORD="$$DB_PASS" \
	  -v $(DB_VOLUME):/var/lib/mysql \
	  -v "$(CURDIR)/database/schema.sql:/docker-entrypoint-initdb.d/schema.sql:ro" \
	  $(DB_IMAGE) >/dev/null'
	@for i in $$(seq 60); do \
	  docker exec $(DB_CONTAINER) healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && echo "MariaDB prête." && exit 0; \
	  sleep 1; \
	done; echo "MariaDB ne répond pas : docker logs $(DB_CONTAINER)" >&2; exit 1

db-down: ## Arrête MariaDB (données conservées)
	docker stop $(DB_CONTAINER)

db-shell: ## Ouvre un client SQL sur MariaDB
	docker exec -it $(DB_CONTAINER) sh -c 'mariadb -u"$$MARIADB_USER" -p"$$MARIADB_PASSWORD" "$$MARIADB_DATABASE"'

test: lint test-unit test-integration ## Lance toutes les vérifications

lint: ## Vérifie la syntaxe PHP et JavaScript
	@find . -name '*.php' -not -path './vendor/*' -print0 | xargs -0 -n1 -P4 php -l >/dev/null
	@node --check assets/app.js
	@echo "Syntaxe OK."

test-unit: ## Lance les tests unitaires (sans base)
	vendor/bin/phpunit --testsuite unit --testdox

test-integration: ## Lance les tests sur une base SQLite jetable
	vendor/bin/phpunit --testsuite integration --testdox

test-mysql: test-db ## Lance les mêmes tests sur MariaDB (Docker)
	TEST_DB_DRIVER=mysql vendor/bin/phpunit --testsuite integration --testdox

test-db: ## Démarre la base de test MariaDB (en mémoire, séparée de la base locale)
	@docker inspect $(TEST_DB) >/dev/null 2>&1 || docker run -d --rm --name $(TEST_DB) \
	  -p 127.0.0.1:$(TEST_DB_PORT):3306 --tmpfs /var/lib/mysql \
	  -e MARIADB_RANDOM_ROOT_PASSWORD=1 -e MARIADB_DATABASE=jukebox_test \
	  -e MARIADB_USER=jukebox_test -e MARIADB_PASSWORD=jukebox_test \
	  -v "$(CURDIR)/database/schema.sql:/docker-entrypoint-initdb.d/schema.sql:ro" \
	  $(DB_IMAGE) >/dev/null
	@for i in $$(seq 60); do \
	  docker exec $(TEST_DB) healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1 && exit 0; \
	  sleep 1; \
	done; echo "Base de test muette : docker logs $(TEST_DB)" >&2; exit 1

test-db-down: ## Arrête la base de test MariaDB
	docker stop $(TEST_DB)
