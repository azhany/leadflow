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
- `internal/telemetry/` — redacted JSON logs and trace-context propagation
- `internal/metrics/` — Prometheus counters for events/actions/provider failures
- `/metrics`, `/healthz`, `/readyz` — private operational endpoints on `:9100`
- `internal/summary/` — sales-summary generation and deterministic fallback

Prerequisites: Go >= 1.22, access to Laravel internal API and RabbitMQ (see root `compose.yaml`).

Tests: `go test ./...` and `go test -race ./...` (test IDs from `TESTING.md` preserved).

`DECISION_PROVIDER=deterministic|openrouter|fake_failure`: deterministic is the default and makes no network calls; `fake_failure` is a demo/test mode that fails closed to an `AI_PROVIDER_FAILURE` handoff without contacting a provider.

See `docs/TECHNICAL_SPEC.md`, `.agents/skills/go-agent-runtime/SKILL.md` before changing behaviour.
