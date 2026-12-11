---
id: STORY-019
epic: EPIC-04
sprint: SPRINT-03
status: BACKLOG
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-019 — Add AI provider resilience and safe degradation

**Epic:** [EPIC-04](../epics/EPIC-04.md)  
**Sprint:** [SPRINT-03](../sprints/SPRINT-03.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As an operator, I want provider timeouts, throttling and outages to degrade safely so that leads are not lost and the system does not retry forever.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Database unavailability is not an AI fallback: do not ACK queue work until the authoritative handoff/action can be committed.

## Dependencies

- [ ] STORY-016
- [ ] STORY-017
- [ ] STORY-018

## Acceptance criteria

### AC-01

- [ ] Given decision inference times out or returns 5xx, when the workflow cannot obtain a valid decision within its deadline, then it creates an `AI_PROVIDER_FAILURE` handoff.

### AC-02

- [ ] Given provider responds with 401/403, when the request fails, then the system raises a configuration alert and does not retry indefinitely.

### AC-03

- [ ] Given provider returns 429, when bounded retry budget is exhausted, then the system hands off rather than silently dropping the lead.

### AC-04

- [ ] Given the summary provider fails after a valid handoff decision, when the handoff is committed, then deterministic summary fallback is used.

### AC-05

- [ ] Given circuit breaker is open, when new work arrives, then policy routes safely without calling the unhealthy provider.

## Implementation tasks

- [ ] Classify provider failures and retryability.
- [ ] Add per-provider deadlines, bounded retries and circuit breaker.
- [ ] Add fake-provider fault injection.
- [ ] Ensure fallback handoff can commit independently of AI provider availability.

## Test traceability

- `DEC-011 through DEC-015, GEN-005, PERF-004, E2E-006, E2E-007.`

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
