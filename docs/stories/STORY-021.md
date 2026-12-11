---
id: STORY-021
epic: EPIC-05
sprint: SPRINT-04
status: BACKLOG
priority: COULD
story_points: 5
assignee: unassigned
---

# STORY-021 — Add optional multilingual embeddings and pgvector lifecycle

**Epic:** [EPIC-05](../epics/EPIC-05.md)  
**Sprint:** [SPRINT-04](../sprints/SPRINT-04.md)  
**Priority:** `COULD`  
**Estimate:** 5 Fibonacci points  
**Status:** `BACKLOG`

## User story

As an AI engineer, I want an optional embedding path so that paraphrased Malay/English enquiries can be retrieved semantically when full-text search is insufficient.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Candidate `baai/bge-m3` is a benchmark candidate, not an immutable choice. Re-check model dimensions, language performance and current API support before implementation.

## Dependencies

- [ ] STORY-020
- [ ] STORY-026

## Acceptance criteria

### AC-01

- [ ] Given `EMBEDDING_ENABLED=false`, when the system starts, then the application remains fully functional using full-text retrieval only.

### AC-02

- [ ] Given the vector feature is enabled, when an approved FAQ version is created or changed, then an embedding is stored with model ID, dimension, FAQ version and timestamp.

### AC-03

- [ ] Given a query is processed, when an embedding is generated, then its dimension/model matches the configured vector index.

### AC-04

- [ ] Given embedding provider fails or returns a mismatched vector, when retrieval proceeds, then the system falls back to full-text and hands off if evidence remains insufficient.

### AC-05

- [ ] Given embedding model changes, when the migration plan runs, then old and new vectors are not mixed and active FAQs are re-embedded before cutover.

## Implementation tasks

- [ ] Add pgvector migration behind a feature flag.
- [ ] Implement OpenRouter Embeddings API adapter with pinned model config.
- [ ] Implement FAQ embedding job/version invalidation.
- [ ] Store model ID and dimension metadata; validate vector length.
- [ ] Add rebuild/re-embedding command and operational notes.

## Test traceability

- `RAG-001 through RAG-017, FAQ-008, PERF-004.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Record important discoveries, deviations or unresolved questions here. Do not silently change an architecture boundary; use the decision log.

**Carried over (2026-12-11, DEC-BL-010):** deferred within Sprint 4 as an explicit `COULD` stretch carry-over. Reasons: (1) the Sprint 4 plan allows skipping it when the benchmark shows no gain — the committed retrieval benchmark shows full-text R@3 = 1.0 on the five-entry approved corpus; (2) CI and Compose PostgreSQL images do not ship pgvector and Docker verification is unavailable in the current environment; (3) DEC-BL-003 frames embeddings as optional. The STORY-022 hybrid machinery (DEC-BL-009) leaves the insertion point ready: implement a `FaqRetriever` for vectors honouring the normalized evidence-scale contract, gate it behind `FAQ_VECTOR_ENABLED`, and `mode=hybrid` fusion activates without endpoint changes. Required when picked up: dimension-matched `baai/bge-m3` (1024) embeddings, `faq_embeddings` table storing `embedding_model_id`/`faq_version`/`embedded_at` with unique (faq_id, version, model), re-embed command on model change, never mixing models/dimensions, FTS fallback on outage (RAG-005..017).

## Completion evidence

- Pull request / commit:
- Test commands and results:
- Demo / screenshot / trace / evaluation evidence:
- Reviewer:
- Completed on:
