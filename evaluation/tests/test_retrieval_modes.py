"""Recorded multi-mode retrieval comparison (STORY-022 AC-04 hook).

full_text / vector / hybrid recorded results must be comparable on the same
dataset through one run of evaluate_retrieval.py.
"""

import json
import subprocess
import sys
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[2]
SCRIPT = REPO_ROOT / "evaluation" / "scripts" / "evaluate_retrieval.py"


def test_recorded_modes_are_comparable_on_one_dataset(tmp_path):
    cases = [
        {"case_id": "q1", "expected_faq_id": "hours-saturday"},
        {"case_id": "q2", "expected_faq_id": None},  # unsupported
    ]
    dataset = tmp_path / "cases.jsonl"
    dataset.write_text("\n".join(json.dumps(c) for c in cases) + "\n", encoding="utf-8")

    rows = []
    for mode, ranked in (
        ("full_text", [{"faq_key": "hours-saturday", "score": 1.0}]),
        ("vector", [{"faq_key": "other-faq", "score": 0.9}, {"faq_key": "hours-saturday", "score": 0.8}]),
        ("hybrid", [{"faq_key": "hours-saturday", "score": 1.0}]),
    ):
        rows.append({"mode": mode, "case_id": "q1", "ranked": ranked, "latency_ms": 5})
    for mode in ("full_text", "vector", "hybrid"):
        rows.append({"mode": mode, "case_id": "q2", "ranked": [], "latency_ms": 4})

    results = tmp_path / "results.jsonl"
    results.write_text("\n".join(json.dumps(r) for r in rows) + "\n", encoding="utf-8")

    proc = subprocess.run(
        [sys.executable, str(SCRIPT), "--dataset", str(dataset), "--results", str(results), "--stdout-only"],
        capture_output=True,
        text=True,
        check=False,
    )

    assert proc.returncode == 0, proc.stderr
    for mode in ("full_text", "vector", "hybrid"):
        assert f"[{mode}]" in proc.stdout, proc.stdout
    # q1 gold hours-saturday: full_text ranks it 1st, vector 2nd, hybrid 1st.
    assert "R@1=1.0" in proc.stdout  # full_text + hybrid rows
    assert "R@1=0.0" in proc.stdout  # vector row
    assert "MRR=0.5000" in proc.stdout  # vector: rank 2 → 1/2 over one labelled query
    assert "MRR=1.0000" in proc.stdout  # full_text + hybrid rows
