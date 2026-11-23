.PHONY: run console qa test cr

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

node-shell:
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) run --rm -i nodejs sh

node-watch:
	@ENV=$(ENV) DOCKER_USER=$(DOCKER_USER) $(DOCKER_COMPOSE) run --rm -i nodejs "npm run watch"

docker-compose-check:
	@$(DOCKER_COMPOSE) version >/dev/null 2>&1 || (echo "Please install docker compose binary or set DOCKER_COMPOSE=\"docker-compose\" for legacy binary" && exit 1)
	@echo "You are using \"$(DOCKER_COMPOSE)\" binary"
	@echo "Current version is \"$$($(DOCKER_COMPOSE) version)\""
