#!/usr/bin/env python3
"""Retrieval evaluation: Recall@K and MRR per retrieval configuration (STORY-023).

Queries come from the labelled routing dataset: the latest customer message
is the query and `expected_faq_id` the gold FAQ (None marks unsupported
questions, which measure rejection rate instead of rank quality).

Sources:
  --baseline (default) the lexical full-text reference (normalized token
            overlap ranking, same scorer as the control plane's retrieval)
  --results FILE recorded retrieval outputs: JSONL rows
            {"mode": "...", "case_id": "...", "ranked": [{"faq_key": "...",
            "score": 0.0}, ...], "latency_ms": 12}
            Multiple modes (full_text / vector / hybrid) can be recorded in
            one file and are compared side by side.

Reports are written under artifacts/test-reports/evaluation/ unless
--stdout-only.
"""

from __future__ import annotations

import argparse
import json
import sys
from pathlib import Path

EVAL_ROOT = Path(__file__).resolve().parents[1]
if str(EVAL_ROOT) not in sys.path:
    sys.path.insert(0, str(EVAL_ROOT))

from leadflow_eval import metrics, report, router  # noqa: E402
from leadflow_eval.dataset import (  # noqa: E402
    DEFAULT_DATASET,
    DEFAULT_FAQ_FIXTURE,
    dataset_info,
    last_user_message,
    load_active_faqs,
    load_cases,
)


def parse_args(argv: list[str] | None = None) -> argparse.Namespace:
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    parser.add_argument("--dataset", default=str(DEFAULT_DATASET))
    parser.add_argument("--faq", default=str(DEFAULT_FAQ_FIXTURE))
    parser.add_argument("--results", metavar="FILE", help="recorded retrieval outputs JSONL")
    parser.add_argument("--baseline-mode", default="full_text", help="mode label for the built-in lexical baseline")
    parser.add_argument("--ks", default="1,3,5", help="comma-separated K values for Recall@K")
    parser.add_argument("--evidence-threshold", type=float, default=0.5, help="unsupported-rejection threshold")
    parser.add_argument("--report-dir", default=str(report.DEFAULT_REPORT_DIR))
    parser.add_argument("--stdout-only", action="store_true")
    return parser.parse_args(argv)


def baseline_rankings(cases: list[dict], faqs: list[dict], ks: list[int]) -> dict:
    """Lexical full-text baseline: overlap-score ranking, no language filter
    (the endpoint's default); matches the control plane's scorer."""
    ranked_ids: list[list[str]] = []
    gold_ids: list[str | None] = []
    unsupported_scores: list[float] = []

    for case in cases:
        query = last_user_message(case)
        tokens = router.normalise(query)
        scored = router.score_candidates(tokens, faqs, ms_preferred=False)
        ranked = [key for _score, _shared, key, _lang in scored]
        ranked_ids.append(ranked)
        gold = case.get("expected_faq_id")
        gold_ids.append(gold)
        if gold is None:
            unsupported_scores.append(scored[0][0] if scored else 0.0)

    return {
        "ranked_ids": ranked_ids,
        "gold_ids": gold_ids,
        "unsupported_scores": unsupported_scores,
        "latencies": None,
    }


def recorded_rows_by_case(path: str, case_ids: list[str]) -> dict[str, list[dict]]:
    """Load recorded retrieval rows and require full case coverage."""
    rows_by_case: dict[str, list[dict]] = {}
    with Path(path).open(encoding="utf-8") as fh:
        for line_no, line in enumerate(fh, start=1):
            line = line.strip()
            if not line:
                continue
            row = json.loads(line)
            case_id = row.get("case_id")
            mode = row.get("mode")
            if not case_id or not mode:
                raise ValueError(f"{path}:{line_no}: row missing case_id or mode")
            rows_by_case.setdefault(case_id, []).append(row)

    missing = [case_id for case_id in case_ids if case_id not in rows_by_case]
    if missing:
        raise ValueError(f"recorded results missing {len(missing)} case(s): {missing[:5]}...")
    return rows_by_case


def build_mode_buckets(
    rows_by_case: dict[str, list[dict]],
    case_ids: list[str],
    gold_by_case: dict[str, str | None],
) -> dict[str, dict]:
    """Group recorded rows into per-mode metric buckets aligned to case order."""
    modes: dict[str, dict] = {}
    for case_id in case_ids:
        gold = gold_by_case[case_id]
        for row in rows_by_case[case_id]:
            mode = str(row["mode"])
            bucket = modes.setdefault(
                mode,
                {"ranked_ids": [], "gold_ids": [], "unsupported_scores": [], "latencies": []},
            )
            ranked = row.get("ranked", [])
            bucket["ranked_ids"].append([str(item.get("faq_key") or item.get("faq_id")) for item in ranked])
            bucket["gold_ids"].append(gold)
            scores = [item.get("score") for item in ranked if isinstance(item.get("score"), (int, float))]
            if gold is None:
                bucket["unsupported_scores"].append(scores[0] if scores else 0.0)
            if isinstance(row.get("latency_ms"), (int, float)):
                bucket["latencies"].append(float(row["latency_ms"]))
    return modes


def main(argv: list[str] | None = None) -> int:
    args = parse_args(argv)

    info = dataset_info(args.dataset)
    cases = load_cases(args.dataset)
    faqs = load_active_faqs(args.faq)
    case_ids = [str(case["case_id"]) for case in cases]
    ks = [int(k) for k in args.ks.split(",") if k.strip()]

    gold_by_case = {str(case["case_id"]): case.get("expected_faq_id") for case in cases}

    try:
        if args.results:
            rows_by_case = recorded_rows_by_case(args.results, case_ids)
            mode_buckets = build_mode_buckets(rows_by_case, case_ids, gold_by_case)
            source = f"recorded:{args.results}"
        else:
            baseline = baseline_rankings(cases, faqs, ks)
            mode_buckets = {
                args.baseline_mode: {
                    "ranked_ids": baseline["ranked_ids"],
                    "gold_ids": baseline["gold_ids"],
                    "unsupported_scores": baseline["unsupported_scores"],
                    "latencies": baseline["latencies"],
                }
            }
            source = "fixture:lexical-full-text-baseline"
    except (ValueError, json.JSONDecodeError) as exc:
        print(f"EVALUATION ERROR: {exc}", file=sys.stderr)
        return 2

    mode_metrics = []
    for mode, bucket in sorted(mode_buckets.items()):
        mode_metrics.append(
            metrics.retrieval_metrics(
                ranked_ids=bucket["ranked_ids"],
                gold_ids=bucket["gold_ids"],
                ks=ks,
                unsupported_scores=bucket["unsupported_scores"],
                evidence_threshold=args.evidence_threshold,
                latencies_ms=bucket["latencies"],
                mode=mode,
            ).to_dict()
        )

    metadata = report.run_metadata(
        kind="retrieval",
        source=source,
        dataset={
            "path": info.path,
            "sha256": info.sha256,
            "rows": info.rows,
            "faq_snapshots": list(info.faq_snapshots),
        },
        requested_model="retrieval-baseline" if not args.results else "recorded",
        prompt_schema_version="faq-search/v1",
        extra_config={
            "ks": ks,
            "evidence_threshold": args.evidence_threshold,
            "faq_fixture": str(args.faq),
        },
    )

    evaluation_report = {
        "title": "Leadflow retrieval evaluation",
        "kind": "retrieval",
        "metadata": metadata,
        "metrics": {"modes": mode_metrics},
        "notes": [
            "Gold FAQ ids use the fixture faq_key namespace (e.g. hours-saturday).",
            "Unsupported queries (expected_faq_id null) measure rejection: no candidate at or above the "
            "evidence threshold. The threshold is configuration; calibrate it from this benchmark.",
            "Baseline mode is the lexical reference; vector/hybrid comparisons require recorded results "
            "(STORY-021/022) and must never mix embedding models in one index.",
        ],
    }

    if not args.stdout_only:
        stamp = metadata["generated_at"].replace(":", "").replace("-", "")[:15]
        json_path, md_path = report.write_reports(
            Path(args.report_dir), f"retrieval-{stamp}-{info.sha256[:8]}", evaluation_report
        )
        print(f"report: {json_path}")
        print(f"report: {md_path}")

    print()
    print(f"Retrieval evaluation — {source}")
    for mode in mode_metrics:
        recall = mode["recall_at_k"]
        print(
            f"  [{mode['mode']}] queries={mode['queries']} unsupported={mode['unsupported_queries']} "
            f"R@1={recall.get('recall_at_1')} R@3={recall.get('recall_at_3')} R@5={recall.get('recall_at_5')} "
            f"MRR={mode['mrr']:.4f} rejection={mode['unsupported_rejection_rate']:.4f}"
        )

    return 0


if __name__ == "__main__":
    sys.exit(main())
