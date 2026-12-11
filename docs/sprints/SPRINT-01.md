# SPRINT-01 — Deterministic Lead-Response Vertical Slice

**Status:** `NOT_STARTED`  
**Timebox:** To be set by the team; use actual capacity and demonstrated velocity.  
**Sprint goal:** Deliver the smallest end-to-end business workflow before introducing live AI or broker complexity.

## Sprint backlog

| Story | Priority | Points | Dependencies | Status |
|---|---:|---:|---|---|
| [STORY-005 — Receive and validate simulated inbound messages](../stories/STORY-005.md) | MUST | 3 | STORY-002, STORY-003 | `BACKLOG` |
| [STORY-006 — Make inbound event ingestion idempotent](../stories/STORY-006.md) | MUST | 3 | STORY-005 | `BACKLOG` |
| [STORY-007 — Implement conversation, message and ownership state](../stories/STORY-007.md) | MUST | 5 | STORY-003, STORY-005 | `BACKLOG` |
| [STORY-008 — Manage approved FAQ content and lifecycle](../stories/STORY-008.md) | MUST | 3 | STORY-007 | `BACKLOG` |
| [STORY-009 — Implement deterministic routing and safe baseline replies](../stories/STORY-009.md) | MUST | 5 | STORY-007, STORY-008 | `BACKLOG` |
| [STORY-010 — Create sales handoff records and transfer ownership atomically](../stories/STORY-010.md) | MUST | 5 | STORY-007, STORY-009 | `BACKLOG` |

## Suggested execution order

1. **STORY-005 — Receive and validate simulated inbound messages:** As the simulated messaging channel, I want to submit a valid lead event so that the application can accept it quickly and durably.
2. **STORY-006 — Make inbound event ingestion idempotent:** As the application, I want repeated delivery of the same provider event to be harmless so that retries never create duplicate messages or automation runs.
3. **STORY-007 — Implement conversation, message and ownership state:** As a sales operator, I want a durable conversation timeline and explicit owner/status so that bot and human responsibility is unambiguous.
4. **STORY-008 — Manage approved FAQ content and lifecycle:** As a business administrator, I want FAQ entries to have approval and active states so that the bot can only use sanctioned business information.
5. **STORY-009 — Implement deterministic routing and safe baseline replies:** As a customer, I want routine questions answered from approved FAQ while obvious human-required requests are escalated, even before live AI integration is enabled.
6. **STORY-010 — Create sales handoff records and transfer ownership atomically:** As a sales representative, I want a handoff containing the full conversation, a concise summary, reason and next action so that I can take over without losing context.

## Sprint guardrails

Prefer a deterministic decision fake. Keep this sprint demo runnable without any external model credentials.

## Sprint review / demo

Webhook → persistence → FAQ/policy → handoff, all visible in the database or minimal UI/CLI.

## Exit criteria

- [ ] Routine FAQ returns only canonical approved answer.
- [ ] Booking/custom quote/human/unsupported flows create one handoff.
- [ ] Duplicate event replay has no second business effect.
- [ ] Sales ownership stops further bot replies.

## Sprint retrospective

Fill this section at sprint close:

- What went well:
- What caused rework or blocked progress:
- What should change in the next sprint:
- Stories carried over and why:
- Evidence links (CI runs, reports, traces, screenshots):

## Definition of Done

- All story acceptance criteria in the sprint are met or explicitly carried over with a reason.
- Automated tests are added/updated and the documented relevant test commands pass.
- Security and data-handling rules in `AGENTS.md` remain satisfied.
- Documentation and configuration examples are updated.
- No secret, synthetic test data containing real PII, or unverified benchmark claim is committed.
