# contracts — versioned API and event schemas

Machine-readable contracts shared by the simulated channel, Laravel and the Go worker.

- `webhook-event.schema.json` — simulated messaging inbound envelope
- `internal-context-response.schema.json` — GET /internal/v1/events/{eventId}/context
- `faq-search-request.schema.json` / `faq-search-response.schema.json` — POST /internal/v1/faq/search
- `action-commit-request.schema.json` / `action-commit-response.schema.json` — POST /internal/v1/conversations/{id}/actions
- `decision.schema.json` — System One typed decision envelope consumed by the policy layer
- `fixtures/` — valid and invalid examples used by contract tests

Compatibility policy: changes are classified backward-compatible or breaking; breaking changes bump the schema version and are documented here. Internal endpoints reject payloads that fail validation before any business side effect is committed.

Idempotency keys: inbound = provider event ID; outbound reply = conversation + source event + action type; handoff = triggering event ID.

Correlation IDs carried everywhere: `trace_id`, `event_id`, `conversation_id`, `message_id`, `worker_attempt`.

Internal service authentication uses a shared service credential sent as a header (never in URLs or bodies); the concrete header name and rotation procedure are documented in `docs/SECURITY.md`. No credentials are stored in this directory.
