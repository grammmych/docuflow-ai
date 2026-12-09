
.PHONY: up down stop restart build ps logs worker bash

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

worker:
	docker compose exec app php bin/console messenger:consume async -vv

bash:
	docker compose exec app bash
