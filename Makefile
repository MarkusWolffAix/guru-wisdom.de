# Shortcuts for the local dev container (docker-compose.dev.yml, container guruwisdom-dev, http://localhost:8080).
# Deploying is done with ~/bin/deploy.sh, not here.

DEV := docker compose -f docker-compose.dev.yml
EXEC := docker exec -i guruwisdom-dev

.DEFAULT_GOAL := help
.PHONY: help up down build shell test check psalm cs-fix yii composer

help: ## This help
	@awk 'BEGIN {FS = ":.*?## "} /^[a-zA-Z_-]+:.*?## / {printf "\033[36m%-10s\033[0m %s\n", $$1, $$2}' $(MAKEFILE_LIST)

up: ## Start the dev container
	$(DEV) up -d

down: ## Stop the dev container
	$(DEV) down

build: ## Rebuild the dev image
	$(DEV) build --pull

shell: ## Shell in the dev container
	docker exec -it guruwisdom-dev bash

test: ## Unit tests
	$(EXEC) composer test:unit

check: ## Everything CI checks: tests, Psalm, dependencies, audit
	$(EXEC) composer check

psalm: ## Psalm
	$(EXEC) composer psalm

cs-fix: ## PHP CS Fixer
	$(EXEC) vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.php --diff

yii: ## Yii console, e.g. make yii ARGS="wisdom/clear-cache"
	$(EXEC) ./yii $(ARGS)

composer: ## Composer, e.g. make composer ARGS="outdated"
	$(EXEC) composer $(ARGS)
