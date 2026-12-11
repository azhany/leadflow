---
id: STORY-013
epic: EPIC-03
sprint: SPRINT-02
status: BACKLOG
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-013 — Build the Go agent worker processing lifecycle

**Epic:** [EPIC-03](../epics/EPIC-03.md)  
**Sprint:** [SPRINT-02](../sprints/SPRINT-02.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `BACKLOG`

## User story

As the platform, I want Go workers to consume queued lead events and orchestrate decision/retrieval/action steps with bounded concurrency.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Go orchestrates execution only. It does not directly mutate Laravel-owned business tables.

## Dependencies

- [ ] STORY-003
- [ ] STORY-012

## Acceptance criteria

### AC-01

- [ ] Given a queued event, when a worker receives it, then it fetches authoritative conversation context from Laravel through an authenticated internal API.

### AC-02

- [ ] Given the conversation is no longer bot-owned, when the worker checks context, then it exits without proposing an automatic reply.

### AC-03

- [ ] Given a valid processing result, when the worker completes, then it submits a typed action proposal through the Laravel action-commit API.

### AC-04

- [ ] Given the worker is configured with concurrency and timeout limits, when a burst arrives, then active work remains within those bounds.

### AC-05

- [ ] Given shutdown is signalled, when work is active, then the worker stops taking new deliveries and respects cancellation/deadline policy.

## Implementation tasks

- [ ] Create Go module, config, structured logging and health endpoints.
- [ ] Implement RabbitMQ consumer with manual acknowledgements.
- [ ] Implement Laravel context client and typed internal DTOs.
- [ ] Define DecisionProvider, FAQRetriever and ActionCommitter interfaces.
- [ ] Add bounded concurrency, timeouts and graceful shutdown.

## Test traceability

- `MQ-012, MQ-013, PERF-002, PERF-007, OWN-001.`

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
