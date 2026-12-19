DC = docker compose

export UID := $(shell id -u)
export GID := $(shell id -g)

PHP = $(DC) exec php

.PHONY: env up down install sh migrate test test-db stan cs cs-fix deptrac qa audit logs

env:
	cp -n .env.example .env || true

up: env
	$(DC) up -d --build

down:
	$(DC) down

install:
	$(PHP) composer install

sh:
	$(PHP) bash

migrate:
	$(PHP) php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration

test: test-db
	$(PHP) vendor/bin/phpunit

test-db:
	$(PHP) php bin/console doctrine:database:create --env=test --if-not-exists --no-interaction
	$(PHP) php bin/console doctrine:migrations:migrate --env=test --no-interaction --allow-no-migration
	$(PHP) php bin/console doctrine:schema:validate --env=test

stan:
	$(PHP) php bin/console cache:warmup --env=dev
	$(PHP) vendor/bin/phpstan analyse --memory-limit=1G

cs:
	$(PHP) vendor/bin/php-cs-fixer fix --dry-run --diff

cs-fix:
	$(PHP) vendor/bin/php-cs-fixer fix

deptrac:
	$(PHP) vendor/bin/deptrac analyse --no-progress
	$(PHP) vendor/bin/deptrac analyse --config-file=deptrac.modules.yaml --cache-file=.deptrac.modules.cache --no-progress

audit:
	$(PHP) composer audit

qa: cs stan deptrac test

logs:
	$(DC) logs -f --tail=100
