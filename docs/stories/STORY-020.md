---
id: STORY-020
epic: EPIC-05
sprint: SPRINT-04
status: BACKLOG
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-020 — Implement evidence-gated FAQ retrieval

**Epic:** [EPIC-05](../epics/EPIC-05.md)  
**Sprint:** [SPRINT-04](../sprints/SPRINT-04.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As a customer, I want an automatic answer only when approved FAQ evidence supports my question so that the system never guesses business facts.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- The customer response must come from canonical approved text. Retrieval relevance alone does not authorise unsupported generation.

## Dependencies

- [ ] STORY-008
- [ ] STORY-017

## Acceptance criteria

### AC-01

- [ ] Given a FAQ query, when retrieval runs, then only active, approved, current-version entries for the correct business and language are candidates.

### AC-02

- [ ] Given two FAQ records conflict or retrieval evidence is below the calibrated threshold, when evidence validation runs, then the outcome is handoff rather than a guessed answer.

### AC-03

- [ ] Given adequate FAQ evidence is found, when the answer is sent, then the body is the canonical approved answer or an approved fixed template around it.

### AC-04

- [ ] Given the FAQ is deactivated or changed during inference, when the action is committed, then stale evidence is rejected or revalidated.

## Implementation tasks

- [ ] Implement retriever interface and PostgreSQL full-text implementation.
- [ ] Add business/language/approval/version filters.
- [ ] Define evidence sufficiency threshold and tie/conflict policy.
- [ ] Return FAQ IDs and version metadata with decisions.
- [ ] Revalidate FAQ state at action commit.

## Test traceability

- `FAQ-001 through FAQ-012, ROUTE-003, ROUTE-012, E2E-001, E2E-004.`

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
