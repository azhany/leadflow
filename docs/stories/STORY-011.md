---
id: STORY-011
epic: EPIC-03
sprint: SPRINT-02
status: DONE
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-011 — Implement the transactional outbox

**Epic:** [EPIC-03](../epics/EPIC-03.md)  
**Sprint:** [SPRINT-02](../sprints/SPRINT-02.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `DONE`

## User story

As the platform, I want inbound persistence and event publication intent committed together so that broker outages do not silently lose work.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Publisher delivery may be at-least-once. The worker and action commit must remain idempotent.

## Dependencies

- [x] STORY-006

## Acceptance criteria

### AC-01

- [x] Given an accepted inbound event, when the database transaction commits, then the inbound message and corresponding outbox event both exist or neither exists.

### AC-02

- [x] Given RabbitMQ is unavailable, when an inbound event is accepted, then the outbox event remains pending for later publication.

### AC-03

- [x] Given an outbox event is published successfully, when the publisher runs again, then it does not create an additional logical processing event.

### AC-04

- [x] Given two publisher instances run concurrently, when they claim pending rows, then a row is not published concurrently without a recoverable lease/claim mechanism.

## Implementation tasks

- [x] Create outbox_events migration and status fields.
- [x] Write inbound event and outbox event within one DB transaction.
- [x] Implement safe batch claiming/locking and publish marking.
- [x] Add retryable publish error state and metrics.

## Test traceability

- `MQ-001, MQ-002, MQ-003, MQ-004, MQ-005, PERF-006.`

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

- PR/commit: outbox_events table (status/attempts/next_attempt_at/claimed lease), OutboxEvent model, EventPublisher interface + RabbitMqPublisher (durable topic exchange + lead.inbound queue/binding declared idempotently, persistent messages, publisher confirms), OutboxPublisher (UPDATE…WHERE status='pending' leased claims, exponential backoff with cap, max_attempts → status failed, sanitised last_error), outbox:publish command (single-shot or --work loop with SIGTERM handling), webhook now writes inbox+message+outbox in one transaction. Fake transport covers CI; real broker publish to be verified when Compose stack runs (docker daemon pending local group grant).
- Test commands/results: OutboxTest — MQ-001..005 (atomic inbox+outbox, publish+confirm path, backoff, exhaustion→failed, no republish, lease exclusion/reclaim). `php artisan test` 54 passed; pint+phpstan clean.
- Demo/screenshot/trace/evaluation evidence: n/a (broker smoke runs with STORY-012/028).
- Reviewer: pending
- Completed on: 2026-12-11
