# STORY-031 — Create the synthetic customer web-chat interface
**Status:** REVIEW · **Priority:** MUST · **Estimate:** 5 points · **Epic:** EPIC-09 · **Sprint:** SPRINT-07

**Dependencies:** STORY-032

## User story
As a synthetic customer, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Customer can type, see pending inbound and delivered bot/human bubbles; refresh/poll without duplicates.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [x] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [x] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-001, CHAT-002, CHAT-004, CHAT-019; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.


## Implementation evidence

The Vue route `/demo/chat` starts and restores a scoped session, keeps a pending outbound-to-server message under its original UUID and polls for customer-visible entries. The browser renders all message text as text. Frontend lint, type-check and production build passed. Browser acceptance remains pending.
