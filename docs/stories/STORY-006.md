---
id: STORY-006
epic: EPIC-02
sprint: SPRINT-01
status: BACKLOG
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-006 — Make inbound event ingestion idempotent

**Epic:** [EPIC-02](../epics/EPIC-02.md)  
**Sprint:** [SPRINT-01](../sprints/SPRINT-01.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As the application, I want repeated delivery of the same provider event to be harmless so that retries never create duplicate messages or automation runs.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Treat at-least-once delivery as the baseline. Idempotency must be enforced by database constraints, not only an in-memory cache.

## Dependencies

- [ ] STORY-005

## Acceptance criteria

### AC-01

- [ ] Given an event ID not previously seen, when it is accepted, then exactly one logical inbound event and message are persisted.

### AC-02

- [ ] Given the same event ID and same payload are replayed, when they are received, then the API acknowledges the duplicate without creating another message or outbox event.

### AC-03

- [ ] Given the same event ID is reused with a different payload hash, when it is received, then the request is rejected as a conflict and the original event is unchanged.

### AC-04

- [ ] Given distinct provider events refer to the same provider message ID where the channel contract guarantees uniqueness, when deduplication runs, then a second customer-visible action is prevented.

## Implementation tasks

- [ ] Add unique constraints for provider event ID and applicable provider message ID.
- [ ] Persist canonical payload hash.
- [ ] Implement duplicate/conflict handling in one transaction.
- [ ] Record redacted audit metadata for conflicting reuse.

## Test traceability

- `ING-002, ING-003, ING-012, ING-017, E2E-005.`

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
