# EPIC-06 — Evaluation, Sales Operations and Observability

**Status:** `BACKLOG`  
**Goal:** Provide the evaluation evidence, sales-facing workflow and telemetry required to demonstrate correctness and operational behaviour.  
**Outcome:** A sales user can inspect handoffs and engineers can reproduce quality and trace workflow execution.

## Business value

This epic groups work that delivers one coherent capability required by the case study or needed to demonstrate reliable engineering.

## Scope

### Included

- Build the Python evaluation and benchmarking harness (STORY-023)
- Build the sales inbox and conversation detail UI (STORY-024)
- Add correlated logs, traces and operational metrics (STORY-025)

### Excluded

- Anything explicitly listed as a non-goal in the canonical technical specification.
- New infrastructure or agent autonomy that does not improve acceptance evidence.

## Stories

- [STORY-023 — Build the Python evaluation and benchmarking harness](../stories/STORY-023.md) — Sprint 04 / 5 points / MUST
- [STORY-024 — Build the sales inbox and conversation detail UI](../stories/STORY-024.md) — Sprint 05 / 5 points / SHOULD
- [STORY-025 — Add correlated logs, traces and operational metrics](../stories/STORY-025.md) — Sprint 05 / 5 points / SHOULD

## Dependencies

- EPIC-02
- EPIC-03
- EPIC-04
- EPIC-05

## Epic acceptance / exit criteria

- [ ] Python evaluation validates fixtures and emits repeatable reports.
- [ ] Sales can inspect history, summary and handoff reason.
- [ ] Logs/traces/metrics correlate an event without exposing secrets or PII.

## Risks and controls

- Risk: optional architecture work delays the required case-study workflow. Control: complete all `MUST` stories in dependency order before `COULD` items.
- Risk: external model availability changes. Control: use provider interfaces, pinned model IDs per run and deterministic test doubles.
- Risk: duplicate delivery creates duplicate business actions. Control: transactional writes, unique constraints and action-commit idempotency.

## Review evidence

- Link the relevant test run, demo recording/screenshots, evaluation output or deployment run when the epic is reviewed.
- Record accepted scope changes in [`../DECISION_LOG.md`](../DECISION_LOG.md).
