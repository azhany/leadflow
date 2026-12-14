# STORY-033 — Implement durable simulated outbound delivery adapter
**Status:** REVIEW · **Priority:** MUST · **Estimate:** 8 points · **Epic:** EPIC-09 · **Sprint:** SPRINT-07

**Dependencies:** STORY-010, STORY-014

## User story
As a business operator, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Committed outbound is dispatched to idempotent simulated channel receipt; attempt/retry/failed state; suppress delayed bot after sales takeover.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [x] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [x] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-007, CHAT-008, CHAT-009, CHAT-010, CHAT-021; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.


## Implementation evidence

The existing publisher process drains durable chat deliveries. Laravel locks the conversation before checking current ownership and FAQ evidence. Acknowledgement and transcript publication commit atomically under the outbound message's unique delivery row. Tests cover duplicate dispatch, interruption before commit, replay after receipt, bounded retries and suppressing obsolete bot replies. PostgreSQL and the publisher process must still be exercised together.
