---
id: STORY-015
epic: EPIC-03
sprint: SPRINT-02
status: BACKLOG
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-015 — Implement worker retry, acknowledgement and crash recovery

**Epic:** [EPIC-03](../epics/EPIC-03.md)  
**Sprint:** [SPRINT-02](../sprints/SPRINT-02.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As an operator, I want delivery retries and process crashes to recover without losing work or duplicating customer-visible actions.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Never implement an unbounded retry loop for model provider 401/403, invalid schema or deterministic business errors.

## Dependencies

- [ ] STORY-012
- [ ] STORY-013
- [ ] STORY-014

## Acceptance criteria

### AC-01

- [ ] Given a worker commits the action then crashes before ACK, when RabbitMQ redelivers the event, then the existing action is recognised and no duplicate reply or handoff is created.

### AC-02

- [ ] Given a transient Laravel/database/network error occurs before commit, when the worker fails, then it does not ACK and the message follows bounded retry policy.

### AC-03

- [ ] Given a permanent invalid event or exhausted retry budget occurs, when the worker rejects the message, then it reaches the DLQ and creates an actionable alert.

### AC-04

- [ ] Given graceful shutdown begins, when the worker has uncommitted work, then the event remains recoverable.

## Implementation tasks

- [ ] Implement ACK only after successful authoritative commit.
- [ ] Classify retryable versus permanent failures.
- [ ] Persist/propagate attempt metadata safely.
- [ ] Add crash/restart integration test.
- [ ] Document DLQ inspection and replay.

## Test traceability

- `MQ-012, MQ-013, MQ-014, MQ-015, MQ-016, E2E-009, PERF-007, PERF-008.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Record important discoveries, deviations or unresolved questions here. Do not silently change an architecture boundary; use the decision log.

## Completion evidence

- Pull request / commit:
- Test commands and results:
- Demo / screenshot / trace / evaluation evidence:
- Reviewer:
- Completed on:
