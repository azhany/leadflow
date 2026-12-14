# STORY-040 — Build sample business setup and simple outcomes dashboard
**Status:** BACKLOG · **Priority:** SHOULD · **Estimate:** 3 points · **Epic:** EPIC-11 · **Sprint:** SPRINT-08

**Dependencies:** STORY-037, STORY-039

## User story
As a business operator, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Seed/setup fictional business, preview FAQ and show delivered replies vs handoffs vs failures, no real messaging.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [ ] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [ ] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-002, CHAT-012, CHAT-025; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.
