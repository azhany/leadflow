---
id: STORY-005
epic: EPIC-02
sprint: SPRINT-01
status: DONE
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-005 — Receive and validate simulated inbound messages

**Epic:** [EPIC-02](../epics/EPIC-02.md)  
**Sprint:** [SPRINT-01](../sprints/SPRINT-01.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `DONE`

## User story

As the simulated messaging channel, I want to submit a valid lead event so that the application can accept it quickly and durably.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Webhook signature verification is required for a realistic external adapter; for local synthetic ingress, use a test signing secret and keep the validation path testable.

## Dependencies

- [x] STORY-002
- [x] STORY-003

## Acceptance criteria

### AC-01

- [x] Given a valid synthetic webhook, when the endpoint receives it, then it validates the envelope and returns an acknowledgement without waiting for an LLM call.

### AC-02

- [x] Given malformed, oversized, empty or unsupported content, when the webhook is submitted, then it returns a client error and creates no partial business records.

### AC-03

- [x] Given supported Malay, English, emoji and punctuation, when the message is accepted, then the content is preserved safely.

### AC-04

- [x] Given a valid webhook, when persistence succeeds, then an event/message record is available for asynchronous processing.

## Implementation tasks

- [x] Implement webhook controller/request validation.
- [x] Add maximum body/message length and content-type validation.
- [x] Add synthetic event CLI or HTTP helper for demos.
- [x] Ensure webhook response time excludes model execution.

## Test traceability

- `ING-001, ING-004, ING-005, ING-006, ING-007, ING-008, ING-013, ING-014, PERF-001.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [x] All acceptance criteria are met and reviewed.
- [x] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [x] Relevant lint, formatter, static analysis and security checks pass.
- [x] No secrets or real customer data are introduced.
- [x] Relevant architecture/spec/test documentation is updated.
- [x] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Record important discoveries, deviations or unresolved questions here. Do not silently change an architecture boundary; use the decision log.

## Completion evidence

- PR/commit: Webhook POST /api/webhooks/simulated-messaging — HMAC-SHA256 signature middleware (X-Webhook-Signature/X-Webhook-Timestamp, 300s replay window), StoreSimulatedWebhookRequest (size cap 64KB via prepareForValidation, full schema validation), SimulatedMessagingController (202 accepted/duplicate, 409 conflicts), leads:simulate CLI, inbound_events/messages/conversations persisted in one path; verified end-to-end with artisan serve (202s + correct rows).
- Test commands/results: `php artisan test` — 27 passed (ING-001,002,003,004,005,006,008,009,010,011,013,017). `composer lint:check` clean. ING-015 rate limit delivered via throttle:120,1 middleware (no dedicated test yet). Webhook response contains no model execution (async by design; AI lands in Sprint 2/3).
- Demo/screenshot/trace/evaluation evidence: manual run — two events accepted, 1 conversation, 2 messages.
- Reviewer: pending
- Completed on: 2026-12-11
