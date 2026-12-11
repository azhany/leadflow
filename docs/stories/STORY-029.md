---
id: STORY-029
epic: EPIC-08
sprint: SPRINT-06
status: BACKLOG
priority: COULD
story_points: 5
assignee: unassigned
---

# STORY-029 — Implement blue/green release and rehearse rollback

**Epic:** [EPIC-08](../epics/EPIC-08.md)  
**Sprint:** [SPRINT-06](../sprints/SPRINT-06.md)  
**Priority:** `COULD`  
**Estimate:** 5 Fibonacci points  
**Status:** `BACKLOG`

## User story

As an operator, I want a new application slot validated before traffic switches so that a failed release can return to the previous version quickly.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Stretch goal. Do not claim zero-downtime or safe blue/green until DB migrations, worker consumers and shared resources are backward-compatible.

## Dependencies

- [ ] STORY-028

## Acceptance criteria

### AC-01

- [ ] Given blue is active, when a new green version is deployed, then it starts independently and does not receive production traffic before readiness and smoke checks pass.

### AC-02

- [ ] Given green passes checks, when traffic is switched, then the previous slot remains available during the defined observation window.

### AC-03

- [ ] Given post-switch smoke tests or error thresholds fail, when rollback is triggered, then traffic returns to the previous compatible slot.

### AC-04

- [ ] Given a release changes schema or queue payloads, when deployment is planned, then expand/contract migrations and backward-compatible event versioning are used.

### AC-05

- [ ] Given rollback is rehearsed, when the runbook is executed, then application health and core lead workflow are restored and evidence is saved.

## Implementation tasks

- [ ] Implement blue/green slot naming and reverse-proxy switch.
- [ ] Add post-switch health/error checks.
- [ ] Implement rollback script and record previous image digest.
- [ ] Document expand/contract migration and worker compatibility.
- [ ] Run and save rollback drill evidence.

## Test traceability

- `CICD-006 through CICD-015, E2E-010.`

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
