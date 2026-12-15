.PHONY: run console qa test cr test-db behat behat-generate

DOCKER_COMPOSE ?= docker compose
# Avoid using root (0:0) as DOCKER_USER, especially in WSL2 environments
# If id -u returns 0, fall back to 1000:1000 to prevent fixuid/PHP-FPM issues
DOCKER_USER ?= $(shell if [ "$$(id -u)" = "0" ]; then echo "1000:1000"; else echo "$$(id -u):$$(id -g)"; fi)
ENV ?= "dev"
# Commande exécutée dans le conteneur php : sans terminal (-T) et sans Xdebug, comme les commandes autorisées dans .claude/settings.json
PHP_EXEC ?= $(DOCKER_COMPOSE) exec -T -e XDEBUG_MODE=off php

init:
	@make -s docker-compose-check
	@if [ "$$(id -u)" = "0" ]; then \
		echo "Running as root (WSL2/Linux) - preparing permissions for Docker containers..."; \
		chmod -R 777 var/ public/ 2>/dev/null || true; \
		chown -R 1000:1000 vendor/ node_modules/ 2>/dev/null || true; \
	fi
	@if [ ! -e compose.override.yml ]; then \
		cp compose.override.dist.yml compose.override.yml; \
	fi
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) run --rm php composer remove-lockfiles-from-gitignore
	#@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) run --rm php composer install --no-interaction --no-scripts
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) run --rm php sh -c 'COMPOSER_PROCESS_TIMEOUT=3600 composer install --no-interaction --no-scripts'
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) run --rm nodejs
	@make -s install
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) up -d

run:
	@make -s up

debug:
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) -f compose.yml -f compose.override.yml -f compose.debug.yml up -d

up:
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) up -d

down:
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) down

install:
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) run --rm php bin/console sylius:install -s default -n

clean:
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) down -v

php-shell:
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) exec php sh

# Console Symfony dans le conteneur PHP 8.3, même si le PHP du poste est plus ancien : make console ARGS='formation:sites:list' (ARGS entre guillemets simples)
console:
	@DOCKER_COMPOSE="$(DOCKER_COMPOSE)" bash scripts/formation/console.sh $(ARGS)

# Contrôles qualité dans le conteneur php (mêmes commandes que scripts/formation/qa.sh et la CI) ; s'arrête au premier échec. ECS en lecture seule (check)
qa:
	@$(PHP_EXEC) vendor/bin/ecs check src tests
	@$(PHP_EXEC) vendor/bin/phpstan analyse --no-progress
	@$(PHP_EXEC) vendor/bin/phpunit tests/Formation

# Tests PHPUnit de la formation dans le conteneur php
test:
	@$(PHP_EXEC) vendor/bin/phpunit tests/Formation

# Préchauffe le cache de développement dans le conteneur php. À lancer après un changement de branche, de configuration, de template ou de traduction :
# la reconstruction du cache prend plus de 30 secondes sur un poste Windows et fait échouer la première requête web (« Maximum execution time of 30 seconds exceeded »)
cr:
	@$(PHP_EXEC) php bin/console cache:warmup

# Behat : le hook doctrine_orm de Sylius VIDE toute la base avant chaque scénario. Il ne doit donc jamais viser sylius_dev :
# l'environnement test et la base sylius_test sont imposés ici (jamais déduits de l'environnement du conteneur), et les transports Messenger
# (RabbitMQ compris) sont remplacés par des transports synchrones ou en mémoire.
BEHAT_ENV = -e APP_ENV=test -e DATABASE_URL=mysql://root@mysql/sylius_test \
	-e MESSENGER_TRANSPORT_DSN=sync:// \
	-e SYLIUS_MESSENGER_TRANSPORT_MAIN_DSN=sync:// -e SYLIUS_MESSENGER_TRANSPORT_MAIN_FAILED_DSN=sync:// \
	-e SYLIUS_MESSENGER_TRANSPORT_CATALOG_PROMOTION_REMOVAL_DSN=sync:// -e SYLIUS_MESSENGER_TRANSPORT_CATALOG_PROMOTION_REMOVAL_FAILED_DSN=sync:// \
	-e SYLIUS_MESSENGER_TRANSPORT_PAYMENT_REQUEST_DSN=sync:// -e SYLIUS_MESSENGER_TRANSPORT_PAYMENT_REQUEST_FAILED_DSN=sync:// \
	-e SALESFORCE_ENABLED=0 -e SALESFORCE_MESSENGER_DSN=in-memory:// -e SALESFORCE_MESSENGER_FAILED_DSN=in-memory://
BEHAT_EXEC = $(DOCKER_COMPOSE) exec -T -e XDEBUG_MODE=off $(BEHAT_ENV) php
# Sans ARGS, make behat lance les deux suites du projet, l'une après l'autre : formation (UI, session symfony) puis formation_api (API de la boutique).
# Les suites de Sylius sont longues et en partie incompatibles avec Behat 4 : avec ARGS, toujours préciser --suite=...
BEHAT_SUITES = formation formation_api

# Prépare la base de test sylius_test : création (directement dans MySQL : doctrine:database:create échoue tant que la base n'existe pas) puis schéma seul
# (pas de fixtures : Behat purge la base avant chaque scénario)
test-db:
	@$(DOCKER_COMPOSE) exec -T mysql mysql -uroot -e "CREATE DATABASE IF NOT EXISTS sylius_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
	@$(BEHAT_EXEC) php bin/console doctrine:schema:update --force

# Lance Behat dans le conteneur php, en environnement test, sur la base sylius_test : make behat ARGS='--suite=ui_viewing_products'
# Le cache de l'environnement test ne se renouvelle pas tout seul (APP_DEBUG=0) : cache:clear le vide et le préchauffe, ce dont les pages de la boutique ont
# besoin (le composant UX LiveComponent lit une table de templates produite au préchauffage). make behat NO_CLEAR=1 saute cette étape.
behat:
	@if [ "$(NO_CLEAR)" != "1" ]; then $(BEHAT_EXEC) php bin/console cache:clear; fi
	@if [ -n "$(ARGS)" ]; then $(BEHAT_EXEC) vendor/bin/behat $(ARGS); \
	else for suite in $(BEHAT_SUITES); do $(BEHAT_EXEC) vendor/bin/behat --suite=$$suite || exit 1; done; fi

# Génère les squelettes de scénarios Behat d'un ticket GitHub (étape « scénarios » du process agentique, pour les tickets étiquetés behat) :
# make behat-generate ISSUE=11 ARGS='--dry-run'. Le texte du ticket est lu avec la CLI GitHub (gh, sur le poste) : voir scripts/formation/behat-generate.sh
behat-generate:
	@DOCKER_COMPOSE="$(DOCKER_COMPOSE)" bash scripts/formation/behat-generate.sh $(ISSUE) $(ARGS)

node-shell:
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) run --rm -i nodejs sh

node-watch:
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) run --rm -i nodejs "npm run watch"

docker-compose-check:
	@$(DOCKER_COMPOSE) version >/dev/null 2>&1 || (echo "Please install docker compose binary or set DOCKER_COMPOSE=\"docker-compose\" for legacy binary" && exit 1)
	@echo "You are using \"$(DOCKER_COMPOSE)\" binary"
	@echo "Current version is \"$$($(DOCKER_COMPOSE) version)\""
