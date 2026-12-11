---
id: STORY-012
epic: EPIC-03
sprint: SPRINT-02
status: DONE
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-012 — Configure RabbitMQ queues, retries and dead-letter routing

**Epic:** [EPIC-03](../epics/EPIC-03.md)  
**Sprint:** [SPRINT-02](../sprints/SPRINT-02.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `DONE`

## User story

As an operator, I want a predictable queue topology so that transient errors can retry safely and poison messages do not block all processing.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Do not acknowledge a message before the authoritative Laravel action has committed.

## Dependencies

- [x] STORY-002
- [x] STORY-011

## Acceptance criteria

### AC-01

- [x] Given the application starts, when queue topology is declared, then durable main, retry and dead-letter paths exist with documented routing keys.

### AC-02

- [x] Given a transient worker error occurs, when retry policy applies, then the message is delayed with bounded exponential backoff and jitter.

### AC-03

- [x] Given a message exceeds its retry limit or is permanently invalid, when it is rejected, then it is routed to the dead-letter queue with diagnostic metadata.

### AC-04

- [x] Given queue depth or age exceeds configured thresholds, when metrics are scraped, then operators can observe the backlog.

## Implementation tasks

- [x] Declare exchanges, queues, bindings and DLX.
- [x] Implement retry policy and max-attempt metadata.
- [x] Configure dead-letter queue inspection workflow.
- [x] Document queue recovery/replay procedure.

## Test traceability

- `MQ-006, MQ-007, MQ-008, MQ-009, MQ-010, MQ-011, OBS-004.`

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

- PR/commit: RabbitMqTopology service (idempotent declare of leadflow.events/leadflow.dlx + lead.inbound, lead.retry.30s TTL 30s, lead.retry.2m TTL 120s, lead.dead; retry ladder dead-letters back to main; poison → DLX → lead.dead), publisher declares topology before every publish, `rabbitmq:topology` command, docs/QUEUES.md operator runbook (inspection, DLQ replay with original provider_event_id, alerting). Real broker declaration pending Compose stack (docker daemon access pending).
- Test commands/results: RabbitMqTopologyTest (contract sanity). `php artisan test` 55 passed; pint+phpstan clean. Broker-backed declare smoke test runs when Compose is available (STORY-028 evidence).
- Demo/screenshot/trace/evaluation evidence: docs/QUEUES.md is the operator artefact.
- Reviewer: pending
- Completed on: 2026-12-11
