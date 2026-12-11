---
id: STORY-018
epic: EPIC-04
sprint: SPRINT-03
status: BACKLOG
priority: SHOULD
story_points: 3
assignee: unassigned
---

# STORY-018 — Generate sales summaries with deterministic fallback

**Epic:** [EPIC-04](../epics/EPIC-04.md)  
**Sprint:** [SPRINT-03](../sprints/SPRINT-03.md)  
**Priority:** `SHOULD`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As a sales representative, I want a concise model-generated summary and suggested next action while retaining the source conversation as the authority.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Generative model is not authorised to send customer-facing prices, booking confirmations or policy facts.

## Dependencies

- [ ] STORY-010
- [ ] STORY-016

## Acceptance criteria

### AC-01

- [ ] Given a handoff-worthy conversation, when the summary provider succeeds, then the summary is concise, grounded in recorded messages and accompanied by a suggested next action.

### AC-02

- [ ] Given the model introduces a customer fact not present in the history, when summary validation runs, then the unsupported claim is rejected or the deterministic fallback is used.

### AC-03

- [ ] Given the generative provider fails, times out or returns invalid structured output, when handoff commits, then a deterministic summary is still present.

### AC-04

- [ ] Given any summary is displayed, when sales opens the record, then the original conversation remains accessible and unmodified.

## Implementation tasks

- [ ] Implement OpenRouter Chat Completions client for summary-only use.
- [ ] Version summary prompt and structured output schema.
- [ ] Add deterministic summary fallback.
- [ ] Record model/prompt/usage/latency metadata.
- [ ] Redact unnecessary sensitive data before generation.

## Test traceability

- `GEN-001 through GEN-010, E2E-007, OBS-007.`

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
