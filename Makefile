DB_CONTAINER := jukebox-mariadb
DB_VOLUME    := jukebox-mariadb-data
DB_IMAGE     := mariadb:11.4
PORT         ?= 8000
ENV          := dotenvx run --strict --

.PHONY: help setup run db-up db-down db-shell test

help: ## Affiche cette aide
	@grep -E '^[a-z-]+:.*##' $(MAKEFILE_LIST) | sed -E 's/:.*## /\t/' | expand -t 12

setup: ## Installe les outils (asdf) et crée .env
	./bin/setup

run: db-up ## Lance l'application sur http://127.0.0.1:8000
	$(ENV) php -S 127.0.0.1:$(PORT) -t . bin/router.php

db-up: ## Démarre MariaDB (schéma importé au premier lancement)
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

db-shell: ## Ouvre un client SQL
	docker exec -it $(DB_CONTAINER) sh -c 'mariadb -u"$$MARIADB_USER" -p"$$MARIADB_PASSWORD" "$$MARIADB_DATABASE"'

test: ## Vérifie la syntaxe et lance les tests
	@find . -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
	php tests/app_test.php
	node --check assets/app.js
