# STORY-032 — Create scoped visitor sessions and shared inbound ingestion
**Status:** BACKLOG · **Priority:** MUST · **Estimate:** 5 points · **Epic:** EPIC-09 · **Sprint:** SPRINT-07

**Dependencies:** STORY-005, STORY-006

## User story
As a synthetic customer, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Opaque expiring synthetic session tokens; same existing webhook/outbox domain logic; cross-session access denied; replay safe.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [ ] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [ ] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-001, CHAT-006, CHAT-013, CHAT-014, CHAT-024; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.
