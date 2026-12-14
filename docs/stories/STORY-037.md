# STORY-037 — Add approved FAQ draft/edit/approval UI
**Status:** REVIEW · **Priority:** SHOULD · **Estimate:** 5 points · **Epic:** EPIC-11 · **Sprint:** SPRINT-08

**Dependencies:** STORY-008, STORY-036

## User story
As a business operator, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Draft excluded; published current version serves replies; withdrawal mid-flight rejects stale reply; admin only.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [x] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [x] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-017, CHAT-018; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.


## Implementation evidence

The admin API and Vue editor use the existing session and CSRF protection. Drafts are stored separately from the approved answer. The editorial revision guards stale approvals. Tests verify admin-only access, replay, published-answer isolation and a stale-evidence handoff. See the [Sprint 08 review](../sprints/SPRINT-08.md) for test execution and remaining checks.
