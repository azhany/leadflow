SHELL := /bin/bash
.DEFAULT_GOAL := help

export PATH := $(HOME)/.local/go/bin:$(HOME)/.local/node/bin:$(PATH)

COMPOSE ?= docker compose
PYTHON ?= $(shell [ -x .venv/bin/python ] && echo .venv/bin/python || echo python3)

.PHONY: help ci test lint compose-up compose-down compose-test seed seed-demo smoke reset-db eval-validate eval-routing eval-retrieval contracts-validate deploy-dry-run rollback-dry-run

help: ## Show available targets
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  %-16s %s\n", $$1, $$2}'

ci: lint test contracts-validate eval-validate ## Run the same checks CI runs
	$(PYTHON) evaluation/scripts/evaluate_routing.py --stdout-only --golden-parity

lint: ## Format and static-analysis checks (skip what is not installed)
	@if [ -d apps/backend/vendor ]; then cd apps/backend && composer lint:check; else echo "backend not scaffolded yet, skipping"; fi
	@if [ -f apps/worker/go.mod ]; then cd apps/worker && gofmt -l . && go vet ./...; else echo "worker not scaffolded yet, skipping"; fi
	@if [ -f apps/frontend/package.json ]; then cd apps/frontend && npm run lint && npm run type-check && npm run build; else echo "frontend not scaffolded yet, skipping"; fi

test: ## Run backend, worker and evaluation tests
	@if [ -d apps/backend/vendor ]; then cd apps/backend && php artisan test; else echo "backend not scaffolded yet, skipping"; fi
	@if [ -f apps/worker/go.mod ]; then cd apps/worker && go test -race ./...; else echo "worker not scaffolded yet, skipping"; fi
	@if [ -d evaluation/tests ] && [ -z "$$(find evaluation/tests -name 'test_*.py' -print -quit)" ]; then echo "no python tests yet, skipping"; elif [ -d evaluation/tests ]; then $(PYTHON) -m pytest evaluation/tests; else echo "evaluation not scaffolded yet, skipping"; fi

compose-up: ## Start the development stack (postgres, rabbitmq, backend, worker)
	$(COMPOSE) up -d --build

compose-down: ## Stop the development stack
	$(COMPOSE) down

compose-test: ## Run integration tests against the Compose test profile
	$(COMPOSE) -f compose.yaml -f compose.test.yaml up -d --build --wait
	$(COMPOSE) -f compose.yaml -f compose.test.yaml run --rm integration-tests
	$(COMPOSE) -f compose.yaml -f compose.test.yaml down -v

seed: ## Seed synthetic FAQ, sales user and demo handoff data
	cd apps/backend && php artisan faq:import && php artisan db:seed --force

seed-demo: ## Seed only the pre-built demo handoff dataset
	cd apps/backend && php artisan db:seed --class=DemoDataSeeder --force

smoke: ## Run the synthetic deployment smoke test against the local stack
	scripts/smoke-test.sh

deploy-dry-run: ## Print the staging deployment plan (no Docker calls)
	scripts/deploy-staging.sh --image-tag "${IMAGE_TAG:-localdryrun}" --dry-run

rollback-dry-run: ## Print the rollback plan from the previous manifest
	scripts/rollback.sh --tag "${IMAGE_TAG:-localdryrun}" --dry-run

reset-db: ## Drop and recreate the development database (destructive)
	$(COMPOSE) exec -T postgres sh -c 'psql -v ON_ERROR_STOP=1 -U "$$POSTGRES_USER" -d "$$POSTGRES_DB"' < scripts/reset-dev-schema.sql
	cd apps/backend && php artisan migrate --force && php artisan faq:import && php artisan db:seed --force

eval-validate: ## Validate the labelled routing dataset against its schema
	$(PYTHON) evaluation/scripts/validate_dataset.py

eval-routing: ## Offline routing evaluation (fixture baseline + golden-parity gate)
	$(PYTHON) evaluation/scripts/evaluate_routing.py --golden-parity

eval-retrieval: ## Offline retrieval evaluation (lexical full-text baseline)
	$(PYTHON) evaluation/scripts/evaluate_retrieval.py

contracts-validate: ## Validate contract fixtures against JSON Schemas
	$(PYTHON) contracts/validate_contracts.py
