# Docker CLI
HOST_UID := $(shell id -u)
HOST_GID := $(shell id -g)

APP_EXEC := docker compose exec --user $(HOST_UID):$(HOST_GID)
COMPOSER_HOME_DIR := /tmp/composer

.PHONY: up down stop restart build ps logs worker-logs worker-restart lint bash composer console test

# Docker
up:
	docker compose up -d

down:
	docker compose down

stop:
	docker compose stop

restart:
	docker compose restart

build:
	docker compose up -d --build

ps:
	docker compose ps

logs:
	docker compose logs -f

# Worker
worker-logs:
	docker compose logs -f worker

worker-restart:
	docker compose restart worker

# Composer
composer:
	$(APP_EXEC) -e COMPOSER_HOME=$(COMPOSER_HOME_DIR) app composer $(ARGS)

# Symfony
console:
	$(APP_EXEC) app php bin/console $(ARGS)

lint:
	$(APP_EXEC) app php bin/console lint:container

# Testing
test:
	$(APP_EXEC) app php bin/phpunit $(ARGS)

# Shell
bash:
	docker compose exec app bash
