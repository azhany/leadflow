---
id: STORY-024
epic: EPIC-06
sprint: SPRINT-05
status: DONE
priority: SHOULD
story_points: 5
assignee: unassigned
---

# STORY-024 — Build the sales inbox and conversation detail UI

**Epic:** [EPIC-06](../epics/EPIC-06.md)  
**Sprint:** [SPRINT-05](../sprints/SPRINT-05.md)  
**Priority:** `SHOULD`  
**Estimate:** 5 Fibonacci points  
**Status:** `DONE`

## User story

As a sales representative, I want to see assigned handoffs and their conversation context so that I can understand and act on leads quickly.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../ARCHITECTURE.md) and repository [`AGENTS.md`](../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../AGENT_SKILLS.md) before implementation.
- Keep the UI intentionally small. Do not build customer login, full CRM or booking calendar.

## Dependencies

- [ ] STORY-007
- [ ] STORY-010

## Acceptance criteria

### AC-01

- [ ] Given a handoff is created, when an authorised user opens the sales inbox, then the handoff appears with reason, status and creation time.

### AC-02

- [ ] Given a handoff is opened, when the conversation detail view loads, then it shows chronological messages, summary, suggested next action and ownership.

### AC-03

- [ ] Given a sales user claims or closes a conversation, when the action succeeds, then owner/status/version update and an audit event is recorded.

### AC-04

- [ ] Given the user is unauthorised, when they request inbox data, then the API denies access without leaking conversation content.

## Implementation tasks

- [ ] Build Vue 3 + TypeScript inbox list and detail view.
- [ ] Implement authenticated API calls and loading/error states.
- [ ] Add claim/close actions with optimistic concurrency handling.
- [ ] Display summary separately from original transcript.
- [ ] Add accessibility and basic responsive layout checks.

## Test traceability

- `OWN-006 through OWN-013; UI authorization and API feature tests.`

Refer to [`../../../TESTING.md`](../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Implemented an authenticated Vue 3 + TS inbox (`apps/frontend`) and Laravel session API under `/sales/api`: login/session/logout with CSRF, sales-role middleware with audit on 401/403, handoff list, conversation detail (chronological transcript, summary separate, next action, ownership/version), claim/close with optimistic concurrency (409 stale), audit events, and a seeded synthetic sales user + demo handoff. No customer login/CRM/calendar. See DEC-BL-011.

Evidence: `SalesInboxTest` covers AC-01…AC-04 and SEC-019; frontend type-check/lint/build pass; text is escaped via Vue interpolation.

## Completion evidence

- Commands: `php artisan test` (includes `SalesInboxTest`); `npm run lint && npm run type-check && npm run build`.
- Demo: `docs/demo/DEMO.md` §2; `DemoDataSeeder` pre-seeds the inbox handoff.
- Reviewer: pending (self-verified; PR review outstanding)
- Completed on: 2026-12-12
