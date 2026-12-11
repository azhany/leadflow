---
id: STORY-020
epic: EPIC-05
sprint: SPRINT-04
status: DONE
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-020 — Implement evidence-gated FAQ retrieval

**Epic:** [EPIC-05](../epics/EPIC-05.md)  
**Sprint:** [SPRINT-04](../sprints/SPRINT-04.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `DONE`

## User story

As a customer, I want an automatic answer only when approved FAQ evidence supports my question so that the system never guesses business facts.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- The customer response must come from canonical approved text. Retrieval relevance alone does not authorise unsupported generation.

## Dependencies

- [ ] STORY-008
- [ ] STORY-017

## Acceptance criteria

### AC-01

- [x] Given a FAQ query, when retrieval runs, then only active, approved, current-version entries for the correct business and language are candidates.

### AC-02

- [x] Given two FAQ records conflict or retrieval evidence is below the calibrated threshold, when evidence validation runs, then the outcome is handoff rather than a guessed answer.

### AC-03

- [x] Given adequate FAQ evidence is found, when the answer is sent, then the body is the canonical approved answer or an approved fixed template around it.

### AC-04

- [x] Given the FAQ is deactivated or changed during inference, when the action is committed, then stale evidence is rejected or revalidated.

## Implementation tasks

- [x] Implement retriever interface and PostgreSQL full-text implementation.
- [x] Add business/language/approval/version filters.
- [x] Define evidence sufficiency threshold and tie/conflict policy.
- [x] Return FAQ IDs and version metadata with decisions.
- [x] Revalidate FAQ state at action commit.

## Test traceability

- `FAQ-001 through FAQ-012, ROUTE-003, ROUTE-012, E2E-001, E2E-004.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [x] All acceptance criteria are met and reviewed.
- [x] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [x] Relevant lint, formatter, static analysis and security checks pass.
- [x] No secrets or real customer data are introduced.
- [x] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

- PostgreSQL full-text search gates candidates (`search_vector` generated tsvector column + GIN index,
  `websearch_to_tsquery('english', …)`); the evidence score is the driver-independent normalized token
  overlap shared with the deterministic routing policy, so `FAQ_EVIDENCE_THRESHOLD` means the same thing
  on PostgreSQL (CI/Compose) and SQLite (unit tests). FTS-miss falls back to a lexical scan as a
  fail-safe; the threshold is still the only gate to an auto-reply. See DEC-BL-006.
- Evidence policy (`App\Services\Retrieval\FaqSearchService`): no candidates → `no_candidates`;
  best score < threshold → `below_threshold`; tied top candidates within `FAQ_TIE_MARGIN` →
  `tie_ambiguous`; identical approved content on top → `duplicate_content_ambiguous`. All fail closed
  to handoff; `evidence.sufficient` is returned to the worker, which converts any AUTO_REPLY outcome
  into an `UNSUPPORTED_QUESTION` handoff when the verdict is insufficient.
- AC-04: the worker carries `faq_entry_id` + `faq_version` observed at retrieval; the commit
  transaction re-checks approval/active/id/version and rejects stale evidence into an
  `UNSUPPORTED_QUESTION` handoff (audit `action.faq_evidence_rejected`).
- Contract finalisation (event-scoped request, `evidence` block, `faq_key` candidates,
  `RECORD_IGNORED`) recorded in `contracts/README.md` and DEC-BL-007; worker DTOs updated in the
  same change.
- Worker language hint: high-precision Malay markers restrict retrieval to approved `ms` content
  (FAQ-005 fail-closed); weak/absent detection leaves both languages available.

## Completion evidence

- Pull request / commit: this change set (Sprint 4, STORY-020) on branch working tree; commit recorded in git history.
- Test commands and results:
  - `cd apps/backend && php artisan test` → 82 passing (was 64; +18 retrieval/commit tests, incl. FAQ-001–012 coverage in `tests/Feature/FaqRetrievalTest.php` and updated internal-API tests).
  - `cd apps/backend && vendor/bin/pint --test` + `vendor/bin/phpstan analyse` → clean (PHPStan level 5).
  - `cd apps/worker && gofmt -l . && go vet ./... && go test -race ./...` → clean; orchestrator tests extended (evidence gate, FAQ-version metadata, search scope/language hint).
  - `python3 contracts/validate_contracts.py` → all fixtures validated as expected.
  - `python3 evaluation/scripts/validate_dataset.py` → 24 lines valid.
- Demo / screenshot / trace / evaluation evidence: retrieval benchmark arrives with STORY-023 (`evaluation/scripts/evaluate_retrieval.py`); golden ROUTE-001..024 parity remains green (RoutingPolicyTest).
- Reviewer: pending (self-reviewed diff; no secrets introduced).
- Completed on: 2026-12-11
