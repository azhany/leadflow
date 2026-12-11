# apps/worker — Go agent runtime

Go is the bounded execution/orchestration runtime. It consumes RabbitMQ events, fetches authoritative context from Laravel's internal API, runs deterministic policy and (from Sprint 3) OpenRouter decision models, and submits proposed actions back to Laravel. It does not own business state.

Layout:

- `cmd/worker/` — entrypoint
- `internal/config/` — environment-only configuration
- `internal/consumer/` — RabbitMQ consume lifecycle (manual ack, bounded prefetch)
- `internal/orchestrator/` — event → context → policy → action pipeline
- `internal/policy/` — deterministic routing policy
- `internal/providers/decisions|chat|embeddings/` — OpenRouter adapters (behind interfaces)
- `internal/clients/laravel/` — typed internal API client
- `internal/telemetry/` — structured logs and metrics
- `internal/summary/` — sales-summary generation and deterministic fallback

Prerequisites: Go >= 1.22, access to Laravel internal API and RabbitMQ (see root `compose.yaml`).

Tests: `go test ./...` and `go test -race ./...` (test IDs from `TESTING.md` preserved).

See `docs/TECHNICAL_SPEC.md`, `.agents/skills/go-agent-runtime/SKILL.md` before changing behaviour.
