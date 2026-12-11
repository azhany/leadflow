# Story Index

**Total stories:** 30  
**Initial status:** All `BACKLOG`  
**Completed:** STORY-001, STORY-003, STORY-004, STORY-005, STORY-006, STORY-007, STORY-008, STORY-009, STORY-010, STORY-011, STORY-012, STORY-013, STORY-014, STORY-016, STORY-017, STORY-018, STORY-019, STORY-020, STORY-022, STORY-023, STORY-026 (2026-12-11); STORY-002 implemented, container boot pending docker group access; STORY-015 implemented, live broker redelivery/crash test pending docker access; STORY-021 carried over (COULD stretch, DEC-BL-010)

| Story | Epic | Sprint | Priority | Points | Dependencies |
|---|---|---|---|---:|---|
| [STORY-001 — Create the project repository skeleton](stories/STORY-001.md) | [EPIC-01](epics/EPIC-01.md) | [SPRINT-00](sprints/SPRINT-00.md) | MUST | 2 | — |
| [STORY-002 — Provide a reproducible Docker Compose development environment](stories/STORY-002.md) | [EPIC-01](epics/EPIC-01.md) | [SPRINT-00](sprints/SPRINT-00.md) | MUST | 3 | STORY-001 |
| [STORY-003 — Define versioned API and event contracts](stories/STORY-003.md) | [EPIC-01](epics/EPIC-01.md) | [SPRINT-00](sprints/SPRINT-00.md) | MUST | 3 | STORY-001 |
| [STORY-004 — Establish continuous integration quality gates](stories/STORY-004.md) | [EPIC-01](epics/EPIC-01.md) | [SPRINT-00](sprints/SPRINT-00.md) | MUST | 2 | STORY-001 |
| [STORY-005 — Receive and validate simulated inbound messages](stories/STORY-005.md) | [EPIC-02](epics/EPIC-02.md) | [SPRINT-01](sprints/SPRINT-01.md) | MUST | 3 | STORY-002, STORY-003 |
| [STORY-006 — Make inbound event ingestion idempotent](stories/STORY-006.md) | [EPIC-02](epics/EPIC-02.md) | [SPRINT-01](sprints/SPRINT-01.md) | MUST | 3 | STORY-005 |
| [STORY-007 — Implement conversation, message and ownership state](stories/STORY-007.md) | [EPIC-02](epics/EPIC-02.md) | [SPRINT-01](sprints/SPRINT-01.md) | MUST | 5 | STORY-003, STORY-005 |
| [STORY-008 — Manage approved FAQ content and lifecycle](stories/STORY-008.md) | [EPIC-02](epics/EPIC-02.md) | [SPRINT-01](sprints/SPRINT-01.md) | MUST | 3 | STORY-007 |
| [STORY-009 — Implement deterministic routing and safe baseline replies](stories/STORY-009.md) | [EPIC-02](epics/EPIC-02.md) | [SPRINT-01](sprints/SPRINT-01.md) | MUST | 5 | STORY-007, STORY-008 |
| [STORY-010 — Create sales handoff records and transfer ownership atomically](stories/STORY-010.md) | [EPIC-02](epics/EPIC-02.md) | [SPRINT-01](sprints/SPRINT-01.md) | MUST | 5 | STORY-007, STORY-009 |
| [STORY-011 — Implement the transactional outbox](stories/STORY-011.md) | [EPIC-03](epics/EPIC-03.md) | [SPRINT-02](sprints/SPRINT-02.md) | MUST | 3 | STORY-006 |
| [STORY-012 — Configure RabbitMQ queues, retries and dead-letter routing](stories/STORY-012.md) | [EPIC-03](epics/EPIC-03.md) | [SPRINT-02](sprints/SPRINT-02.md) | MUST | 3 | STORY-002, STORY-011 |
| [STORY-013 — Build the Go agent worker processing lifecycle](stories/STORY-013.md) | [EPIC-03](epics/EPIC-03.md) | [SPRINT-02](sprints/SPRINT-02.md) | MUST | 5 | STORY-003, STORY-012 |
| [STORY-014 — Protect action commits with ownership/version checks](stories/STORY-014.md) | [EPIC-03](epics/EPIC-03.md) | [SPRINT-02](sprints/SPRINT-02.md) | MUST | 5 | STORY-007, STORY-010, STORY-013 |
| [STORY-015 — Implement worker retry, acknowledgement and crash recovery](stories/STORY-015.md) | [EPIC-03](epics/EPIC-03.md) | [SPRINT-02](sprints/SPRINT-02.md) | MUST | 3 | STORY-012, STORY-013, STORY-014 |
| [STORY-016 — Integrate OpenRouter System One Decisions API](stories/STORY-016.md) | [EPIC-04](epics/EPIC-04.md) | [SPRINT-03](sprints/SPRINT-03.md) | MUST | 5 | STORY-013, STORY-026 |
| [STORY-017 — Validate decision outputs and enforce routing policy](stories/STORY-017.md) | [EPIC-04](epics/EPIC-04.md) | [SPRINT-03](sprints/SPRINT-03.md) | MUST | 5 | STORY-009, STORY-016 |
| [STORY-018 — Generate sales summaries with deterministic fallback](stories/STORY-018.md) | [EPIC-04](epics/EPIC-04.md) | [SPRINT-03](sprints/SPRINT-03.md) | SHOULD | 3 | STORY-010, STORY-016 |
| [STORY-019 — Add AI provider resilience and safe degradation](stories/STORY-019.md) | [EPIC-04](epics/EPIC-04.md) | [SPRINT-03](sprints/SPRINT-03.md) | MUST | 3 | STORY-016, STORY-017, STORY-018 |
| [STORY-020 — Implement evidence-gated FAQ retrieval](stories/STORY-020.md) | [EPIC-05](epics/EPIC-05.md) | [SPRINT-04](sprints/SPRINT-04.md) | MUST | 3 | STORY-008, STORY-017 |
| [STORY-021 — Add optional multilingual embeddings and pgvector lifecycle](stories/STORY-021.md) | [EPIC-05](epics/EPIC-05.md) | [SPRINT-04](sprints/SPRINT-04.md) | COULD | 5 | STORY-020, STORY-026 |
| [STORY-022 — Implement hybrid retrieval and ranking evaluation hooks](stories/STORY-022.md) | [EPIC-05](epics/EPIC-05.md) | [SPRINT-04](sprints/SPRINT-04.md) | SHOULD | 3 | STORY-020, STORY-021 |
| [STORY-023 — Build the Python evaluation and benchmarking harness](stories/STORY-023.md) | [EPIC-06](epics/EPIC-06.md) | [SPRINT-04](sprints/SPRINT-04.md) | MUST | 5 | STORY-003, STORY-016, STORY-020 |
| [STORY-024 — Build the sales inbox and conversation detail UI](stories/STORY-024.md) | [EPIC-06](epics/EPIC-06.md) | [SPRINT-05](sprints/SPRINT-05.md) | SHOULD | 5 | STORY-007, STORY-010 |
| [STORY-025 — Add correlated logs, traces and operational metrics](stories/STORY-025.md) | [EPIC-06](epics/EPIC-06.md) | [SPRINT-05](sprints/SPRINT-05.md) | SHOULD | 5 | STORY-011, STORY-013, STORY-016 |
| [STORY-026 — Establish central secrets management and runtime injection](stories/STORY-026.md) | [EPIC-07](epics/EPIC-07.md) | [SPRINT-00](sprints/SPRINT-00.md) | MUST | 3 | STORY-001, STORY-002 |
| [STORY-027 — Harden webhook, internal APIs and AI input handling](stories/STORY-027.md) | [EPIC-07](epics/EPIC-07.md) | [SPRINT-05](sprints/SPRINT-05.md) | MUST | 5 | STORY-005, STORY-014, STORY-026 |
| [STORY-028 — Deploy immutable images to staging and run smoke tests](stories/STORY-028.md) | [EPIC-08](epics/EPIC-08.md) | [SPRINT-06](sprints/SPRINT-06.md) | MUST | 5 | STORY-004, STORY-015, STORY-026, STORY-027 |
| [STORY-029 — Implement blue/green release and rehearse rollback](stories/STORY-029.md) | [EPIC-08](epics/EPIC-08.md) | [SPRINT-06](sprints/SPRINT-06.md) | COULD | 5 | STORY-028 |
| [STORY-030 — Prepare the repeatable interview demonstration and evidence pack](stories/STORY-030.md) | [EPIC-08](epics/EPIC-08.md) | [SPRINT-06](sprints/SPRINT-06.md) | MUST | 3 | STORY-017, STORY-018, STORY-023, STORY-025, STORY-028 |

## Ready-to-pull guidance

A story is `READY` only when its dependencies are `DONE`, acceptance criteria are understood, required fixtures/contracts exist, and the team has capacity. Pull stories in dependency order; optional `COULD` stories must not displace case-study `MUST` outcomes.
