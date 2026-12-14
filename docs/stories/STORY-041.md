# STORY-041 — Refresh documentation and end-to-end release verification
**Status:** REVIEW · **Priority:** MUST · **Estimate:** 3 points · **Epic:** EPIC-11 · **Sprint:** SPRINT-08

**Dependencies:** STORY-036, STORY-037, STORY-039

## User story
As a evaluator, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Update README/spec/architecture/tests/demo after implementation, with actual executed evidence and candid limitations.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [x] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [x] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-025; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.


## Implementation evidence

The release walkthrough and Playwright checks now cover the operator setup, draft approval and unified inbox. The Sprint 07 CI audit failure was traced to missing installed packages in the scan job; CI now audits the lockfile. Sprint 08 browser and staging evidence remain pending. See the [Sprint 08 review](../sprints/SPRINT-08.md) for test execution and remaining checks.
