# EPIC-03 — Reliable Asynchronous Agent Execution

**Status:** `BACKLOG`  
**Goal:** Decouple webhook intake from AI work and make queue processing safe under retries, crashes and concurrency.  
**Outcome:** A Go worker can process queued events and commit exactly one business outcome despite at-least-once delivery.

## Business value

This epic groups work that delivers one coherent capability required by the case study or needed to demonstrate reliable engineering.

## Scope

### Included

- Implement the transactional outbox (STORY-011)
- Configure RabbitMQ queues, retries and dead-letter routing (STORY-012)
- Build the Go agent worker processing lifecycle (STORY-013)
- Protect action commits with ownership/version checks (STORY-014)
- Implement worker retry, acknowledgement and crash recovery (STORY-015)

### Excluded

- Anything explicitly listed as a non-goal in the canonical technical specification.
- New infrastructure or agent autonomy that does not improve acceptance evidence.

## Stories

- [STORY-011 — Implement the transactional outbox](../stories/STORY-011.md) — Sprint 02 / 3 points / MUST
- [STORY-012 — Configure RabbitMQ queues, retries and dead-letter routing](../stories/STORY-012.md) — Sprint 02 / 3 points / MUST
- [STORY-013 — Build the Go agent worker processing lifecycle](../stories/STORY-013.md) — Sprint 02 / 5 points / MUST
- [STORY-014 — Protect action commits with ownership/version checks](../stories/STORY-014.md) — Sprint 02 / 5 points / MUST
- [STORY-015 — Implement worker retry, acknowledgement and crash recovery](../stories/STORY-015.md) — Sprint 02 / 3 points / MUST

## Dependencies

- EPIC-01
- EPIC-02

## Epic acceptance / exit criteria

- [ ] Outbox guarantees publication intent is not lost.
- [ ] RabbitMQ retry and DLQ policies are bounded and observable.
- [ ] Go worker uses authenticated Laravel APIs.
- [ ] Stale and duplicate proposals cannot create duplicate effects.

## Risks and controls

- Risk: optional architecture work delays the required case-study workflow. Control: complete all `MUST` stories in dependency order before `COULD` items.
- Risk: external model availability changes. Control: use provider interfaces, pinned model IDs per run and deterministic test doubles.
- Risk: duplicate delivery creates duplicate business actions. Control: transactional writes, unique constraints and action-commit idempotency.

## Review evidence

- Link the relevant test run, demo recording/screenshots, evaluation output or deployment run when the epic is reviewed.
- Record accepted scope changes in [`../DECISION_LOG.md`](../DECISION_LOG.md).
