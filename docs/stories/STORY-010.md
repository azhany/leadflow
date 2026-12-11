---
id: STORY-010
epic: EPIC-02
sprint: SPRINT-01
status: BACKLOG
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-010 — Create sales handoff records and transfer ownership atomically

**Epic:** [EPIC-02](../epics/EPIC-02.md)  
**Sprint:** [SPRINT-01](../sprints/SPRINT-01.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `BACKLOG`

## User story

As a sales representative, I want a handoff containing the full conversation, a concise summary, reason and next action so that I can take over without losing context.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Original message history remains authoritative; the summary is only an aid and must never replace the source conversation.

## Dependencies

- [ ] STORY-007
- [ ] STORY-009

## Acceptance criteria

### AC-01

- [ ] Given a handoff-worthy outcome, when Laravel commits it, then exactly one handoff record is created for the triggering event.

### AC-02

- [ ] Given a handoff is created, when sales opens it, then it contains conversation history, reason, summary (deterministic placeholder is acceptable initially) and suggested next action.

### AC-03

- [ ] Given the handoff commits, when conversation state is read, then owner/status are `SALES`/`SALES_OWNED` and the version has incremented.

### AC-04

- [ ] Given a message is already sales-owned, when another inbound message arrives, then it does not create a duplicate handoff unless a distinct, explicitly supported handoff event is required.

## Implementation tasks

- [ ] Create sales_handoffs table/model and reason enum.
- [ ] Implement transactional handoff commit.
- [ ] Capture full history snapshot/reference and next-action placeholder.
- [ ] Set sales owner and status in the same transaction.
- [ ] Add uniqueness constraints for triggering inbound event.

## Test traceability

- `OWN-006, OWN-007, OWN-008, OWN-009, ROUTE-009, E2E-002, E2E-003.`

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
