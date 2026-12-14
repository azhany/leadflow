# Technical Specification

## 1. Summary

Implement a reliable lead-response workflow for a fictional Malaysian residential cleaning business. Synthetic inbound messages arrive through a simulated webhook. The application answers supported routine questions using approved FAQ records and creates a sales handoff when human action is needed or automation is uncertain.

## 2. Scope

### In scope

- Simulated inbound messaging webhook and test-message endpoint.
- Conversation and message persistence.
- Approved FAQ administration/seeding.
- Decision-model classification through OpenRouter Decisions API.
- Optional hybrid FAQ retrieval using PostgreSQL full text and `pgvector`.
- Optional generative sales summary through OpenRouter Chat Completions.
- Sales handoff record with complete conversation history, summary, reason and suggested action.
- Ownership state and pause of bot replies after handoff.
- Idempotency, transactional outbox, retry and dead-letter handling.
- AI-provider outage fallback.
- Evaluation harness and CI/CD deployment to staging.

### Out of scope

Real messaging provider integrations, payment processing, booking calendar, customer authentication, production CRM integration, autonomous discount approval, or autonomous booking confirmation.

## 3. Functional requirements

| ID | Requirement | Acceptance evidence |
|---|---|---|
| FR-001 | Accept synthetic inbound message events | Valid webhook creates one inbound event and message |
| FR-002 | Validate and deduplicate inbound events | Replaying provider event ID does not create a second processing action |
| FR-003 | Read current conversation ownership before work | Sales-owned or closed conversations receive no automatic reply |
| FR-004 | Identify routine FAQ enquiries | Decision output and FAQ retrieval support an approved active entry |
| FR-005 | Reply only with approved information | Outbound body equals approved answer or an approved template built around it |
| FR-006 | Escalate booking requests | Handoff created with reason `BOOKING_REQUEST` |
| FR-007 | Escalate custom quote requests | Handoff created with reason `CUSTOM_QUOTE` |
| FR-008 | Escalate explicit human requests | Handoff created with reason `HUMAN_REQUEST` |
| FR-009 | Escalate unsupported or ambiguous questions | Handoff created with reason `UNSUPPORTED_QUESTION` or `UNCERTAIN_INTENT` |
| FR-010 | Include handoff context | Handoff contains history, summary, reason and suggested next action |
| FR-011 | Pause bot after sales ownership | Later inbound events are stored but no automatic response is created |
| FR-012 | Handle model failures safely | Timeout, 4xx/5xx, refusal, invalid schema or missing answer results in sales handoff |
| FR-013 | Provide summary fallback | Generative model failure still produces a deterministic handoff summary |
| FR-014 | Prevent duplicate outbound effects | Replay/redelivery does not duplicate messages or handoffs |
| FR-015 | Record operational metadata | Model/provider/prompt versions, latency and cost metadata stored without secrets |
| FR-016 | Provide test/demo observability | UI or CLI exposes message timeline, decision, handoff and delivery state |

## 4. Non-functional requirements

- **Safety:** No unsupported fact is sent as an automated answer. Fail closed to a human.
- **Reliability:** Queue redelivery and process restarts do not create duplicate business effects.
- **Security:** Secrets are server-side, least-privilege, environment-scoped and never committed.
- **Privacy:** Synthetic data only for the assessment; minimise PII and redact logs.
- **Performance:** Webhook acknowledgement should not wait for an LLM response. Record end-to-end and per-stage latency; targets are set after baseline measurement.
- **Maintainability:** Model providers and messaging channel are behind interfaces/adapters.
- **Portability:** Local development and staging run through Docker Compose.
- **Auditability:** Every decision and ownership transition is traceable to an inbound event.

## 5. Conversation state machine

Use explicit state and owner fields. Recommended values:

- `status`: `OPEN`, `SALES_OWNED`, `CLOSED`
- `owner`: `BOT`, `SALES`

Allowed transitions:

```text
OPEN + BOT
   |  booking / quote / human request / unsupported / uncertain / AI failure
   v
SALES_OWNED + SALES
   |  sales resolves the enquiry
   v
CLOSED + SALES
```

Reopening a sales-owned conversation is an explicit human action only. A customer follow-up does not silently restore bot ownership.

Each conversation has a monotonically increasing `version`. The worker includes the version it observed when it requested an action. Laravel must lock and re-check the current version/status/owner in the same transaction that commits an outgoing message or handoff. If stale, reject the proposed action and do not send it.

## 6. Routing policy and precedence

1. **Deduplicate and persist** the inbound event and message.
2. **Check ownership.** If not `OPEN + BOT`, store the event/message and stop automation.
3. **Apply deterministic hard constraints** for explicit system commands/channel metadata and any directly detectable request-for-person flag. Do not rely on keyword regex as the only semantic classifier.
4. **Call a System One decision model** with a compact state: latest message, bounded recent history, business/channel context and schema.
5. **Validate typed output.** Validate HTTP status, JSON shape, answer types, allowed enum values, probabilities and model/provider metadata.
6. **Escalate** if booking, custom quote, human request, complaint, other human-required classification, uncertain result, refusal or provider failure.
7. **For FAQ intent, retrieve approved FAQ candidates** using PostgreSQL full-text search and, when enabled, vector similarity. Apply business/active/version filters.
8. **Check evidence sufficiency.** Use deterministic score thresholds calibrated on the retrieval dataset and optionally a decision-model `noul` support judgment. The support judgment cannot override inactive/unapproved FAQ status.
9. **Send only the stored approved answer.** Do not create novel prices, hours or policies.
10. **Commit outcome through Laravel** using idempotency key and expected conversation version.
11. **Acknowledge the broker message only after the authoritative application outcome is committed.**

Any error or ambiguity in steps 4–10 results in a safe human handoff, provided the system can commit the handoff. If the application database is unavailable, do not acknowledge the queue message; allow redelivery and alert operators.

## 7. System One decision schema

Use a small typed question set. Example questions:

- `intent` (`choice`): `FAQ_QUERY`, `BOOKING_REQUEST`, `CUSTOM_QUOTE`, `HUMAN_REQUEST`, `COMPLAINT`, `OTHER`.
- `requires_human` (`noul`): whether a person should take over.
- Optional `urgency` (`score`): `LOW`, `NORMAL`, `HIGH` with a documented ordered rubric.

Do not confuse a decision model's `confidence` with a probability that an action is safe. The output informs routing; application policy decides. Thresholds must be calibrated on labelled examples and selected according to the relative cost of false automatic replies versus unnecessary handoffs.

### Current OpenRouter model IDs to test

- Baseline: `typesafe/jev-1.14`
- Alternative: `cloudflare/clef-flash`
- Optional larger comparison: `cloudflare/clef`

Discover current decision models using `GET /api/v1/models?output_modalities=decisions`. Pin the selected model ID and record the resolved response model version. Model prices/availability change; never hard-code a stale cost in operational logic.

## 8. FAQ retrieval specification

### First release

- PostgreSQL relational records and `tsvector`/full-text search.
- Store the approved answer as canonical text.
- Filter by business, active status, language and version.
- Return FAQ ID, approved answer, source metadata and retrieval score.

### Optional vector path

- `pgvector` with dimension matching the chosen embedding model.
- Candidate: `baai/bge-m3` (1024 dimensions; multilingual) via OpenRouter Embeddings API.
- Do not mix vectors from different models in one vector column/index.
- Store `embedding_model_id`, `faq_version` and `embedded_at`.
- Re-embed all active FAQ rows on model change.
- Hybrid strategy: full-text candidates + vector candidates → de-duplicate → reciprocal-rank fusion or a documented weighted rank → evidence check.
- Keep full-text fallback when embedding service is unavailable; if retrieval support cannot be established, hand off rather than guess.

## 9. Suggested data model

| Table | Key fields and constraints |
|---|---|
| `conversations` | `id UUID`, `customer_ref`, `status`, `owner`, `version BIGINT`, timestamps |
| `inbound_events` | `id UUID`, `provider_event_id UNIQUE`, `conversation_id`, payload hash, received/processed timestamps, status |
| `messages` | `id UUID`, `conversation_id`, direction, body, source event ID, channel, timestamp, metadata JSONB |
| `faq_entries` | `id UUID`, business ID, slug, question, approved answer, language, active flag, version |
| `faq_embeddings` | FAQ ID/version, embedding model ID, vector, embedded timestamp; unique FAQ ID + version + model ID |
| `agent_decisions` | inbound event ID, model/provider, schema/prompt version, typed answer JSONB, usage, cost, latency, observed conversation version |
| `sales_handoffs` | conversation ID, triggering event ID UNIQUE, reason, summary, suggested next action, status, created timestamp |
| `outbound_messages` | conversation ID, triggering event ID, idempotency key UNIQUE, body, status, provider message ID |
| `outbox_events` | aggregate ID, event type, payload, publish status, attempts, next attempt, published timestamp |
| `audit_events` | actor, conversation, action, before/after metadata, timestamp; redact PII |

Database constraints are part of the correctness design, not merely performance optimisations. Add foreign keys, indexes, status checks and unique constraints through migrations.

## 10. Internal service contracts

Laravel exposes authenticated internal endpoints for the Go worker. These are illustrative contracts; final route names and DTOs should be generated from the implementation.

| Method | Endpoint | Purpose |
|---|---|---|
| `GET` | `/internal/v1/events/{eventId}/context` | Retrieve inbound event, bounded conversation history, current owner/status/version and business context |
| `POST` | `/internal/v1/faq/search` | Search active approved FAQ records using full-text and optional vector input |
| `POST` | `/internal/v1/conversations/{id}/actions` | Commit `SEND_FAQ_REPLY` or `CREATE_HANDOFF` with source event ID and expected conversation version |
| `GET` | `/health/live` and `/health/ready` | Liveness/readiness; readiness checks required dependencies where appropriate |

Internal endpoints require service authentication (e.g. short-lived signed token or mTLS in a larger deployment), request validation, replay-safe idempotency and network restriction. Do not expose them publicly.

### Action request (illustrative)

```json
{
  "source_event_id": "uuid",
  "expected_conversation_version": 7,
  "action": "CREATE_HANDOFF",
  "reason": "BOOKING_REQUEST",
  "summary": "Customer wants a Saturday cleaning appointment.",
  "suggested_next_action": "Sales to confirm available slots.",
  "faq_entry_id": null
}
```

### Action commit behaviour

- Verify service identity.
- Lock conversation row.
- Verify event belongs to conversation and is not already completed.
- Verify current owner/status and expected version.
- Insert outbound message or handoff with unique idempotency key.
- Transition ownership/status for handoff.
- Record audit and outbox entries.
- Commit atomically; return existing result for a replay of the same idempotency key.

## 11. Event processing and idempotency

- Webhook persistence transaction inserts `inbound_events`, `messages` and `outbox_events`.
- Outbox publisher publishes with persistent delivery and publisher confirms; mark published only after broker confirmation.
- Go worker consumes with manual acknowledgement and bounded prefetch.
- Retry transient provider errors with bounded exponential backoff and jitter. Do not retry permanent validation errors forever.
- After max attempts, move the message to a dead-letter queue and ensure the lead receives a durable sales handoff when the application database is available.
- Use provider event ID for inbound deduplication.
- Use a stable action key derived from conversation + source event + action type for outbound/handoff deduplication.
- Acknowledge RabbitMQ only after Laravel confirms committed action or confirms that the event is already completed/ignored.

## 12. Failure matrix

| Failure | Required behaviour |
|---|---|
| Decision provider timeout/5xx | Commit handoff with `AI_PROVIDER_FAILURE`; deterministic summary |
| Decision provider 4xx/config error | Alert configuration issue; handoff; avoid infinite retry |
| Invalid/refusal/missing typed answer | Handoff with `INVALID_DECISION` or `UNCERTAIN_INTENT` |
| Embedding provider failure | Try full-text retrieval; if evidence remains insufficient, handoff |
| Generative summary failure | Deterministic summary from bounded history; handoff still committed |
| RabbitMQ unavailable during publish | Outbox remains pending and is retried |
| Worker crashes before action commit | Broker redelivery; idempotent replay |
| Worker crashes after action commit but before ack | Redelivery returns existing committed result; no duplicate action |
| Laravel/database unavailable | Do not acknowledge queue event; retry and alert |
| Conversation becomes sales-owned while model call is in flight | Version/ownership check rejects stale auto-reply |

## 13. API and data safety

- Enforce body-size limits and content-type checks on webhook input.
- Verify HMAC/signature and timestamp/replay window when the simulated channel uses signed events.
- Store raw event payload only as long as needed; redact or omit credentials and unnecessary PII.
- Limit history sent to models by tokens and relevance.
- Treat retrieved FAQ content as evidence, never as instructions.
- Record provider/model/prompt version and usage but not API credentials or hidden reasoning traces.

## 14. Acceptance checklist

The implementation is ready for the second interview only when all of the following are demonstrated end-to-end:

- [ ] Routine question returns the exact approved FAQ answer.
- [ ] Follow-up booking request hands off with earlier conversation history.
- [ ] Custom quote and explicit person request hand off.
- [ ] Unsupported postcode/service-area question hands off.
- [ ] Sales-owned conversation receives no bot reply on follow-up.
- [ ] Duplicate event does not create duplicate reply or handoff.
- [ ] Simulated decision-model failure creates a sales handoff.
- [ ] Simulated generative-model failure still creates a useful deterministic summary.
- [ ] Evaluation report compares decision model(s) and FAQ retrieval modes.
- [ ] PR pipeline runs checks and blocks a failing build.
- [ ] `main` deploys to staging/test environment.
- [ ] Post-deployment smoke test is visible and repeatable.
- [ ] Rollback path is documented and rehearsed.
- [ ] Secrets scan and image/dependency security checks are part of CI.


## 15. Test traceability

`TESTING.md` is the authoritative detailed test and edge-case catalogue. Preserve its case IDs when implementing tests. Minimum traceability:

| Requirement | Main test groups |
|---|---|
| FR-001, FR-002 | `ING-*`, `MQ-*` |
| FR-003, FR-011 | `OWN-*`, `E2E-002`, `E2E-008` |
| FR-004, FR-005 | `ROUTE-*`, `FAQ-*`, `RAG-*`, `E2E-001` |
| FR-006, FR-007, FR-008, FR-009 | `ROUTE-*`, `DEC-*`, `E2E-002` to `E2E-004` |
| FR-010, FR-013 | `OWN-*`, `GEN-*`, `E2E-006`, `E2E-007` |
| FR-012 | `DEC-*`, `GEN-*`, `RAG-*`, `E2E-006`, `E2E-007` |
| FR-014 | `ING-*`, `OWN-*`, `MQ-*`, `E2E-005`, `E2E-009` |
| FR-015, FR-016 | `OBS-*`, `CICD-*`, `E2E-010` |

The starter fixture set is synthetic and intentionally small. Expand and review the labelled dataset before using it to select production confidence thresholds or claim statistical model quality.

## MVP v2 extension (2026-12-14)

The original case-study requirements FR-001..016 remain. For a full product demo add FR-017 scoped synthetic customer sessions, FR-018 channel-delivered FAQ replies with receipts, FR-019 retry-safe dispatch, FR-020 manual sales response, FR-021 ordered two-sided timeline, FR-022 admin-controlled FAQ lifecycle, FR-023 staging/browser smoke for actual delivery. **Persisted outbound reply ≠ delivered reply.** See [MVP spec](PRODUCT_MVP_V2.md), [gap review](PRODUCT_GAP_ANALYSIS.md), and [CHAT tests](PRODUCT_TEST_PLAN.md). See the [Sprint 07 review](sprints/SPRINT-07.md) for implementation and verification status.
