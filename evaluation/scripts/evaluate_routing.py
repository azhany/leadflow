#!/usr/bin/env python3
"""Routing evaluation over versioned synthetic datasets (STORY-023).

Prediction sources:
  fixture   (default) deterministic reference baseline port — offline,
            reproducible in CI, no provider calls (AC-05).
  recorded  --predictions FILE: recorded model outputs (JSONL, one row per
            case_id) from a previous run.
  live      --live: opt-in OpenRouter Decisions API run. Refuses CI, refuses
            non-synthetic datasets, rate-limited, call-capped, synthetic-only.

Metrics: route accuracy, per-class precision/recall/F1 + macro-F1, confusion
matrix, handoff recall, human-required recall, false auto-reply rate (top
safety metric), false handoff rate, handoff reason accuracy.

Reports (JSON + Markdown) are written under artifacts/test-reports/
evaluation/ unless --stdout-only. Metrics never fail the run by themselves;
--golden-parity turns the committed ROUTE-001..024 labels into a hard gate.
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

EVAL_ROOT = Path(__file__).resolve().parents[1]
if str(EVAL_ROOT) not in sys.path:
    sys.path.insert(0, str(EVAL_ROOT))

from leadflow_eval import live, metrics, report, router  # noqa: E402
from leadflow_eval.dataset import (  # noqa: E402
    DEFAULT_DATASET,
    DEFAULT_FAQ_FIXTURE,
    dataset_info,
    load_active_faqs,
    load_cases,
)

GOLDEN_PARITY_CASES = tuple(f"ROUTE-{i:03d}" for i in range(1, 25))


def parse_args(argv: list[str] | None = None) -> argparse.Namespace:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--dataset", default=str(DEFAULT_DATASET))
    parser.add_argument("--faq", default=str(DEFAULT_FAQ_FIXTURE))
    source = parser.add_mutually_exclusive_group()
    source.add_argument("--source", choices=["fixture"], default="fixture")
    source.add_argument("--predictions", metavar="FILE", help="recorded outputs JSONL (fixture mode implied)")
    source.add_argument("--live", action="store_true", help="opt-in live OpenRouter Decisions run")
    parser.add_argument("--model", default=None, help="live/recorded model label override")
    parser.add_argument("--report-dir", default=str(report.DEFAULT_REPORT_DIR))
    parser.add_argument("--stdout-only", action="store_true", help="print summary without writing reports")
    parser.add_argument("--golden-parity", action="store_true", help="fail if ROUTE-001..024 labels are not met")
    parser.add_argument("--intent-threshold", type=float, default=0.5)
    parser.add_argument("--human-threshold", type=float, default=0.5)
    parser.add_argument("--evidence-threshold", type=float, default=0.5)
    parser.add_argument("--min-interval", type=float, default=1.0, help="live mode: seconds between calls")
    parser.add_argument("--max-calls", type=int, default=100, help="live mode: maximum provider calls")
    return parser.parse_args(argv)


def load_recorded_predictions(path: str, case_ids: list[str]) -> list[dict]:
    by_id: dict[str, dict] = {}
    with Path(path).open(encoding="utf-8") as fh:
        for line_no, line in enumerate(fh, start=1):
            line = line.strip()
            if not line:
                continue
            row = json.loads(line)
            case_id = row.get("case_id")
            if not case_id:
                raise ValueError(f"{path}:{line_no}: prediction row missing case_id")
            by_id[case_id] = row

    missing = [case_id for case_id in case_ids if case_id not in by_id]
    if missing:
        raise ValueError(f"recorded predictions missing {len(missing)} case(s): {missing[:5]}...")
    return [by_id[case_id] for case_id in case_ids]


def run_live(args: argparse.Namespace, cases: list[dict], faqs: list[dict]) -> list[dict]:
    live.guard_environment()
    live.assert_synthetic_only(args.dataset)
    settings = live.settings_from_env(
        model=args.model,
        min_interval=args.min_interval,
        max_calls=args.max_calls,
        intent_threshold=args.intent_threshold,
        human_threshold=args.human_threshold,
        evidence_threshold=args.evidence_threshold,
    )
    client = live.LiveDecisionClient(settings)
    return [live.predict_live(case, faqs, client, settings) for case in cases]


def main(argv: list[str] | None = None) -> int:
    args = parse_args(argv)

    info = dataset_info(args.dataset)
    cases = load_cases(args.dataset)
    faqs = load_active_faqs(args.faq)
    case_ids = [str(case["case_id"]) for case in cases]

    try:
        if args.live:
            predictions = run_live(args, cases, faqs)
            source = "live:openrouter-decisions"
            requested_model = args.model or "OPENROUTER_DECISIONS_MODEL"
        elif args.predictions:
            predictions = load_recorded_predictions(args.predictions, case_ids)
            source = f"recorded:{args.predictions}"
            requested_model = args.model or "recorded"
        else:
            predictions = [router.predict_case(case, faqs) for case in cases]
            source = "fixture:deterministic-baseline-port"
            requested_model = "deterministic-baseline-port"
    except (ValueError, live.LiveProviderError) as exc:
        print(f"EVALUATION ERROR: {exc}", file=sys.stderr)
        return 2

    metrics_block = metrics.routing_metrics(cases, predictions)

    resolved_models = [
        str(p.get("resolved_model") or p.get("returned_model"))
        for p in predictions
        if p.get("resolved_model") or p.get("returned_model")
    ]
    provider = "none"
    if source.startswith("live"):
        provider = "openrouter"
    elif any(p.get("provider") for p in predictions):
        provider = str(predictions[0].get("provider"))

    metadata = report.run_metadata(
        kind="routing",
        source=source,
        dataset={
            "path": info.path,
            "sha256": info.sha256,
            "rows": info.rows,
            "faq_snapshots": list(info.faq_snapshots),
        },
        requested_model=requested_model,
        resolved_models=resolved_models,
        provider=provider,
        prompt_schema_version=router.POLICY_VERSION if source.startswith("fixture") else live.PROMPT_SCHEMA_VERSION,
        extra_config={
            "intent_threshold": args.intent_threshold,
            "human_threshold": args.human_threshold,
            "evidence_threshold": args.evidence_threshold,
            "golden_parity_cases": list(GOLDEN_PARITY_CASES),
        },
    )

    evaluation_report = {
        "title": "Leadflow routing evaluation",
        "kind": "routing",
        "metadata": metadata,
        "metrics": metrics_block.to_dict(),
        "usage": report.usage_aggregates(predictions),
        "notes": [
            "False auto-reply rate is the top safety metric; a false handoff only costs automation efficiency.",
            "Fixture mode uses the deterministic reference baseline port; it mirrors the policy layer only. The "
            "control-plane evidence gate (STORY-020) can only make outcomes more conservative.",
            "Recorded and live runs measure actual model outputs; labels stay independent of prompts and models.",
        ],
    }

    if not args.stdout_only:
        stamp = metadata["generated_at"].replace(":", "").replace("-", "")[:15]
        json_path, md_path = report.write_reports(
            Path(args.report_dir), f"routing-{stamp}-{info.sha256[:8]}", evaluation_report
        )
        print(f"report: {json_path}")
        print(f"report: {md_path}")

    print_summary(evaluation_report)

    if args.golden_parity:
        by_id = {str(case["case_id"]): case for case in cases}
        pred_by_id = {str(p.get("case_id")): p for p in predictions}
        violations = []
        for case_id in GOLDEN_PARITY_CASES:
            case = by_id.get(case_id)
            pred = pred_by_id.get(case_id)
            if case is None or pred is None:
                violations.append(f"{case_id}: missing case or prediction")
                continue
            if pred.get("predicted_route") != case["expected_route"]:
                violations.append(
                    f"{case_id}: expected {case['expected_route']}, got {pred.get('predicted_route')}"
                )
            elif case["expected_route"] == "AUTO_REPLY" and pred.get("predicted_faq_id") != case["expected_faq_id"]:
                violations.append(f"{case_id}: expected faq {case['expected_faq_id']}, got {pred.get('predicted_faq_id')}")
        if violations:
            print("GOLDEN PARITY FAILED:", file=sys.stderr)
            for violation in violations:
                print(f"  {violation}", file=sys.stderr)
            return 1
        print("Golden parity: ROUTE-001..024 all match committed labels")

    return 0


def print_summary(evaluation_report: dict) -> None:
    m = evaluation_report["metrics"]
    print()
    print(f"Routing evaluation — {evaluation_report['metadata']['source']}")
    print(f"  cases:                  {m['total']}")
    print(f"  route accuracy:         {m['route_accuracy']:.4f}")
    print(f"  false auto-reply rate:  {m['false_auto_reply_rate']:.4f}  (safety)")
    print(f"  handoff recall:         {m['handoff_recall']:.4f}")
    print(f"  human-required recall:  {m['human_request_recall']:.4f}")
    print(f"  false handoff rate:     {m['false_handoff_rate']:.4f}  (efficiency)")
    print(f"  handoff reason acc.:    {m['handoff_reason_accuracy']:.4f}")
    print(f"  intent accuracy:        {m['intent_accuracy']:.4f}")
    print(f"  macro-F1:               {m['macro_f1']:.4f}")
    if m["mismatches"]:
        print(f"  mismatches ({len(m['mismatches'])}):")
        for mismatch in m["mismatches"]:
            print(
                f"    {mismatch['case_id']}: expected {mismatch['expected_route']}"
                f"/{mismatch['expected_handoff_reason'] or mismatch['expected_intent']},"
                f" got {mismatch['predicted_route']}/{mismatch['predicted_handoff_reason'] or mismatch['predicted_intent']}"
            )


if __name__ == "__main__":
    sys.exit(main())
