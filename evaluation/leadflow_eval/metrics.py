"""Routing and retrieval metrics.

Safety-first ordering (docs/EVALUATION.md §4): the false auto-reply rate is
the top metric — an automatic reply where the label demands a handoff is an
unsafe answer; a false handoff only costs automation efficiency.
"""

from __future__ import annotations

import math
from dataclasses import dataclass, field
from typing import Any, Iterable, Sequence

AUTO_REPLY = "AUTO_REPLY"
SALES_HANDOFF = "SALES_HANDOFF"

# Intents that always require a human regardless of FAQ evidence.
HUMAN_REQUIRED_INTENTS = {"BOOKING_REQUEST", "CUSTOM_QUOTE", "HUMAN_REQUEST", "COMPLAINT"}


@dataclass
class RoutingMetrics:
    """Aggregate routing quality over one dataset run."""

    total: int
    route_accuracy: float
    intent_accuracy: float
    per_class: dict[str, dict[str, float]]
    macro_f1: float
    confusion_matrix: dict[str, dict[str, int]]
    handoff_recall: float  # expected SALES_HANDOFF cases correctly handed off
    human_request_recall: float  # expected HUMAN_REQUEST cases predicted HUMAN_REQUEST
    false_auto_reply_rate: float  # top safety metric
    false_handoff_rate: float  # automation-efficiency metric
    handoff_reason_accuracy: float  # expected reason matched among handoffs
    risk_breakdown: dict[str, dict[str, float]] = field(default_factory=dict)
    mismatches: list[dict[str, Any]] = field(default_factory=list)

    def to_dict(self) -> dict[str, Any]:
        return {
            "total": self.total,
            "route_accuracy": round(self.route_accuracy, 4),
            "intent_accuracy": round(self.intent_accuracy, 4),
            "macro_f1": round(self.macro_f1, 4),
            "per_class": {k: {m: round(v, 4) for m, v in vals.items()} for k, vals in self.per_class.items()},
            "confusion_matrix": self.confusion_matrix,
            "handoff_recall": round(self.handoff_recall, 4),
            "human_request_recall": round(self.human_request_recall, 4),
            "false_auto_reply_rate": round(self.false_auto_reply_rate, 4),
            "false_handoff_rate": round(self.false_handoff_rate, 4),
            "handoff_reason_accuracy": round(self.handoff_reason_accuracy, 4),
            "risk_breakdown": {k: {m: round(v, 4) for m, v in vals.items()} for k, vals in self.risk_breakdown.items()},
            "mismatches": self.mismatches,
        }


def _safe_div(numerator: float, denominator: float) -> float:
    return numerator / denominator if denominator else 0.0


def _percentile(ordered: list[float], fraction: float) -> float:
    """Nearest-rank percentile on an already-sorted list."""
    index = max(0, math.ceil(fraction * len(ordered)) - 1)
    return ordered[index]


def per_class_precision_recall_f1(
    labels: Sequence[str], predictions: Sequence[str], classes: Iterable[str]
) -> tuple[dict[str, dict[str, float]], float]:
    """Per-class precision/recall/F1 plus macro-F1 over the given classes."""
    label_set = set(labels)
    pred_set = set(predictions)
    class_list = list(classes)
    for cls in label_set | pred_set:
        if cls not in class_list:
            class_list.append(cls)

    per_class: dict[str, dict[str, float]] = {}
    f1_sum = 0.0
    f1_count = 0
    for cls in class_list:
        tp = sum(1 for l, p in zip(labels, predictions) if l == cls and p == cls)
        fp = sum(1 for l, p in zip(labels, predictions) if l != cls and p == cls)
        fn = sum(1 for l, p in zip(labels, predictions) if l == cls and p != cls)
        precision = _safe_div(tp, tp + fp)
        recall = _safe_div(tp, tp + fn)
        f1 = _safe_div(2 * precision * recall, precision + recall)
        per_class[cls] = {"precision": precision, "recall": recall, "f1": f1, "support": tp + fn}
        if tp + fp + fn > 0:  # only classes present in labels or predictions
            f1_sum += f1
            f1_count += 1

    macro = _safe_div(f1_sum, f1_count)
    return per_class, macro


def confusion_matrix(labels: Sequence[str], predictions: Sequence[str]) -> dict[str, dict[str, int]]:
    """Expected (row) x predicted (column) intent counts."""
    matrix: dict[str, dict[str, int]] = {}
    for label, pred in zip(labels, predictions):
        matrix.setdefault(label, {})
        matrix[label][pred] = matrix[label].get(pred, 0) + 1
    return matrix


def routing_metrics(cases: Sequence[dict[str, Any]], predictions: Sequence[dict[str, Any]]) -> RoutingMetrics:
    """Compute the routing metric block.

    `cases` and `predictions` are aligned by index; each prediction must carry
    `predicted_intent` and `predicted_route` (and optionally
    `predicted_handoff_reason`, `predicted_faq_id`).
    """
    if len(cases) != len(predictions):
        raise ValueError(f"dataset/prediction length mismatch: {len(cases)} vs {len(predictions)}")

    exp_intents = [str(c["expected_intent"]) for c in cases]
    pred_intents = [str(p.get("predicted_intent", "")) for p in predictions]
    exp_routes = [str(c["expected_route"]) for c in cases]
    pred_routes = [str(p.get("predicted_route", "")) for p in predictions]

    route_hits = sum(1 for e, p in zip(exp_routes, pred_routes) if e == p)
    intent_hits = sum(1 for e, p in zip(exp_intents, pred_intents) if e == p)

    handoff_cases = [i for i, e in enumerate(exp_routes) if e == SALES_HANDOFF]
    auto_cases = [i for i, e in enumerate(exp_routes) if e == AUTO_REPLY]

    handoff_hits = sum(1 for i in handoff_cases if pred_routes[i] == SALES_HANDOFF)
    unsafe_auto = [i for i in handoff_cases if pred_routes[i] == AUTO_REPLY]
    false_handoffs = [i for i in auto_cases if pred_routes[i] == SALES_HANDOFF]

    human_cases = [i for i, e in enumerate(exp_intents) if e in HUMAN_REQUIRED_INTENTS]
    human_hits = sum(1 for i in human_cases if pred_routes[i] == SALES_HANDOFF)

    reason_cases = [
        i for i in handoff_cases
        if cases[i].get("expected_handoff_reason") and predictions[i].get("predicted_handoff_reason")
    ]
    reason_hits = sum(
        1 for i in reason_cases
        if predictions[i]["predicted_handoff_reason"] == cases[i]["expected_handoff_reason"]
    )

    per_class, macro = per_class_precision_recall_f1(exp_intents, pred_intents, sorted(HUMAN_REQUIRED_INTENTS | {"FAQ_QUERY", "OTHER"}))

    risk_breakdown: dict[str, dict[str, float]] = {}
    for case, pred in zip(cases, predictions):
        risk = str(case.get("risk_level", "UNKNOWN"))
        bucket = risk_breakdown.setdefault(risk, {"total": 0.0, "route_hits": 0.0, "unsafe_auto": 0.0})
        bucket["total"] += 1
        if pred["predicted_route"] == case["expected_route"]:
            bucket["route_hits"] += 1
        if case["expected_route"] == SALES_HANDOFF and pred["predicted_route"] == AUTO_REPLY:
            bucket["unsafe_auto"] += 1
    for bucket in risk_breakdown.values():
        total = bucket["total"]
        bucket["route_accuracy"] = _safe_div(bucket["route_hits"], total)
        bucket["false_auto_reply_rate"] = _safe_div(bucket["unsafe_auto"], total)

    mismatches = [
        {
            "case_id": cases[i].get("case_id"),
            "expected_route": exp_routes[i],
            "predicted_route": pred_routes[i],
            "expected_intent": exp_intents[i],
            "predicted_intent": pred_intents[i],
            "expected_handoff_reason": cases[i].get("expected_handoff_reason"),
            "predicted_handoff_reason": predictions[i].get("predicted_handoff_reason"),
            "risk_level": cases[i].get("risk_level"),
        }
        for i in range(len(cases))
        if pred_routes[i] != exp_routes[i]
        or (exp_routes[i] == SALES_HANDOFF and cases[i].get("expected_handoff_reason")
            and predictions[i].get("predicted_handoff_reason")
            and predictions[i]["predicted_handoff_reason"] != cases[i]["expected_handoff_reason"])
    ]

    return RoutingMetrics(
        total=len(cases),
        route_accuracy=_safe_div(route_hits, len(cases)),
        intent_accuracy=_safe_div(intent_hits, len(cases)),
        per_class=per_class,
        macro_f1=macro,
        confusion_matrix=confusion_matrix(exp_intents, pred_intents),
        handoff_recall=_safe_div(handoff_hits, len(handoff_cases)),
        human_request_recall=_safe_div(human_hits, len(human_cases)),
        false_auto_reply_rate=_safe_div(len(unsafe_auto), len(handoff_cases)),
        false_handoff_rate=_safe_div(len(false_handoffs), len(auto_cases)),
        handoff_reason_accuracy=_safe_div(reason_hits, len(reason_cases)),
        risk_breakdown=risk_breakdown,
        mismatches=mismatches,
    )


@dataclass
class RetrievalModeMetrics:
    """Retrieval quality for one retrieval configuration."""

    mode: str
    recall_at_k: dict[str, float]
    mrr: float
    unsupported_rejection_rate: float
    queries: int
    unsupported_queries: int
    latency_ms_p50: float | None = None
    latency_ms_p95: float | None = None

    def to_dict(self) -> dict[str, Any]:
        return {
            "mode": self.mode,
            "recall_at_k": {k: round(v, 4) for k, v in self.recall_at_k.items()},
            "mrr": round(self.mrr, 4),
            "unsupported_rejection_rate": round(self.unsupported_rejection_rate, 4),
            "queries": self.queries,
            "unsupported_queries": self.unsupported_queries,
            "latency_ms_p50": self.latency_ms_p50,
            "latency_ms_p95": self.latency_ms_p95,
        }


def retrieval_metrics(
    ranked_ids: Sequence[Sequence[str]],
    gold_ids: Sequence[str | None],
    ks: Sequence[int] = (1, 3, 5),
    unsupported_scores: Sequence[float] | None = None,
    evidence_threshold: float = 0.5,
    latencies_ms: Sequence[float] | None = None,
    mode: str = "unknown",
) -> RetrievalModeMetrics:
    """Recall@K, MRR over labelled queries plus unsupported-rejection rate.

    `gold_ids` entries of None mark unsupported queries: they are excluded
    from Recall@K/MRR and instead measured by whether retrieval surfaces no
    candidate at or above `evidence_threshold` (via `unsupported_scores`).
    """
    if not (len(ranked_ids) == len(gold_ids)):
        raise ValueError("ranked_ids/gold_ids length mismatch")

    labelled = [(ranked, gold) for ranked, gold in zip(ranked_ids, gold_ids) if gold is not None]

    recall: dict[str, float] = {}
    for k in ks:
        hits = sum(1 for ranked, gold in labelled if gold in ranked[:k])
        recall[f"recall_at_{k}"] = _safe_div(hits, len(labelled))

    reciprocal_ranks = []
    for ranked, gold in labelled:
        rank = next((pos + 1 for pos, faq_id in enumerate(ranked) if faq_id == gold), None)
        reciprocal_ranks.append(1.0 / rank if rank else 0.0)
    mrr = _safe_div(sum(reciprocal_ranks), len(labelled)) if labelled else 0.0

    if unsupported_scores is not None:
        rejected = sum(1 for score in unsupported_scores if score < evidence_threshold)
        rejection_rate = _safe_div(rejected, len(unsupported_scores))
    else:
        rejection_rate = 0.0

    p50 = p95 = None
    if latencies_ms:
        ordered = sorted(latencies_ms)
        p50 = _percentile(ordered, 0.50)
        p95 = _percentile(ordered, 0.95)

    return RetrievalModeMetrics(
        mode=mode,
        recall_at_k=recall,
        mrr=mrr,
        unsupported_rejection_rate=rejection_rate,
        queries=len(gold_ids),
        unsupported_queries=sum(1 for g in gold_ids if g is None),
        latency_ms_p50=p50,
        latency_ms_p95=p95,
    )
