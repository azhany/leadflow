# Sprint Plan

**Planning note:** Sprints are dependency-ordered delivery increments. No calendar dates or velocity are assumed; set capacity with the actual implementer(s).

| Sprint | Goal | Stories | Must-have review outcome |
|---|---|---|---|
| [SPRINT-00 — Repository Bootstrap and Security Baseline](sprints/SPRINT-00.md) | Create a clean, reproducible development foundation and prevent secret-handling mistakes from the beginning. | STORY-001, STORY-002, STORY-003, STORY-004, STORY-026 | Local Compose stack starts with health checks. |
| [SPRINT-01 — Deterministic Lead-Response Vertical Slice](sprints/SPRINT-01.md) | Deliver the smallest end-to-end business workflow before introducing live AI or broker complexity. | STORY-005, STORY-006, STORY-007, STORY-008, STORY-009, STORY-010 | Routine FAQ returns only canonical approved answer. |
| [SPRINT-02 — Durable Asynchronous Processing](sprints/SPRINT-02.md) | Move processing off the webhook path and prove recovery under retries, redelivery and concurrent ownership changes. | STORY-011, STORY-012, STORY-013, STORY-014, STORY-015 | Webhook does not wait for inference. |
| [SPRINT-03 — System One Decisioning and Summary Fallback](sprints/SPRINT-03.md) | Add the real AI boundary with Jev/Clef decision adapters, strict policy validation and safe optional summaries. | STORY-016, STORY-017, STORY-018, STORY-019 | Decision adapter uses OpenRouter Decisions API. |
| [SPRINT-04 — Evidence-Gated Retrieval and Evaluation](sprints/SPRINT-04.md) | Add a measurable FAQ retrieval path and optional semantic embeddings without making embeddings a hard runtime dependency. | STORY-020, STORY-021, STORY-022, STORY-023 | Full-text retrieval works with embeddings disabled. |
| [SPRINT-05 — Sales Operations, Observability and Security Hardening](sprints/SPRINT-05.md) | Make handoffs easy to inspect and the complete workflow supportable, traceable and safer. | STORY-024, STORY-025, STORY-027 | Sales inbox exposes history, summary, reason and next action. |
| [SPRINT-06 — Staging Release, Rollback and Interview Demo](sprints/SPRINT-06.md) | Meet the case-study deployment requirements and package the demonstration evidence. | STORY-028, STORY-029, STORY-030 | PR checks gate merges. |

## Recommended execution rules

1. Sprint 0 is a short enablement iteration. Do not start provider integration before local secret handling and provider mocks exist.
2. Complete Sprint 1 as a deterministic end-to-end vertical slice; it is the first meaningful product demo.
3. Keep live model calls out of the default CI path. Use fakes/recorded fixtures for repeatability.
4. Sprint 4 semantic embeddings and Sprint 6 blue/green are optional/stretch elements. The baseline full-text path and staging smoke deployment take precedence.
5. Sprint review evidence must be reproducible from a clean checkout or documented staging environment.

## Product-completion extension (planned)

| Sprint | Outcome | Stories |
|---|---|---|
| [SPRINT-07](sprints/SPRINT-07.md) | Delivered bot answer → handoff → delivered human answer | 031–036 |
| [SPRINT-08](sprints/SPRINT-08.md) | FAQ management, inbox and usable one-business demo | 037–041 |

Do not revise historical Sprint 00–06 evidence; no dates or velocities assumed.
