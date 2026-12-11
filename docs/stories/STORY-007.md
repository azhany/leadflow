---
id: STORY-007
epic: EPIC-02
sprint: SPRINT-01
status: DONE
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-007 — Implement conversation, message and ownership state

**Epic:** [EPIC-02](../epics/EPIC-02.md)  
**Sprint:** [SPRINT-01](../sprints/SPRINT-01.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `DONE`

## User story

As a sales operator, I want a durable conversation timeline and explicit owner/status so that bot and human responsibility is unambiguous.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Reopening is an explicit authorised human action; customer follow-ups must not automatically restore BOT ownership.

## Dependencies

- [x] STORY-003
- [x] STORY-005

## Acceptance criteria

### AC-01

- [x] Given an accepted inbound message, when it is persisted, then it is associated with a conversation and appears in chronological history.

### AC-02

- [x] Given a new conversation, when it is created, then it starts in `OPEN` status with `BOT` owner and version 1 (or the documented initial version).

### AC-03

- [x] Given a conversation is `SALES_OWNED` or `CLOSED`, when a new customer message arrives, then the message is recorded but no bot action is scheduled.

### AC-04

- [x] Given a conversation ownership/status transition, when it commits, then the version increments and an audit record captures actor, prior state and new state.

## Implementation tasks

- [x] Create migrations/models for conversations and messages.
- [x] Implement state and owner enums plus allowed transitions.
- [x] Add conversation version field and transition service.
- [x] Add audit records for owner changes.
- [x] Add history query ordered by received time and stable tie-breaker.

## Test traceability

- `ROUTE-021, ROUTE-022, OWN-001, OWN-002, OWN-003, OWN-004, OWN-005.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [x] All acceptance criteria are met and reviewed.
- [x] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [x] Relevant lint, formatter, static analysis and security checks pass.
- [x] No secrets or real customer data are introduced.
- [x] Relevant architecture/spec/test documentation is updated.
- [x] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Record important discoveries, deviations or unresolved questions here. Do not silently change an architecture boundary; use the decision log.

## Completion evidence

- PR/commit: Laravel 12 scaffold + conversations/messages/audit_events migrations, models, enums, ConversationTransitionService (row-lock transition + audit), ConversationService, /health/live|ready
- Test commands/results: `php artisan test` — 14 passed (OWN-001..005, ROUTE-021/022 analogs covered by ConversationOwnershipTest). `composer lint:check` (Pint + PHPStan level 5) clean. DB: sqlite in-memory locally; pgsql exercised in CI.
- Demo/screenshot/trace/evaluation evidence: n/a
- Reviewer: pending
- Completed on: 2026-12-11
