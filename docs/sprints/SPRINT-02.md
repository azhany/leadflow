# SPRINT-02 — Durable Asynchronous Processing

**Status:** `NOT_STARTED`  
**Timebox:** To be set by the team; use actual capacity and demonstrated velocity.  
**Sprint goal:** Move processing off the webhook path and prove recovery under retries, redelivery and concurrent ownership changes.

## Sprint backlog

| Story | Priority | Points | Dependencies | Status |
|---|---:|---:|---|---|
| [STORY-011 — Implement the transactional outbox](../stories/STORY-011.md) | MUST | 3 | STORY-006 | `BACKLOG` |
| [STORY-012 — Configure RabbitMQ queues, retries and dead-letter routing](../stories/STORY-012.md) | MUST | 3 | STORY-002, STORY-011 | `BACKLOG` |
| [STORY-013 — Build the Go agent worker processing lifecycle](../stories/STORY-013.md) | MUST | 5 | STORY-003, STORY-012 | `BACKLOG` |
| [STORY-014 — Protect action commits with ownership/version checks](../stories/STORY-014.md) | MUST | 5 | STORY-007, STORY-010, STORY-013 | `BACKLOG` |
| [STORY-015 — Implement worker retry, acknowledgement and crash recovery](../stories/STORY-015.md) | MUST | 3 | STORY-012, STORY-013, STORY-014 | `BACKLOG` |

## Suggested execution order

1. **STORY-011 — Implement the transactional outbox:** As the platform, I want inbound persistence and event publication intent committed together so that broker outages do not silently lose work.
2. **STORY-012 — Configure RabbitMQ queues, retries and dead-letter routing:** As an operator, I want a predictable queue topology so that transient errors can retry safely and poison messages do not block all processing.
3. **STORY-013 — Build the Go agent worker processing lifecycle:** As the platform, I want Go workers to consume queued lead events and orchestrate decision/retrieval/action steps with bounded concurrency.
4. **STORY-014 — Protect action commits with ownership/version checks:** As the business application, I want every proposed bot action revalidated at commit time so that concurrent sales takeover cannot be overwritten by a stale AI result.
5. **STORY-015 — Implement worker retry, acknowledgement and crash recovery:** As an operator, I want delivery retries and process crashes to recover without losing work or duplicating customer-visible actions.

## Sprint guardrails

Keep provider calls stubbed. No live model is required to prove queue correctness.

## Sprint review / demo

Full webhook → outbox → RabbitMQ → Go worker → Laravel action-commit path.

## Exit criteria

- [ ] Webhook does not wait for inference.
- [ ] Outbox publication survives broker outages.
- [ ] Worker ACK happens only after Laravel action commit.
- [ ] Crash after commit and redelivery do not duplicate actions.
- [ ] Stale worker results are rejected after sales takeover.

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
