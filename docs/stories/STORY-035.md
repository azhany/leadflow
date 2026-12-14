# STORY-035 — Add sales human reply composer with ownership guard
**Status:** REVIEW · **Priority:** MUST · **Estimate:** 5 points · **Epic:** EPIC-10 · **Sprint:** SPRINT-07

**Dependencies:** STORY-033, STORY-024

## User story
As a sales user, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Only authenticated sales-owned thread accepts a version-checked, idempotent manual response, dispatched through same adapter.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [x] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [x] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-004, CHAT-005, CHAT-016, CHAT-021, CHAT-022; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.


## Implementation evidence

The claimed sales user can send a version-checked reply and retry a terminal delivery failure from conversation detail. Laravel commits the reply and durable dispatch together and uses the same simulated receipt path as FAQ replies. Feature tests cover anonymous and unclaimed access, stale version, duplicate replay, retry and a delivered human reply. Browser composer acceptance remains pending.
