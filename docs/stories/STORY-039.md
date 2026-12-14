# STORY-039 — Show all conversations in one sales inbox
**Status:** BACKLOG · **Priority:** SHOULD · **Estimate:** 5 points · **Epic:** EPIC-10 · **Sprint:** SPRINT-08

**Dependencies:** STORY-034, STORY-035

## User story
As a sales user, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** List both bot-active and sales-owned threads with ownership/status, receipt failures and message history; secure pagination.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [ ] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [ ] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-019, CHAT-021, CHAT-024; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.
