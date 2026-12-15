.PHONY: up down stop restart build ps logs worker-logs worker-restart lint bash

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

# Symfony
lint:
	docker compose exec app php bin/console lint:container

# Shell
bash:
	docker compose exec app bash
