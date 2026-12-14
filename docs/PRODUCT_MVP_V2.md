# LeadFlow MVP v2 — AI Chat + Human Takeover
**Status:** Sprint 08 implemented for review. Browser and staging checks are tracked in the sprint reviews.

## Product promise
A small service business publishes approved FAQs. A simulated customer sends a question and **receives** the exact approved answer in the same browser conversation. Booking, custom quotes and uncertainty transfer the conversation to sales; staff can respond in that same thread.

## Golden journey
1. Lead opens `/demo/chat`, creates a synthetic session, asks "Are you open Saturdays?"
2. Laravel accepts an inbound event using the existing ingestion/outbox contract; Go executes policy/AI decisioning.
3. Approved FAQ answer is committed and then delivered through an **idempotent simulated outbound adapter**.
4. Lead sees delivered answer (pending/failed never shown as delivered).
5. Lead asks to book; existing handoff changes owner to SALES. Bot stops.
6. Authenticated sales user claims handoff, replies manually, message travels through same outbound adapter.
7. Lead sees human response. Replays do not duplicate any visible message.

## Architecture changes (incremental)
```mermaid
flowchart LR
Lead[Simulated customer chat] --> Session[Scoped session API]
Session --> Ingest[Existing Laravel inbound+outbox]
Ingest --> MQ[RabbitMQ] --> Go[Existing Go worker]
Go --> Commit[Laravel authoritative action commit]
Commit --> Out[Outbound action + durable dispatch]
Out --> Adapter[Simulated channel adapter + receipt]
Adapter --> Timeline[Session-scoped delivered timeline] --> Lead
Commit --> Sales[Sales handoff / ownership]
Sales --> Inbox[Vue sales inbox + human reply]
Inbox --> Commit
```

Laravel continues to own all business state. Go does not write directly to domain tables. Do not bypass current webhook semantics; extract/reuse ingestion service. Use existing session-authenticated sales API and CSRF.

## API endpoints
- `POST /api/demo/sessions` — returns 201 with session ID, a bearer token and its 24-hour expiry. Rate limited.
- `POST /api/demo/sessions/{id}/messages` — accepts JSON with `client_message_id` (UUID) and `text`. Returns 202 for accepted messages and exact retries, or 409 if the same ID is reused with changed text. Send the token in the Authorization header.
- `GET /api/demo/sessions/{id}/messages?after=cursor` — only this session's ordered inbound + actually delivered outbound messages; polling sufficient.
- `GET /sales/api/conversations` — authenticated sales inbox filter across all conversations.
- `POST /sales/api/conversations/{id}/messages` — sales-owned only, CSRF, stable idempotency key and expected version; commit human response.
- `GET /admin/api/faqs` lists FAQs for administrators. `PUT /admin/api/faqs/{id}/draft` stores proposed content with an expected editorial revision. `POST /admin/api/faqs/{id}/publish` publishes that revision, and `POST /admin/api/faqs/{id}/withdraw` removes the active answer.
- `GET /admin/api/demo-business` returns the approved preview and outcomes. `POST /admin/api/demo-business/sample-facts` adds missing sample entries.
- The sales conversation list accepts an optional `status`, `limit` (up to 100) and `before` cursor. The response returns `next_cursor` for the next page.

## Domain invariants
- `committed`, `pending`, `delivered`, `failed` are distinct states; persist delivery attempts and unique simulated channel receipt.
- Dispatch must recheck ownership/version before delivering bot message; suppress stale bot after takeover.
- Durable retry bounded; worker crash after successful channel receipt must not duplicate delivery.
- Human reply cannot be generated or sent by AI; requires sales auth, owner/version check.
- Opaque customer session token stored as digest, scoped to one synthetic thread, expiring, never in URL/logs.
- Preserve exact approved FAQ wording, draft exclusion, no invented facts, deterministic AI failure handoff.
- Redact PII and secrets; no real customer data or live channel provider.
- Stable conversation cursor, explicit pending/failed states, accessible mobile-friendly UX.

## Done means
E2E browser flow shows delivered bot FAQ, subsequent handoff and delivered human response, with replay, AI failure, late dispatch suppression and authorization tests. Deploy smoke verifies delivery receipt, not merely `outbound_messages` rows.

See [product tests](PRODUCT_TEST_PLAN.md), [new epics](EPICS.md) and [gap analysis](PRODUCT_GAP_ANALYSIS.md).
