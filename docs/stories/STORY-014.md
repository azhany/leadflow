---
id: STORY-014
epic: EPIC-03
sprint: SPRINT-02
status: BACKLOG
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-014 — Protect action commits with ownership/version checks

**Epic:** [EPIC-03](../epics/EPIC-03.md)  
**Sprint:** [SPRINT-02](../sprints/SPRINT-02.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `BACKLOG`

## User story

As the business application, I want every proposed bot action revalidated at commit time so that concurrent sales takeover cannot be overwritten by a stale AI result.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- This is a critical correctness boundary. A pre-inference ownership check alone is insufficient.

## Dependencies

- [ ] STORY-007
- [ ] STORY-010
- [ ] STORY-013

## Acceptance criteria

### AC-01

- [ ] Given a worker submits an action with an observed conversation version, when the current owner/status/version no longer matches, then Laravel rejects the stale action without creating an outbound message.

### AC-02

- [ ] Given two workers submit the same triggering event, when action commit runs concurrently, then database constraints and transactional locking produce one business effect.

### AC-03

- [ ] Given sales claims the conversation while inference is in flight, when the inference response returns, then the bot action is rejected and sales ownership remains.

### AC-04

- [ ] Given an internal action request lacks valid service authentication, when it is received, then it is rejected without leaking conversation contents.

## Implementation tasks

- [ ] Implement authenticated internal action endpoint.
- [ ] Use row-level locking or compare-and-swap version guard within transaction.
- [ ] Make outbound message and handoff action writes idempotent.
- [ ] Return stable conflict/already-processed response for replay.
- [ ] Audit stale proposal rejection.

## Test traceability

- `OWN-010, OWN-011, OWN-012, OWN-013, ING-016, E2E-008, E2E-009.`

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
