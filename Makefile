PHP_VERSION ?= 8.3
PROJECT_NAME ?= queue-core
VERSION ?= $$(git rev-parse --verify HEAD)
USER = $(shell id -u)
ARGS = $(filter-out $@,$(MAKECMDGOALS))
DOCKER_RUN = docker run --init -it --rm -u ${USER} -v "$$(pwd):/app" -w /app

# https://marmelab.com/blog/2016/02/29/auto-documented-makefile.html
.PHONY: help
.DEFAULT_GOAL := help

help: ## Display this help screen
	@awk 'BEGIN {FS = ":.*##"; printf "\nUsage:\n  make \033[36m<target>\033[0m\n"} /^[a-zA-Z_-]+:.*?##/ { printf "  \033[36m%-15s\033[0m %s\n", $$1, $$2 } /^##@/ { printf "\n\033[1m%s\033[0m\n", substr($$0, 5) } ' $(MAKEFILE_LIST)

# Спец-правило, чтобы Makefile не ругался на неизвестные команды (аргументы)
%:
	@:

## PHP

-include .docker/php/asdf.mk
-include .docker/php/composer.mk
-include .docker/php/review.mk
-include .docker/php/tests.mk

## AI

-include .agents/agent.mk
#-include .claude/Makefile
#-include .claude/herdr.mk
-include .codex/Makefile
-include .codex/herdr.mk
-include .perplexity/Makefile
-include .perplexity/herdr.mk