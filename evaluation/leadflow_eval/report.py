"""Evaluation run metadata and report output (STORY-023 AC-04).

Every report records: dataset version + SHA-256, requested/resolved model
IDs, provider, prompt/schema/policy version, seed/configuration, run
timestamp, software commit SHA, environment, latency/token/cost aggregates
where available, metrics and raw mismatches. Reports are written as JSON +
Markdown under artifacts/test-reports/evaluation/.
"""

from __future__ import annotations

import json
import math
import platform
import subprocess
import sys
from datetime import datetime, timezone
from pathlib import Path
from typing import Any

REPO_ROOT = Path(__file__).resolve().parents[2]
DEFAULT_REPORT_DIR = REPO_ROOT / "artifacts" / "test-reports" / "evaluation"


def _percentile(ordered: list[float], fraction: float) -> float:
    """Nearest-rank percentile on an already-sorted list."""
    index = max(0, math.ceil(fraction * len(ordered)) - 1)
    return ordered[index]

# Fixed seed: the harness is deterministic; the seed is recorded so live
# reruns and any future stochastic components stay reproducible.
HARNESS_SEED = 0


def git_commit_sha() -> str:
    try:
        out = subprocess.run(
            ["git", "rev-parse", "HEAD"],
            cwd=REPO_ROOT,
            capture_output=True,
            text=True,
            timeout=5,
            check=False,
        )
        if out.returncode == 0:
            return out.stdout.strip()
    except (OSError, subprocess.SubprocessError):
        pass
    return "unknown"


def run_metadata(
    *,
    kind: str,
    source: str,
    dataset: dict[str, Any],
    requested_model: str,
    resolved_models: list[str] | None = None,
    provider: str = "none",
    prompt_schema_version: str = "",
    extra_config: dict[str, Any] | None = None,
) -> dict[str, Any]:
    """Build the reproducibility block shared by routing/retrieval reports."""
    return {
        "kind": kind,
        "source": source,
        "generated_at": datetime.now(timezone.utc).isoformat(),
        "harness_seed": HARNESS_SEED,
        "dataset": dataset,
        "requested_model": requested_model,
        "resolved_models": sorted(set(resolved_models or [])),
        "provider": provider,
        "prompt_schema_version": prompt_schema_version,
        "config": extra_config or {},
        "software": {
            "commit_sha": git_commit_sha(),
            "python": sys.version.split()[0],
            "platform": platform.platform(),
        },
    }


def usage_aggregates(predictions: list[dict[str, Any]]) -> dict[str, Any]:
    """Latency/token/cost aggregates from per-case prediction metadata."""
    latencies = [p["latency_ms"] for p in predictions if isinstance(p.get("latency_ms"), (int, float))]
    input_tokens = [p["input_tokens"] for p in predictions if isinstance(p.get("input_tokens"), (int, float))]
    output_tokens = [p["output_tokens"] for p in predictions if isinstance(p.get("output_tokens"), (int, float))]
    costs = [p["cost"] for p in predictions if isinstance(p.get("cost"), (int, float))]

    def percentile(values: list[float], fraction: float) -> float | None:
        if not values:
            return None
        return _percentile(sorted(values), fraction)

    return {
        "calls": len(latencies),
        "latency_ms_p50": percentile(latencies, 0.50),
        "latency_ms_p95": percentile(latencies, 0.95),
        "input_tokens_total": sum(input_tokens) if input_tokens else None,
        "output_tokens_total": sum(output_tokens) if output_tokens else None,
        "cost_total": round(sum(costs), 8) if costs else None,
        "cost_source": "provider usage.cost" if costs else "not reported by provider",
    }


def write_reports(report_dir: Path, stem: str, report: dict[str, Any]) -> tuple[Path, Path]:
    """Write `<stem>.json` + `<stem>.md` and return their paths."""
    report_dir.mkdir(parents=True, exist_ok=True)
    json_path = report_dir / f"{stem}.json"
    md_path = report_dir / f"{stem}.md"

    json_path.write_text(json.dumps(report, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")
    md_path.write_text(render_markdown(report), encoding="utf-8")
    return json_path, md_path


def render_markdown(report: dict[str, Any]) -> str:
    """Human-readable summary of one evaluation report."""
    lines: list[str] = []
    meta = report.get("metadata", {})
    dataset = meta.get("dataset", {})

    lines.append(f"# {report.get('title', 'Evaluation report')}")
    lines.append("")
    lines.append(f"- Generated: {meta.get('generated_at', '?')}")
    lines.append(f"- Source: {meta.get('source', '?')}")
    lines.append(f"- Dataset: `{dataset.get('path', '?')}` ({dataset.get('rows', '?')} rows)")
    lines.append(f"- Dataset SHA-256: `{dataset.get('sha256', '?')}`")
    lines.append(f"- Requested model: {meta.get('requested_model', '?')}")
    if meta.get("resolved_models"):
        lines.append(f"- Resolved models: {', '.join(meta['resolved_models'])}")
    lines.append(f"- Provider: {meta.get('provider', '?')}")
    if meta.get("prompt_schema_version"):
        lines.append(f"- Prompt/schema version: {meta['prompt_schema_version']}")
    lines.append(f"- Commit: `{meta.get('software', {}).get('commit_sha', '?')}`")
    lines.append(f"- Harness seed: {meta.get('harness_seed', '?')}")
    lines.append("")

    metrics = report.get("metrics", {})
    if report.get("kind") == "routing":
        lines.append("## Routing metrics")
        lines.append("")
        lines.append(f"- Route accuracy: **{metrics.get('route_accuracy')}**")
        lines.append(f"- False auto-reply rate (safety): **{metrics.get('false_auto_reply_rate')}**")
        lines.append(f"- Handoff recall: {metrics.get('handoff_recall')}")
        lines.append(f"- Human-required recall: {metrics.get('human_request_recall')}")
        lines.append(f"- False handoff rate (efficiency): {metrics.get('false_handoff_rate')}")
        lines.append(f"- Handoff reason accuracy: {metrics.get('handoff_reason_accuracy')}")
        lines.append(f"- Intent accuracy: {metrics.get('intent_accuracy')} | macro-F1: {metrics.get('macro_f1')}")
        lines.append("")
        per_class = metrics.get("per_class", {})
        if per_class:
            lines.append("### Per-class precision / recall / F1")
            lines.append("")
            lines.append("| Intent | Precision | Recall | F1 | Support |")
            lines.append("|---|---|---|---|---|")
            for cls, vals in per_class.items():
                lines.append(f"| {cls} | {vals.get('precision')} | {vals.get('recall')} | {vals.get('f1')} | {vals.get('support')} |")
            lines.append("")
        matrix = metrics.get("confusion_matrix", {})
        if matrix:
            lines.append("### Confusion matrix (expected → predicted)")
            lines.append("")
            for expected, row in matrix.items():
                pairs = ", ".join(f"{pred}: {count}" for pred, count in sorted(row.items()))
                lines.append(f"- {expected} → {pairs}")
            lines.append("")
    elif report.get("kind") == "retrieval":
        lines.append("## Retrieval metrics")
        lines.append("")
        lines.append("| Mode | Recall@1 | Recall@3 | Recall@5 | MRR | Unsupported rejection | P50 ms | P95 ms |")
        lines.append("|---|---|---|---|---|---|---|---|")
        for mode_metrics in metrics.get("modes", []):
            recall = mode_metrics.get("recall_at_k", {})
            lines.append(
                f"| {mode_metrics.get('mode')} | {recall.get('recall_at_1')} | {recall.get('recall_at_3')} "
                f"| {recall.get('recall_at_5')} | {mode_metrics.get('mrr')} "
                f"| {mode_metrics.get('unsupported_rejection_rate')} "
                f"| {mode_metrics.get('latency_ms_p50')} | {mode_metrics.get('latency_ms_p95')} |"
            )
        lines.append("")

    usage = report.get("usage")
    if usage:
        lines.append("## Usage / cost")
        lines.append("")
        lines.append(f"- Calls: {usage.get('calls')}")
        lines.append(f"- Latency P50/P95 (ms): {usage.get('latency_ms_p50')} / {usage.get('latency_ms_p95')}")
        lines.append(f"- Tokens in/out: {usage.get('input_tokens_total')} / {usage.get('output_tokens_total')}")
        lines.append(f"- Cost total: {usage.get('cost_total')} ({usage.get('cost_source')})")
        lines.append("")

    mismatches = metrics.get("mismatches")
    if mismatches:
        lines.append("## Mismatches")
        lines.append("")
        lines.append("| Case | Expected | Predicted |")
        lines.append("|---|---|---|")
        for m in mismatches:
            expected = f"{m.get('expected_route')} / {m.get('expected_handoff_reason') or m.get('expected_intent')}"
            predicted = f"{m.get('predicted_route')} / {m.get('predicted_handoff_reason') or m.get('predicted_intent')}"
            lines.append(f"| {m.get('case_id')} | {expected} | {predicted} |")
        lines.append("")

    notes = report.get("notes")
    if notes:
        lines.append("## Notes / known limitations")
        lines.append("")
        for note in notes:
            lines.append(f"- {note}")
        lines.append("")

    return "\n".join(lines)
