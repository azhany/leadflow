# STORY-033 — Implement durable simulated outbound delivery adapter
**Status:** BACKLOG · **Priority:** MUST · **Estimate:** 8 points · **Epic:** EPIC-09 · **Sprint:** SPRINT-07

**Dependencies:** STORY-010, STORY-014

## User story
As a business operator, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Committed outbound is dispatched to idempotent simulated channel receipt; attempt/retry/failed state; suppress delayed bot after sales takeover.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [ ] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [ ] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-007, CHAT-008, CHAT-009, CHAT-010, CHAT-021; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.
