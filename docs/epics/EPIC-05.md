# EPIC-05 — Approved Knowledge and Retrieval

**Status:** `BACKLOG`  
**Goal:** Provide reliable approved-FAQ retrieval, with optional multilingual semantic embeddings and hybrid ranking.  
**Outcome:** The answer path is evidence-gated; embeddings improve retrieval only when measured and enabled.

## Business value

This epic groups work that delivers one coherent capability required by the case study or needed to demonstrate reliable engineering.

## Scope

### Included

- Implement evidence-gated FAQ retrieval (STORY-020)
- Add optional multilingual embeddings and pgvector lifecycle (STORY-021)
- Implement hybrid retrieval and ranking evaluation hooks (STORY-022)

### Excluded

- Anything explicitly listed as a non-goal in the canonical technical specification.
- New infrastructure or agent autonomy that does not improve acceptance evidence.

## Stories

- [STORY-020 — Implement evidence-gated FAQ retrieval](../stories/STORY-020.md) — Sprint 04 / 3 points / MUST
- [STORY-021 — Add optional multilingual embeddings and pgvector lifecycle](../stories/STORY-021.md) — Sprint 04 / 5 points / COULD
- [STORY-022 — Implement hybrid retrieval and ranking evaluation hooks](../stories/STORY-022.md) — Sprint 04 / 3 points / SHOULD

## Dependencies

- EPIC-02
- EPIC-04

## Epic acceptance / exit criteria

- [ ] Only current approved FAQ entries can support replies.
- [ ] FTS remains available without embeddings.
- [ ] Embedding model/version/dimension are tracked and not mixed.
- [ ] BM25/vector/hybrid strategies can be compared on the same data.

## Risks and controls

- Risk: optional architecture work delays the required case-study workflow. Control: complete all `MUST` stories in dependency order before `COULD` items.
- Risk: external model availability changes. Control: use provider interfaces, pinned model IDs per run and deterministic test doubles.
- Risk: duplicate delivery creates duplicate business actions. Control: transactional writes, unique constraints and action-commit idempotency.

## Review evidence

- Link the relevant test run, demo recording/screenshots, evaluation output or deployment run when the epic is reviewed.
- Record accepted scope changes in [`../DECISION_LOG.md`](../DECISION_LOG.md).
