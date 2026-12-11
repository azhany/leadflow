---
id: STORY-002
epic: EPIC-01
sprint: SPRINT-00
status: BACKLOG
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-002 — Provide a reproducible Docker Compose development environment

**Epic:** [EPIC-01](../epics/EPIC-01.md)  
**Sprint:** [SPRINT-00](../sprints/SPRINT-00.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As a developer, I want the required local dependencies to start consistently so that the complete vertical slice can be exercised without manually installing infrastructure services.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Do not include real secrets in Compose YAML. Use local-only secret files or a documented developer secret workflow.

## Dependencies

- [ ] STORY-001

## Acceptance criteria

### AC-01

- [ ] Given Docker is available, when the documented compose command is run, then PostgreSQL and RabbitMQ start with health checks and persistent development volumes.

### AC-02

- [ ] Given backend and worker images are configured, when services start, then they can reach dependencies through private Compose networks without publishing database or broker ports publicly by default.

### AC-03

- [ ] Given a dependency is not ready, when an application starts, then readiness remains unhealthy until its required dependency is available.

### AC-04

- [ ] Given the stack is stopped and started again, when it recovers, then persistent database state remains available.

## Implementation tasks

- [ ] Create compose.yaml and development Dockerfiles.
- [ ] Configure PostgreSQL, RabbitMQ, backend, worker and optional frontend profiles.
- [ ] Add health checks, named volumes and private networks.
- [ ] Document reset/seed commands and the difference between liveness and readiness.

## Test traceability

- `Compose config validation.`
- `PERF-005, PERF-006.`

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
