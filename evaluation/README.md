# evaluation — Python benchmarking harness

Offline, deterministic evaluation for the AI boundary: routing metrics (accuracy, per-class precision/recall/F1, confusion matrix, handoff recall, false auto-reply rate), retrieval metrics (Recall@K, MRR for full-text/vector/hybrid) and run-metadata recording (dataset version + SHA-256, model IDs, schema versions, latency, cost).

- `scripts/validate_dataset.py` — validate `testdata/lead-routing-cases.jsonl` against the JSON Schema
- `scripts/evaluate_routing.py` — classification/routing metrics from labelled cases and recorded outputs
- `scripts/evaluate_retrieval.py` — retrieval metrics
- `tests/` — pytest; fixture-based, never requires live provider calls

Live-provider benchmarking is opt-in only (`--live`), rate-limited, synthetic-only and cost-capped. Never in CI.

Prerequisites: Python >= 3.11, a virtualenv (`python3 -m venv .venv`).
