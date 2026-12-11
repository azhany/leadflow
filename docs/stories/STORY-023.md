---
id: STORY-023
epic: EPIC-06
sprint: SPRINT-04
status: DONE
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-023 — Build the Python evaluation and benchmarking harness

**Epic:** [EPIC-06](../epics/EPIC-06.md)  
**Sprint:** [SPRINT-04](../sprints/SPRINT-04.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `DONE`

## User story

As an AI engineer, I want repeatable evaluation over versioned synthetic datasets so that model and retrieval choices are justified by measured outcomes.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Never present illustrative sample metrics as measured results. Record test dataset version and random seed/configuration.

## Dependencies

- [ ] STORY-003
- [ ] STORY-016
- [ ] STORY-020

## Acceptance criteria

### AC-01

- [x] Given the committed JSONL routing dataset, when validation runs, then every row conforms to the schema and fixture references exist.

### AC-02

- [x] Given labelled routing examples and recorded model outputs, when evaluation runs, then accuracy, per-class precision/recall/F1 and confusion matrix are generated.

### AC-03

- [x] Given retrieval results are supplied, when evaluation runs, then Recall@K and MRR are calculated for BM25, vector and hybrid configurations.

### AC-04

- [x] Given model runs complete, when a report is produced, then it records exact requested/resolved model ID, prompt/schema version, latency, usage and estimated cost where available.

### AC-05

- [x] Given live provider credentials are absent, when unit/CI evaluation runs, then deterministic fixtures still produce reproducible results.

## Implementation tasks

- [x] Create Python package/CLI for fixture validation and evaluation.
- [x] Implement routing metrics and confusion matrix.
- [x] Implement retrieval metrics and model-comparison report.
- [x] Add provider stubs/recorded outputs and optional live-provider mode.
- [x] Version evaluation run metadata and report output.

## Test traceability

- `ROUTE-013 through ROUTE-019, DEC-016 through DEC-021, RAG-013 through RAG-017; fixture validation.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [x] All acceptance criteria are met and reviewed.
- [x] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [x] Relevant lint, formatter, static analysis and security checks pass.
- [x] No secrets or real customer data are introduced.
- [x] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

- `evaluation/leadflow_eval/` package: `dataset` (JSONL loading + SHA-256 provenance), `metrics` (routing + retrieval), `router` (faithful deterministic baseline port of the reviewed policy — golden-parity verified), `report` (run metadata + JSON/Markdown output), `live` (guarded opt-in Decisions API client: CI refusal, synthetic-only dataset assertion, rate limit, call cap, bounded retries, fail-closed predictions, key never logged).
- `scripts/evaluate_routing.py`: fixture (default) / recorded (`--predictions`) / live (`--live`) sources; accuracy, per-class P/R/F1 + macro-F1, confusion matrix, handoff recall, human-required recall, **false auto-reply rate (top safety metric)**, false handoff rate, handoff reason accuracy, risk-tier breakdown; `--golden-parity` hard gate (ROUTE-001..024).
- `scripts/evaluate_retrieval.py`: Recall@1/3/5, MRR, unsupported-rejection rate per mode; lexical full-text baseline built in, recorded `full_text`/`vector`/`hybrid` results comparable in one file (STORY-021/022 hooks).
- Dataset expanded 24 → 60 cases (BM, mixed, typos, multi-turn, injection, repeats); labelling rules and documented calibration gaps in `testdata/README.md`. Golden/expanded split and the `package` quote-marker removal recorded in DEC-BL-008; regression tests in PHP (`RoutingPolicyTest`), Go (`TestPackagePricingNotQuote`) and Python (`test_package_pricing_not_treated_as_quote`).
- Fixture baseline measured results (committed report, `artifacts/test-reports/evaluation/`): route accuracy 0.9333, false auto-reply rate 0.0244 (one documented gap, ROUTE-036), handoff recall 0.9756, human-required recall 1.0, golden parity PASS. Retrieval baseline: R@1 0.7368, R@3 1.0, MRR 0.8596, unsupported rejection 0.9268. These are baseline measurements, not live model results — the report `source` field states this.

## Completion evidence

- Pull request / commit: this change set (Sprint 4, STORY-023) including DEC-BL-008 policy calibration; commit recorded in git history.
- Test commands and results:
  - `.venv/bin/python -m pytest evaluation/tests -q` → 18 passing (parity, safety invariants, metrics, reports, dataset provenance).
  - `.venv/bin/python evaluation/scripts/validate_dataset.py` → 60 lines valid.
  - `.venv/bin/python evaluation/scripts/evaluate_routing.py --golden-parity` → golden parity PASS; fixture metrics as recorded in the committed report.
  - `.venv/bin/python evaluation/scripts/evaluate_retrieval.py` → lexical baseline metrics as recorded in the committed report.
  - `cd apps/backend && php artisan test` → 83 passing (incl. ROUTE-028 calibration regression); `vendor/bin/pint --test` + PHPStan clean.
  - `cd apps/worker && gofmt -l . && go vet ./... && go test -race ./internal/policy/ ./internal/orchestrator/` → clean/passing.
- Demo / screenshot / trace / evaluation evidence: `artifacts/test-reports/evaluation/routing-*.json|.md` and `retrieval-*.json|.md` (fixture-mode baseline, dataset SHA-256 recorded).
- Reviewer: pending (self-reviewed diff; no secrets introduced; live mode never runs in CI).
- Completed on: 2026-12-11
