.DEFAULT_GOAL := help

# Containers run with the host user to keep file ownership on mounted volumes
export UID := $(shell id -u)
export GID := $(shell id -g)

DC  = docker compose
PHP = $(DC) exec php

.PHONY: help build up down sh install install-lowest test lint cs cs-fix stan deps qa smoke smoke-worker recipe docs docs-build docs-translations bc

help: ## Show available targets
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  \033[36m%-16s\033[0m %s\n", $$1, $$2}'

.env:
	cp .env.dist .env

build: .env ## Build the images
	$(DC) build --pull

up: .env ## Start the stack
	$(DC) up --detach --build --wait

down: ## Stop the stack
	$(DC) down --remove-orphans

sh: ## Open a shell in the php container
	$(PHP) bash

install: ## Install Composer dependencies (framework and sandbox)
	$(PHP) composer install
	$(PHP) composer install --working-dir=sandbox

install-lowest: ## Install the lowest versions of the framework dependencies allowed by composer.json
	$(PHP) composer update --prefer-lowest

test: ## Run the test suite
	$(PHP) vendor/bin/phpunit

lint: ## Check the syntax of the core code with the running PHP version
	$(PHP) sh -c "find src -name '*.php' -print0 | xargs -0 -n1 php -l"

cs: ## Check the coding standard
	$(PHP) vendor/bin/php-cs-fixer check --diff

cs-fix: ## Fix the coding standard
	$(PHP) vendor/bin/php-cs-fixer fix

stan: ## Run static analysis
	$(PHP) vendor/bin/phpstan analyse

deps: ## Check that every package used by the code is declared in composer.json
	$(PHP) vendor/bin/composer-require-checker check --config-file=composer-require-checker.json composer.json

qa: lint cs stan deps test ## Run all quality checks

# The optional integrations (Doctrine, Security) are in require-dev: their classes must be found
bc: ## Report the breaks of the public API since the last tag (PHP 8.4 or 8.5: PHP_VERSION=8.4 make up)
	$(PHP) composer install --working-dir=tools/bc-check
	$(PHP) tools/bc-check/vendor/bin/roave-backward-compatibility-check --install-development-dependencies $(BC_ARGS)

recipe: ## Compile the Flex recipe into var/recipes, to publish in Ostrel-php/recipes
	$(PHP) sh -c "rm -rf var/recipes && php recipe/compile.php var/recipes"

docs: .env ## Serve the documentation site on http://localhost:4321/ostrel/
	$(DC) run --rm --service-ports docs sh -c "npm ci && npm run dev -- --host 0.0.0.0"

docs-build: .env ## Build the documentation site and check its links
	$(DC) run --rm docs sh -c "npm ci && npm run build"

docs-translations: .env ## List the translations to update after a change of their English page
	$(DC) run --rm --no-deps --env GITHUB_ACTIONS docs node scripts/check-translations.mjs

smoke: ## Check that the sandbox answers over HTTP
	curl --fail --silent --show-error --retry 10 --retry-delay 1 --retry-all-errors http://localhost:$${HTTP_PORT:-8080}/health
	@echo
	curl --fail --silent --show-error --header 'Content-Type: application/json' --data '{"message":"smoke"}' http://localhost:$${HTTP_PORT:-8080}/echo
	@echo
	curl --fail --silent --show-error --header 'Content-Type: application/json' --header 'Accept: application/xml' --data '{"message":"smoke"}' http://localhost:$${HTTP_PORT:-8080}/echo
	@echo
	curl --silent --show-error --output /dev/null --write-out '%{http_code} %{content_type}\n' --header 'Content-Type: application/json' --data '{"message":""}' http://localhost:$${HTTP_PORT:-8080}/echo | grep '^422 application/problem+json'
	curl --fail --silent --show-error "http://localhost:$${HTTP_PORT:-8080}/numbers?page=2&itemsPerPage=3&sort=-value"
	@echo
	curl --fail --silent --show-error http://localhost:$${HTTP_PORT:-8080}/openapi.json | grep '"openapi":"3.1.2"' > /dev/null
	@echo "OpenAPI document served"

smoke-worker: ## Check that no state leaks between requests in FrankenPHP worker mode (FRANKENPHP_CONFIG="worker ./sandbox/public/index.php 1")
	tests/Worker/smoke.sh
