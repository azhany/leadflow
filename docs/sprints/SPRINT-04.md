# SPRINT-04 — Evidence-Gated Retrieval and Evaluation

**Status:** `NOT_STARTED`  
**Timebox:** To be set by the team; use actual capacity and demonstrated velocity.  
**Sprint goal:** Add a measurable FAQ retrieval path and optional semantic embeddings without making embeddings a hard runtime dependency.

## Sprint backlog

| Story | Priority | Points | Dependencies | Status |
|---|---:|---:|---|---|
| [STORY-020 — Implement evidence-gated FAQ retrieval](../stories/STORY-020.md) | MUST | 3 | STORY-008, STORY-017 | `BACKLOG` |
| [STORY-021 — Add optional multilingual embeddings and pgvector lifecycle](../stories/STORY-021.md) | COULD | 5 | STORY-020, STORY-026 | `BACKLOG` |
| [STORY-022 — Implement hybrid retrieval and ranking evaluation hooks](../stories/STORY-022.md) | SHOULD | 3 | STORY-020, STORY-021 | `BACKLOG` |
| [STORY-023 — Build the Python evaluation and benchmarking harness](../stories/STORY-023.md) | MUST | 5 | STORY-003, STORY-016, STORY-020 | `BACKLOG` |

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

- [ ] Full-text retrieval works with embeddings disabled.
- [ ] Optional vector retrieval stores model/version/dimension metadata.
- [ ] Hybrid ranking is benchmarkable.
- [ ] Python report includes routing and retrieval quality/latency/cost metadata.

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
