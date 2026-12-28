# Local development shortcuts for the Compose stack. In a checkout, Compose also loads
# docker-compose.override.yml, so the image is built from this working copy.
#
# Optional: HTTP_PORT=8090 make up        publish nginx on another port (default 8080)
#           COMPOSE_PROFILES=https make up also start Caddy for HTTPS

COMPOSE := docker compose
HTTP_PORT ?= 8080
export HTTP_PORT

.DEFAULT_GOAL := help
.PHONY: help up up-fresh down restart ps logs

help: ## List the targets
	@grep -E '^[a-z-]+:.*## ' $(MAKEFILE_LIST) | awk 'BEGIN { FS = ":.*## " } { printf "  make %-10s %s\n", $$1, $$2 }'

up: ## Build the image from this checkout and start the stack
	$(COMPOSE) up -d --build --wait
	@echo ""
	@echo "  Chat:        http://localhost:$(HTTP_PORT)"
	@echo "  Admin Panel: http://localhost:$(HTTP_PORT)/admin"

up-fresh: ## Like up, but rebuild the image without the build cache
	$(COMPOSE) build --no-cache
	$(MAKE) up

down: ## Stop and remove the containers (volumes and data stay)
	$(COMPOSE) --profile https --profile tools down

restart: ## down, then up, so code changes are built in
	$(MAKE) down
	$(MAKE) up

ps: ## Show the services and their health
	$(COMPOSE) ps

logs: ## Follow the logs, e.g. make logs s=app
	$(COMPOSE) logs -f --tail=100 $(s)
