---
name: go-agent-runtime
description: Build and maintain the Go asynchronous lead-agent worker, provider adapters, bounded concurrency, context cancellation, typed API clients and graceful shutdown. Use for Go execution runtime tasks. Not for Laravel domain-state mutations or RabbitMQ topology/idempotency design by itself; use the corresponding skills for those.
---

# Go Agent Runtime Skill

## Runtime responsibility

Go is the asynchronous execution/orchestration runtime. It consumes work, loads authoritative context via Laravel's internal API, calls AI providers, validates output and submits a proposed business action. It does not directly mutate Laravel-owned business tables.

## Package layout (suggested)

```text
apps/worker/
  cmd/worker/main.go
  internal/config/
  internal/consumer/
  internal/orchestrator/
  internal/policy/
  internal/providers/decisions/
  internal/providers/chat/
  internal/providers/embeddings/
  internal/clients/laravel/
  internal/telemetry/
  internal/summary/
```

Keep boundaries explicit. Define interfaces around external dependencies rather than abstracting every internal function.

## Required engineering practices

- Use `context.Context` for all operations that can block; propagate cancellation from broker shutdown and request deadlines.
- Use explicit `http.Client` timeouts and sensible per-provider deadlines.
- Limit concurrency with a semaphore/worker pool; coordinate with RabbitMQ prefetch and provider rate limits.
- Bound request/response sizes and read response bodies safely.
- Validate HTTP status before decoding response JSON.
- Decode into typed structures; reject unexpected answer type or enum instead of silently mapping to `OTHER`.
- Never log Authorization headers, full request bodies containing customer text or secret values.
- Return errors with operation and correlation IDs, not credentials or raw headers.
- Use bounded retries with exponential backoff and jitter only for transient errors.
- Make provider clients injectable for tests.
- Handle SIGTERM with graceful consumer cancellation, in-flight completion deadline and channel close.
- Run `gofmt`, `go vet`, unit tests and `go test -race` for concurrent packages.

## Orchestration flow

1. Receive event ID from RabbitMQ.
2. Fetch context from Laravel (event, conversation status/owner/version, history).
3. Stop/record ignored if sales-owned or closed.
4. Apply deterministic pre-checks.
5. Call System One decision provider.
6. Retrieve FAQ candidates when classification allows it.
7. Optionally generate sales summary; use deterministic fallback if unavailable.
8. Submit action to Laravel with source event ID and expected conversation version.
9. ACK only after Laravel confirms durable result or prior idempotent completion.

## Provider adapters

Implement separate interfaces for:

- decision (`POST /api/alpha/decisions`),
- generation (`POST /api/v1/chat/completions`),
- embedding (`POST /api/v1/embeddings`).

Share authentication/configuration where appropriate, but do not force the APIs into a fake single request format. Keep base URL, model ID and timeouts configurable. The OpenRouter key is read from the runtime secret file or approved secret provider, never from a frontend variable.

## Concurrency and stale work

The worker operates on a context snapshot. Include `expected_conversation_version` in the action request. Laravel must re-check status, owner and version atomically. A stale action is not retried as a new action; record it as rejected/stale and ACK only when the internal API confirms the durable result.

## Summary fallback

If the chat model fails, produce a deterministic summary using a bounded sequence of recent customer messages and a reason-specific next action. Do not make handoff depend on successful generation.

## Tests

Use fake decision, generation, embedding, broker and Laravel API clients. Test cancellation, timeouts, malformed responses, concurrency limits, duplicate delivery, stale version, successful commit and graceful shutdown. Never require a paid or free live model for unit tests.
