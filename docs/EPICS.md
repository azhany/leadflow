# Epic Index

| Epic | Outcome | Stories | Dependencies |
|---|---|---|---|
| [EPIC-01 — Developer Foundation and Contracts](epics/EPIC-01.md) | Establish a reproducible, secure starting point and explicit contracts across the polyglot repository. | STORY-001, STORY-002, STORY-003, STORY-004 | None |
| [EPIC-02 — Inbound Channel and Conversation Domain](epics/EPIC-02.md) | Implement the simulated inbound channel, authoritative conversation state, approved FAQ baseline and safe sales handoff. | STORY-005, STORY-006, STORY-007, STORY-008, STORY-009, STORY-010 | EPIC-01 |
| [EPIC-03 — Reliable Asynchronous Agent Execution](epics/EPIC-03.md) | Decouple webhook intake from AI work and make queue processing safe under retries, crashes and concurrency. | STORY-011, STORY-012, STORY-013, STORY-014, STORY-015 | EPIC-01, EPIC-02 |
| [EPIC-04 — AI Decisioning and Safe Generation](epics/EPIC-04.md) | Integrate System One decision models and optional generative summaries behind strict provider interfaces and deterministic policy enforcement. | STORY-016, STORY-017, STORY-018, STORY-019 | EPIC-03, EPIC-07 |
| [EPIC-05 — Approved Knowledge and Retrieval](epics/EPIC-05.md) | Provide reliable approved-FAQ retrieval, with optional multilingual semantic embeddings and hybrid ranking. | STORY-020, STORY-021, STORY-022 | EPIC-02, EPIC-04 |
| [EPIC-06 — Evaluation, Sales Operations and Observability](epics/EPIC-06.md) | Provide the evaluation evidence, sales-facing workflow and telemetry required to demonstrate correctness and operational behaviour. | STORY-023, STORY-024, STORY-025 | EPIC-02, EPIC-03, EPIC-04, EPIC-05 |
| [EPIC-07 — Secrets Management and Platform Security](epics/EPIC-07.md) | Protect provider credentials, webhook ingress, internal service calls and customer-provided content. | STORY-026, STORY-027 | EPIC-01 |
| [EPIC-08 — CI/CD, Deployment and Assessment Readiness](epics/EPIC-08.md) | Deliver the required staging deployment and prepare reliable evidence for the second-interview demonstration. | STORY-028, STORY-029, STORY-030 | EPIC-01, EPIC-03, EPIC-06, EPIC-07 |

## Epic delivery order

EPIC-01 → EPIC-02 → EPIC-03 → EPIC-04/EPIC-05 → EPIC-06 → EPIC-08. EPIC-07 starts in Sprint 0 because secret-handling foundations must precede AI integration; its security-hardening story is completed in Sprint 5.

Epic boundaries describe outcomes, not necessarily isolated teams or deployments.

## MVP v2 extension (proposed)

| Epic | Outcome | Stories |
|---|---|---|
| [EPIC-09](epics/EPIC-09.md) | Customer messaging and delivery | 031–034 |
| [EPIC-10](epics/EPIC-10.md) | Human replies and unified inbox | 035–036, 039 |
| [EPIC-11](epics/EPIC-11.md) | Business configuration and validation | 037–038, 040–041 |

Original epics 01–08 remain unchanged. See [product gap review](PRODUCT_GAP_ANALYSIS.md).
