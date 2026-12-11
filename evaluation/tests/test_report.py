"""Run-metadata and report-output contracts (STORY-023 AC-04)."""

import json

from leadflow_eval import report
from leadflow_eval.dataset import dataset_info


def test_run_metadata_records_reproducibility_fields():
    info = dataset_info()
    meta = report.run_metadata(
        kind="routing",
        source="fixture:deterministic-baseline-port",
        dataset={"path": info.path, "sha256": info.sha256, "rows": info.rows},
        requested_model="typesafe/jev-1.14",
        resolved_models=["typesafe/jev-1.14-20261014"],
        provider="openrouter",
        prompt_schema_version="decisions-schema/v1",
        extra_config={"intent_threshold": 0.5},
    )

    assert meta["dataset"]["sha256"]  # dataset hash recorded
    assert meta["requested_model"] == "typesafe/jev-1.14"
    assert meta["resolved_models"] == ["typesafe/jev-1.14-20261014"]
    assert meta["harness_seed"] == report.HARNESS_SEED
    assert "commit_sha" in meta["software"]
    assert "generated_at" in meta
    assert meta["config"]["intent_threshold"] == 0.5


def test_usage_aggregates_ignore_missing_fields():
    predictions = [
        {"latency_ms": 100, "input_tokens": 50, "output_tokens": 10, "cost": 0.001},
        {"latency_ms": 300},
        {"no": "metadata"},
    ]
    usage = report.usage_aggregates(predictions)
    assert usage["calls"] == 2
    assert usage["latency_ms_p50"] == 100
    assert usage["latency_ms_p95"] == 300
    assert usage["input_tokens_total"] == 50
    assert usage["cost_total"] == 0.001


def test_write_reports_json_and_markdown(tmp_path):
    evaluation_report = {
        "title": "Test report",
        "kind": "routing",
        "metadata": report.run_metadata(
            kind="routing",
            source="fixture",
            dataset={"path": "x", "sha256": "abc", "rows": 1},
            requested_model="m",
        ),
        "metrics": {
            "total": 1,
            "route_accuracy": 1.0,
            "intent_accuracy": 1.0,
            "per_class": {},
            "macro_f1": 1.0,
            "confusion_matrix": {},
            "handoff_recall": 1.0,
            "human_request_recall": 1.0,
            "false_auto_reply_rate": 0.0,
            "false_handoff_rate": 0.0,
            "handoff_reason_accuracy": 1.0,
            "risk_breakdown": {},
            "mismatches": [],
        },
        "usage": None,
        "notes": ["fixture note"],
    }

    json_path, md_path = report.write_reports(tmp_path, "routing-test", evaluation_report)

    assert json_path.exists() and md_path.exists()
    payload = json.loads(json_path.read_text(encoding="utf-8"))
    assert payload["metrics"]["false_auto_reply_rate"] == 0.0

    markdown = md_path.read_text(encoding="utf-8")
    assert "False auto-reply rate" in markdown
    assert "fixture note" in markdown
