---
id: STORY-005
epic: EPIC-02
sprint: SPRINT-01
status: BACKLOG
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-005 — Receive and validate simulated inbound messages

**Epic:** [EPIC-02](../epics/EPIC-02.md)  
**Sprint:** [SPRINT-01](../sprints/SPRINT-01.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As the simulated messaging channel, I want to submit a valid lead event so that the application can accept it quickly and durably.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Webhook signature verification is required for a realistic external adapter; for local synthetic ingress, use a test signing secret and keep the validation path testable.

## Dependencies

- [ ] STORY-002
- [ ] STORY-003

## Acceptance criteria

### AC-01

- [ ] Given a valid synthetic webhook, when the endpoint receives it, then it validates the envelope and returns an acknowledgement without waiting for an LLM call.

### AC-02

- [ ] Given malformed, oversized, empty or unsupported content, when the webhook is submitted, then it returns a client error and creates no partial business records.

### AC-03

- [ ] Given supported Malay, English, emoji and punctuation, when the message is accepted, then the content is preserved safely.

### AC-04

- [ ] Given a valid webhook, when persistence succeeds, then an event/message record is available for asynchronous processing.

## Implementation tasks

- [ ] Implement webhook controller/request validation.
- [ ] Add maximum body/message length and content-type validation.
- [ ] Add synthetic event CLI or HTTP helper for demos.
- [ ] Ensure webhook response time excludes model execution.

## Test traceability

- `ING-001, ING-004, ING-005, ING-006, ING-007, ING-008, ING-013, ING-014, PERF-001.`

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
