---
id: STORY-011
epic: EPIC-03
sprint: SPRINT-02
status: BACKLOG
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-011 — Implement the transactional outbox

**Epic:** [EPIC-03](../epics/EPIC-03.md)  
**Sprint:** [SPRINT-02](../sprints/SPRINT-02.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As the platform, I want inbound persistence and event publication intent committed together so that broker outages do not silently lose work.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Publisher delivery may be at-least-once. The worker and action commit must remain idempotent.

## Dependencies

- [ ] STORY-006

## Acceptance criteria

### AC-01

- [ ] Given an accepted inbound event, when the database transaction commits, then the inbound message and corresponding outbox event both exist or neither exists.

### AC-02

- [ ] Given RabbitMQ is unavailable, when an inbound event is accepted, then the outbox event remains pending for later publication.

### AC-03

- [ ] Given an outbox event is published successfully, when the publisher runs again, then it does not create an additional logical processing event.

### AC-04

- [ ] Given two publisher instances run concurrently, when they claim pending rows, then a row is not published concurrently without a recoverable lease/claim mechanism.

## Implementation tasks

- [ ] Create outbox_events migration and status fields.
- [ ] Write inbound event and outbox event within one DB transaction.
- [ ] Implement safe batch claiming/locking and publish marking.
- [ ] Add retryable publish error state and metrics.

## Test traceability

- `MQ-001, MQ-002, MQ-003, MQ-004, MQ-005, PERF-006.`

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
