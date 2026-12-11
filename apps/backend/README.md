# apps/backend — Laravel control plane

Laravel is the system of record for the lead-response workflow: webhooks, conversations, messages, FAQ content, ownership, handoffs, outbound actions and the transactional outbox. It exposes authenticated internal APIs for the Go worker.

Ownership rules:

- Laravel alone mutates business tables. No other service writes them.
- Go calls authenticated internal endpoints under `/internal/v1/`; it never reaches the database.
- LLM/network calls never happen inside a database transaction.

Prerequisites: PHP >= 8.2 with Composer, PostgreSQL, RabbitMQ (see root `compose.yaml`).

Commands (once scaffolded):

- `composer install` — dependencies
- `php artisan migrate` / `php artisan faq:seed` — schema and synthetic FAQ fixture
- `php artisan test` — PHPUnit feature/unit tests (IDs from `TESTING.md` preserved)

See `docs/TECHNICAL_SPEC.md`, `docs/ARCHITECTURE.md` and `.agents/skills/laravel-control-plane/SKILL.md` before changing behaviour.
