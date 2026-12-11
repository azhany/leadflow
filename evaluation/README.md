# evaluation — Python benchmarking harness

Offline, deterministic evaluation for the AI boundary: routing metrics (accuracy, per-class precision/recall/F1, confusion matrix, handoff recall, false auto-reply rate), retrieval metrics (Recall@K, MRR for full-text/vector/hybrid) and run-metadata recording (dataset version + SHA-256, model IDs, schema versions, latency, cost).

## Scripts

- `scripts/validate_dataset.py` — validate `testdata/lead-routing-cases.jsonl` against the JSON Schema (also checks unique case ids and FAQ references).
- `scripts/evaluate_routing.py` — routing evaluation over the labelled dataset:
  - `--source fixture` (default): the deterministic reference baseline port (`leadflow_eval/router.py`) — offline, reproducible in CI, no provider calls.
  - `--predictions FILE`: recorded model outputs (JSONL keyed by `case_id`) from a previous run.
  - `--live`: opt-in OpenRouter Decisions run. Refuses CI and non-synthetic datasets, rate-limited (`--min-interval`), call-capped (`--max-calls`), synthetic-only; key from `OPENROUTER_API_KEY`/`OPENROUTER_API_KEY_FILE` only.
  - `--golden-parity`: hard gate — ROUTE-001..024 must match the committed labels (used by `make ci` and CI).
- `scripts/evaluate_retrieval.py` — Recall@1/3/5, MRR and unsupported-rejection rate per retrieval mode:
  - default: the lexical full-text baseline (same scorer as the control plane's retrieval);
  - `--results FILE`: recorded retrieval outputs (`{"mode", "case_id", "ranked": [{"faq_key", "score"}], "latency_ms"}`) — record `full_text`/`vector`/`hybrid` modes in one file to compare them side by side.

Reports (JSON + Markdown) are written under `artifacts/test-reports/evaluation/` (committed as versioned evidence) unless `--stdout-only`. Every report records dataset path/SHA-256/rows, requested + resolved model IDs, provider, prompt/schema version, harness seed, commit SHA and usage/cost aggregates where the provider reported them.

## Library

`leadflow_eval/` — `dataset` (loading + provenance), `metrics` (routing + retrieval), `router` (deterministic baseline port), `report` (run metadata + Markdown rendering), `live` (guarded opt-in provider client).

## Tests

`tests/` — pytest; fixture-based, never requires live provider calls: golden parity, the no-false-auto-reply safety invariant, documented calibration gaps, metric correctness on micro fixtures, report metadata contracts, dataset provenance.

## Ground rules

- Live-provider benchmarking is opt-in only (`--live`), rate-limited, synthetic-only and never in CI.
- Fixture metrics are baseline measurements, never presented as live model results; the report `source` field always states which path produced them.
- Labels stay independent of prompts and models; see `testdata/README.md` for labelling rules and known measured gaps.
- Thresholds (`--intent-threshold`, `--human-threshold`, `--evidence-threshold`) are configuration to calibrate from this harness, not universal constants.

Prerequisites: Python >= 3.11, a virtualenv (`python3 -m venv .venv`), `pip install -r requirements.txt`.
