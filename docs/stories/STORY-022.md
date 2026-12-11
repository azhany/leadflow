---
id: STORY-022
epic: EPIC-05
sprint: SPRINT-04
status: BACKLOG
priority: SHOULD
story_points: 3
assignee: unassigned
---

# STORY-022 — Implement hybrid retrieval and ranking evaluation hooks

**Epic:** [EPIC-05](../epics/EPIC-05.md)  
**Sprint:** [SPRINT-04](../sprints/SPRINT-04.md)  
**Priority:** `SHOULD`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As an AI engineer, I want lexical and semantic candidates combined consistently so that retrieval strategy can be compared on the same question set.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Do not make a reranker or separate vector database a prerequisite for this case study.

## Dependencies

- [ ] STORY-020
- [ ] STORY-021

## Acceptance criteria

### AC-01

- [ ] Given full-text and vector retrieval are enabled, when a question is searched, then candidates are merged, deduplicated and ranked using a documented method.

### AC-02

- [ ] Given a result belongs to an inactive/unapproved FAQ or a different business, when candidates are merged, then it is removed before evidence evaluation.

### AC-03

- [ ] Given vector retrieval is disabled or unavailable, when retrieval runs, then full-text-only behaviour remains available.

### AC-04

- [ ] Given benchmark data is executed, when results are reported, then BM25, vector and hybrid Recall@K/MRR are comparable on the same dataset.

## Implementation tasks

- [ ] Implement hybrid candidate merge and ranking (e.g. reciprocal-rank fusion).
- [ ] Add deterministic tie-breakers and filters.
- [ ] Expose retrieval diagnostics without logging unnecessary raw PII.
- [ ] Connect retrieval outputs to Python evaluation harness.

## Test traceability

- `RAG-005 through RAG-017, FAQ-006, OBS-006.`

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

## Completion evidence

- Pull request / commit:
- Test commands and results:
- Demo / screenshot / trace / evaluation evidence:
- Reviewer:
- Completed on:
