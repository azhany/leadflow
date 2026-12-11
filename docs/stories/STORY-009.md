---
id: STORY-009
epic: EPIC-02
sprint: SPRINT-01
status: BACKLOG
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-009 — Implement deterministic routing and safe baseline replies

**Epic:** [EPIC-02](../epics/EPIC-02.md)  
**Sprint:** [SPRINT-01](../sprints/SPRINT-01.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `BACKLOG`

## User story

As a customer, I want routine questions answered from approved FAQ while obvious human-required requests are escalated, even before live AI integration is enabled.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Do not build a large regex classifier and present it as semantic understanding. This is a safe baseline until the System One adapter is added.

## Dependencies

- [ ] STORY-007
- [ ] STORY-008

## Acceptance criteria

### AC-01

- [ ] Given a known test FAQ question, when the deterministic baseline runs, then it returns the canonical approved answer and records the matching FAQ ID.

### AC-02

- [ ] Given an explicit human request, known booking command or custom-quote command, when routing runs, then human handoff takes precedence over FAQ auto-reply.

### AC-03

- [ ] Given a message cannot be classified safely or no FAQ supports it, when routing completes, then no answer is invented and the outcome is escalation/clarification per the documented policy.

### AC-04

- [ ] Given a mixed-intent message includes a booking request and an FAQ, when routing runs, then the human-required outcome wins and no automatic FAQ reply is sent first.

## Implementation tasks

- [ ] Implement deterministic policy interface with conservative explicit rules.
- [ ] Add fake decision provider for deterministic test fixtures.
- [ ] Implement canonical FAQ answer selection.
- [ ] Record route reason and evidence IDs.
- [ ] Ensure non-matching inputs fail closed.

## Test traceability

- `ROUTE-001 through ROUTE-012, ROUTE-020, FAQ-010, FAQ-011, E2E-001, E2E-002, E2E-003, E2E-004.`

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
