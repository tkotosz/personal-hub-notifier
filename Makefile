# The tasks of notifier. They need only Docker.
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
DEV := docker compose -f compose.dev.yaml
RUN := $(DEV) run --rm --no-TTY

.PHONY: test lint check down

test: ## Behat and PHPUnit against a PostgreSQL of its own (no platform needed)
	$(DEV) build -q notifier-dev
	$(RUN) notifier-dev sh -c 'composer install -q --no-progress && vendor/bin/behat --strict --no-interaction && vendor/bin/phpunit'

lint: ## PHPStan and PHPCS
	$(DEV) build -q notifier-dev
	$(RUN) --no-deps notifier-dev sh -c 'composer install -q --no-progress && vendor/bin/phpstan analyse --no-progress --memory-limit=512M && vendor/bin/phpcs'

check: test lint

down: ## Stop the standalone PostgreSQL
	$(DEV) --profile tools down -v
