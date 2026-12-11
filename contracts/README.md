# contracts — versioned API and event schemas

Machine-readable contracts shared by the simulated channel, Laravel and the Go worker.

- `webhook-event.schema.json` — simulated messaging inbound envelope
- `internal-context-response.schema.json` — GET /internal/v1/events/{eventId}/context
- `faq-search-request.schema.json` / `faq-search-response.schema.json` — POST /internal/v1/faq/search
- `action-commit-request.schema.json` / `action-commit-response.schema.json` — POST /internal/v1/conversations/{id}/actions
- `decision.schema.json` — System One typed decision envelope consumed by the policy layer
- `fixtures/` — valid and invalid examples used by contract tests

Compatibility policy: changes are classified backward-compatible or breaking; breaking changes bump the schema version and are documented here. Internal endpoints reject payloads that fail validation before any business side effect is committed.

### Pre-release clarifications (STORY-020, 2026-12-11)

The `faq-search/v1` and `action-commit/v1` schemas were finalised against the
first implementation before any external consumer existed; the only producer
(Go worker) was updated in the same change, so no version bump was required:

- `faq-search/v1` request is event-scoped: `event_id` is required and the
  server derives business scope from the inbound event; `business_id` is an
  optional cross-check. Response adds the `evidence` block (sufficiency
  verdict, threshold, tie/ambiguity flags) and per-candidate `faq_key`.
  `mode=vector|hybrid` are contract-valid but rejected (422) until
  STORY-021/022.
- `action-commit/v1` request now describes the implemented proposal fields
  (`faq_key`, optional `faq_entry_id`/`faq_version` evidence revalidation,
  model/provider/policy/score/decision metadata); `SEND_FAQ_REPLY` requires
  `faq_key`; `RECORD_IGNORED` replaces the never-implemented `NO_ACTION`.
- `faq-search/v1` response gained an optional `diagnostics` block (STORY-022,
  backward-compatible): `requested_mode`, `effective_mode`, `vector_available`,
  `fused`, `notes` — no customer text or PII. `mode=hybrid` degrades to
  full-text with diagnostics while no vector retriever exists; `mode=vector`
  alone is rejected (422) until STORY-021.

Idempotency keys: inbound = provider event ID; outbound reply = conversation + source event + action type; handoff = triggering event ID.

Correlation IDs carried everywhere: `trace_id`, `event_id`, `conversation_id`, `message_id`, `worker_attempt`.

Internal service authentication uses a shared service credential sent as a header (never in URLs or bodies); the concrete header name and rotation procedure are documented in `docs/SECURITY.md`. No credentials are stored in this directory.
