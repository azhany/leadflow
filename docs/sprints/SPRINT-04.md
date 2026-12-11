# SPRINT-04 — Evidence-Gated Retrieval and Evaluation

**Status:** `IN_PROGRESS` — MUST/SHOULD stories delivered 2026-12-11; STORY-021 (COULD) carried over with documented reason (DEC-BL-010).  
**Timebox:** To be set by the team; use actual capacity and demonstrated velocity.  
**Sprint goal:** Add a measurable FAQ retrieval path and optional semantic embeddings without making embeddings a hard runtime dependency.

## Sprint backlog

| Story | Priority | Points | Dependencies | Status |
|---|---:|---:|---|---|
| [STORY-020 — Implement evidence-gated FAQ retrieval](../stories/STORY-020.md) | MUST | 3 | STORY-008, STORY-017 | `DONE` |
| [STORY-021 — Add optional multilingual embeddings and pgvector lifecycle](../stories/STORY-021.md) | COULD | 5 | STORY-020, STORY-026 | `CARRIED_OVER` — deferred per plan allowance + DEC-BL-010 (no pgvector in CI/Compose images, Docker unverifiable locally, 5-entry corpus shows no gain over calibrated FTS baseline R@3=1.0) |
| [STORY-022 — Implement hybrid retrieval and ranking evaluation hooks](../stories/STORY-022.md) | SHOULD | 3 | STORY-020, STORY-021 | `DONE` — hybrid machinery shipped with null vector slot; degrades to full-text with diagnostics |
| [STORY-023 — Build the Python evaluation and benchmarking harness](../stories/STORY-023.md) | MUST | 5 | STORY-003, STORY-016, STORY-020 | `DONE` |

## Suggested execution order

1. **STORY-020 — Implement evidence-gated FAQ retrieval:** As a customer, I want an automatic answer only when approved FAQ evidence supports my question so that the system never guesses business facts.
2. **STORY-021 — Add optional multilingual embeddings and pgvector lifecycle:** As an AI engineer, I want an optional embedding path so that paraphrased Malay/English enquiries can be retrieved semantically when full-text search is insufficient.
3. **STORY-022 — Implement hybrid retrieval and ranking evaluation hooks:** As an AI engineer, I want lexical and semantic candidates combined consistently so that retrieval strategy can be compared on the same question set.
4. **STORY-023 — Build the Python evaluation and benchmarking harness:** As an AI engineer, I want repeatable evaluation over versioned synthetic datasets so that model and retrieval choices are justified by measured outcomes.

## Sprint guardrails

Only implement pgvector after the FTS baseline and tests are stable. Do not add Qdrant or a production Python service.

## Sprint review / demo

Run BM25-only and optional hybrid evaluation against versioned synthetic test data.

## Exit criteria

- [x] Full-text retrieval works with embeddings disabled. — STORY-020: PostgreSQL FTS + lexical fallback, evidence-gated, default `full_text`.
- [ ] Optional vector retrieval stores model/version/dimension metadata. — carried over with STORY-021 (DEC-BL-010); hybrid insertion point ready (DEC-BL-009).
- [x] Hybrid ranking is benchmarkable. — STORY-022: RRF fusion + recorded `full_text`/`vector`/`hybrid` comparison in `evaluate_retrieval.py`.
- [x] Python report includes routing and retrieval quality/latency/cost metadata. — STORY-023: committed reports under `artifacts/test-reports/evaluation/` (dataset SHA-256, models, versions, usage/cost aggregates where reported).

## Sprint retrospective

Fill this section at sprint close:

- What went well: fakes-first development kept everything verifiable without Docker/live providers; the expanded dataset immediately paid for itself by exposing an overly broad quote marker (`package`, DEC-BL-008) and one honest calibration gap (ROUTE-036).
- What caused rework or blocked progress: pgvector could not be verified locally (no Docker daemon; CI/Compose images lack the extension) — resolved by deferring STORY-021 rather than shipping unverifiable infrastructure.
- What should change in the next sprint: none — carry-over is explicit and bounded.
- Stories carried over and why: STORY-021 (COULD stretch) — see DEC-BL-010; MUST/SHOULD outcomes all delivered.
- Evidence links (CI runs, reports, traces, screenshots): `artifacts/test-reports/evaluation/routing-*.md|.json`, `retrieval-*.md|.json` (fixture-mode baseline; live runs opt-in only).

## Definition of Done

- All story acceptance criteria in the sprint are met or explicitly carried over with a reason.
- Automated tests are added/updated and the documented relevant test commands pass.
- Security and data-handling rules in `AGENTS.md` remain satisfied.
- Documentation and configuration examples are updated.
- No secret, synthetic test data containing real PII, or unverified benchmark claim is committed.
