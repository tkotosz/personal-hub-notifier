# The notifier's tasks. `make test` and `make lint` run on their own; `make dev` puts this
# checkout's build into personal-hub's running platform (../personal-hub, or PLATFORM_DIR).
export HOST_UID := $(shell id -u)
export HOST_GID := $(shell id -g)
PLATFORM_DIR ?= ../personal-hub
DEV := docker compose -f compose.dev.yaml
RUN := $(DEV) run --rm --no-TTY
IMAGE := tkotosz/personal-hub-notifier
# This repository's release: personal-hub's compose.yaml pins tkotosz/personal-hub-notifier:<VERSION>
# (a release: bump it, tag vVERSION, push; the image workflow publishes it).
VERSION := 0.2.0
PLATFORM := docker compose --project-directory $(PLATFORM_DIR) -f $(PLATFORM_DIR)/compose.yaml
CONTAINERS := notifier-migrate notifier notifier-worker

.PHONY: image dev dev-stop test lint check down

image: ## Build the release image locally, as the image workflow publishes it ($(IMAGE):$(VERSION))
	docker build -q --target prod -t $(IMAGE):$(VERSION) .

dev: ## Run this checkout's build in personal-hub's running platform instead of the pinned image
	docker build -q --target prod -t $(IMAGE):dev .
	$(PLATFORM) -f $(CURDIR)/compose.platform-dev.yaml up -d --wait $(CONTAINERS)
	$(MAKE) -C $(PLATFORM_DIR) compose-schema

dev-stop: ## Back to the pinned image in personal-hub's platform
	$(PLATFORM) up -d --wait $(CONTAINERS)
	$(MAKE) -C $(PLATFORM_DIR) compose-schema

test: ## Behat and PHPUnit against a PostgreSQL of its own (no platform needed)
	$(DEV) build -q notifier-dev
	$(RUN) notifier-dev sh -c 'composer install -q --no-progress && vendor/bin/behat --strict --no-interaction && vendor/bin/phpunit'

lint: ## PHPStan and PHPCS
	$(DEV) build -q notifier-dev
	$(RUN) --no-deps notifier-dev sh -c 'composer install -q --no-progress && vendor/bin/phpstan analyse --no-progress --memory-limit=512M && vendor/bin/phpcs'

check: test lint

down: ## Stop the standalone PostgreSQL
	$(DEV) --profile tools down -v
