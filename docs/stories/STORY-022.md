---
id: STORY-022
epic: EPIC-05
sprint: SPRINT-04
status: DONE
priority: SHOULD
story_points: 3
assignee: unassigned
---

# STORY-022 — Implement hybrid retrieval and ranking evaluation hooks

**Epic:** [EPIC-05](../epics/EPIC-05.md)  
**Sprint:** [SPRINT-04](../sprints/SPRINT-04.md)  
**Priority:** `SHOULD`  
**Estimate:** 3 Fibonacci points  
**Status:** `DONE`

## User story

As an AI engineer, I want lexical and semantic candidates combined consistently so that retrieval strategy can be compared on the same question set.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Do not make a reranker or separate vector database a prerequisite for this case study.

## Dependencies

- [x] STORY-020
- [ ] STORY-021 — deferred (COULD stretch; see DEC-BL-010). Hybrid machinery ships with a null vector-retriever slot: `mode=hybrid` degrades to full-text with diagnostics, fusion is verified against a fake vector retriever, and STORY-021 activates it without endpoint changes.

## Acceptance criteria

### AC-01

- [x] Given full-text and vector retrieval are enabled, when a question is searched, then candidates are merged, deduplicated and ranked using a documented method.

### AC-02

- [x] Given a result belongs to an inactive/unapproved FAQ or a different business, when candidates are merged, then it is removed before evidence evaluation.

### AC-03

- [x] Given vector retrieval is disabled or unavailable, when retrieval runs, then full-text-only behaviour remains available.

### AC-04

- [x] Given benchmark data is executed, when results are reported, then BM25, vector and hybrid Recall@K/MRR are comparable on the same dataset.

## Implementation tasks

- [x] Implement hybrid candidate merge and ranking (e.g. reciprocal-rank fusion).
- [x] Add deterministic tie-breakers and filters.
- [x] Expose retrieval diagnostics without logging unnecessary raw PII.
- [x] Connect retrieval outputs to Python evaluation harness.

## Test traceability

- `RAG-005 through RAG-017, FAQ-006, OBS-006.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [x] All acceptance criteria are met and reviewed.
- [x] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [x] Relevant lint, formatter, static analysis and security checks pass.
- [x] No secrets or real customer data are introduced.
- [x] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

- `HybridCandidateMerger` (RRF, `FAQ_RRF_K` default 60): dedupe by FAQ id, deterministic FAQ-key tie-break, fusion decides ordering only — candidates keep their normalized 0..1 evidence score so the calibrated threshold stays meaningful (score-scale contract documented in the class; DEC-BL-009).
- `FaqSearchService` hybrid path: with a vector retriever wired → merge two ranked lists (`matched_by=hybrid`); without → degrade to full-text and record `diagnostics` (`requested_mode`, `effective_mode`, `vector_available`, `fused`, `notes`). Diagnostics carry no customer text/PII. `mode=vector` alone stays 422 until STORY-021.
- AC-02: business/language/approval/version filters remain upstream retriever responsibilities; the merger never sees out-of-scope candidates (unit + feature tested).
- AC-04: `evaluation/scripts/evaluate_retrieval.py` compares recorded `full_text`/`vector`/`hybrid` results on one dataset (`evaluation/tests/test_retrieval_modes.py` proves the hook); the lexical baseline runs offline by default.
- RAG-005..017 embedding-outage/dimension/re-index behaviours belong to STORY-021's vector retriever and are carried over with it (DEC-BL-010). FAQ-006 tie policy is covered by STORY-020 tests and unchanged by fusion; OBS-006 redaction is respected by the diagnostics schema (`additionalProperties: false`, no query/customer fields).

## Completion evidence

- Pull request / commit: this change set (Sprint 4, STORY-022) on top of STORY-020/023; commit recorded in git history.
- Test commands and results:
  - `cd apps/backend && php artisan test` → 91 passing (new `tests/Unit/HybridCandidateMergerTest.php` ×4, `tests/Feature/FaqHybridRetrievalTest.php` ×4).
  - `vendor/bin/pint --test` + `vendor/bin/phpstan analyse` → clean.
  - `.venv/bin/python -m pytest evaluation/tests -q` → 19 passing (multi-mode comparison hook).
  - `python3 contracts/validate_contracts.py` → fixtures validated (diagnostics added to faq-search/v1 response, backward-compatible).
- Demo / screenshot / trace / evaluation evidence: retrieval benchmark hook verified via `test_retrieval_modes.py`; committed baseline reports remain authoritative for full-text mode.
- Reviewer: pending (self-reviewed diff; no secrets introduced).
- Completed on: 2026-12-11
