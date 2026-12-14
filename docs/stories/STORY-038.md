# STORY-038 — Add single-business approved facts configuration
**Status:** REVIEW · **Priority:** SHOULD · **Estimate:** 3 points · **Epic:** EPIC-11 · **Sprint:** SPRINT-08

**Dependencies:** STORY-037

## User story
As a business operator, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Admin changes hours, area and policy through reviewed FAQ facts; no invented business rules.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [x] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [x] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-012, CHAT-017, CHAT-018; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.


## Implementation evidence

Hours, service area and policy are editorial categories in the existing single-business FAQ catalogue. The published hours test verifies exact delivered wording and a separate handoff for unsupported coverage. Existing hard routing rules still apply. See the [Sprint 08 review](../sprints/SPRINT-08.md) for test execution and remaining checks.
