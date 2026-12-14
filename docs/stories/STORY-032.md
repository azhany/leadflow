# STORY-032 — Create scoped visitor sessions and shared inbound ingestion
**Status:** DONE · **Priority:** MUST · **Estimate:** 5 points · **Epic:** EPIC-09 · **Sprint:** SPRINT-07

**Dependencies:** STORY-005, STORY-006

## User story
As a synthetic customer, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Opaque expiring synthetic session tokens; same existing webhook/outbox domain logic; cross-session access denied; replay safe.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [x] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [x] Implement minimal API/domain/frontend change behind existing boundaries.
- [x] Add tests for CHAT-001, CHAT-006, CHAT-013, CHAT-014, CHAT-024; retain old `TESTING.md` regressions.
- [x] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.


## Implementation evidence

The browser ingress issues a 24-hour conversation-scoped token and stores its SHA-256 digest. The signed webhook and browser share the inbound event, message and transactional outbox writes. Browser event IDs are namespaced by session and client message ID. Exact replays return the original event ID and changed text conflicts.

- `php artisan test --filter=CustomerSessionTest` — The session tests passed using the deterministic local database. They cover authorization, atomic shared ingestion, replay and event-scoped worker context.
- `php artisan test --filter='WebhookIngestion|SecurityHardening|VerticalSlice|OutboxTest'` — 39 passed, 166 assertions.
