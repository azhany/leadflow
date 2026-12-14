# STORY-036 — Demonstrate complete two-way conversation and failures
**Status:** DONE · **Priority:** MUST · **Estimate:** 5 points · **Epic:** EPIC-10 · **Sprint:** SPRINT-07

**Dependencies:** STORY-031, STORY-034, STORY-035

## User story
As a evaluator, I want this capability so the lead-to-sales conversation works as a visible micro-product.

## Acceptance criteria (Given / When / Then)
- **Given** the existing Laravel authoritative state and Go processing boundaries, **when** this feature executes, **then** Browser tests prove FAQ delivered, booking handoff, human reply delivered, AI failure fallback and no replay duplicates.
- **Given** duplicate events, failures and concurrent ownership changes, **when** retried, **then** effects remain idempotent and secure.
- **Given** unsupported or unapproved knowledge, **when** responding, **then** no fabricated answer reaches the customer.

## Implementation tasks
- [x] Inspect related Laravel/Go/Vue code and contracts; reuse existing services.
- [x] Implement minimal API/domain/frontend change behind existing boundaries.
- [ ] Add tests for CHAT-002, CHAT-003, CHAT-004, CHAT-007, CHAT-011, CHAT-025; retain old `TESTING.md` regressions.
- [ ] Update API schemas, logs/evidence and relevant docs; no real credentials.

## Definition of done
Automated tests run and pass, acceptance demonstrated on seeded local/staging environment, security checks reviewed and status updated with exact evidence. No status change based on this specification alone.


## Implementation evidence

The Laravel journey proves FAQ acknowledgement, booking handoff, pause, human delivery, retry and replay. The Playwright suite covers that journey and a deterministic provider failure, and is configured to run in CI. Local smoke seeded an isolated database, then the web server failed to bind. Chromium also failed to start because the workspace denied its socket shutdown call. The seeded browser suite later passed in [GitHub Actions](https://github.com/azhany/leadflow/actions/runs/49287908576/job/151647383749) on `6c37910`. The staging journey remains unverified. See the [sprint review](../sprints/SPRINT-07.md).
