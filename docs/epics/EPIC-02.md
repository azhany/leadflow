# EPIC-02 — Inbound Channel and Conversation Domain

**Status:** `BACKLOG`  
**Goal:** Implement the simulated inbound channel, authoritative conversation state, approved FAQ baseline and safe sales handoff.  
**Outcome:** Synthetic messages are persisted once, routed conservatively and handed to sales with complete context.

## Business value

This epic groups work that delivers one coherent capability required by the case study or needed to demonstrate reliable engineering.

## Scope

### Included

- Receive and validate simulated inbound messages (STORY-005)
- Make inbound event ingestion idempotent (STORY-006)
- Implement conversation, message and ownership state (STORY-007)
- Manage approved FAQ content and lifecycle (STORY-008)
- Implement deterministic routing and safe baseline replies (STORY-009)
- Create sales handoff records and transfer ownership atomically (STORY-010)

### Excluded

- Anything explicitly listed as a non-goal in the canonical technical specification.
- New infrastructure or agent autonomy that does not improve acceptance evidence.

## Stories

- [STORY-005 — Receive and validate simulated inbound messages](../stories/STORY-005.md) — Sprint 01 / 3 points / MUST
- [STORY-006 — Make inbound event ingestion idempotent](../stories/STORY-006.md) — Sprint 01 / 3 points / MUST
- [STORY-007 — Implement conversation, message and ownership state](../stories/STORY-007.md) — Sprint 01 / 5 points / MUST
- [STORY-008 — Manage approved FAQ content and lifecycle](../stories/STORY-008.md) — Sprint 01 / 3 points / MUST
- [STORY-009 — Implement deterministic routing and safe baseline replies](../stories/STORY-009.md) — Sprint 01 / 5 points / MUST
- [STORY-010 — Create sales handoff records and transfer ownership atomically](../stories/STORY-010.md) — Sprint 01 / 5 points / MUST

## Dependencies

- EPIC-01

## Epic acceptance / exit criteria

- [ ] Valid webhook events are accepted and invalid events have no partial side effects.
- [ ] Duplicate event IDs do not create duplicate processing actions.
- [ ] Only approved FAQ content can be auto-replied.
- [ ] Sales ownership pauses automation and handoffs are transactional.

## Risks and controls

- Risk: optional architecture work delays the required case-study workflow. Control: complete all `MUST` stories in dependency order before `COULD` items.
- Risk: external model availability changes. Control: use provider interfaces, pinned model IDs per run and deterministic test doubles.
- Risk: duplicate delivery creates duplicate business actions. Control: transactional writes, unique constraints and action-commit idempotency.

## Review evidence

- Link the relevant test run, demo recording/screenshots, evaluation output or deployment run when the epic is reviewed.
- Record accepted scope changes in [`../DECISION_LOG.md`](../DECISION_LOG.md).
