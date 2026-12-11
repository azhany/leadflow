"""Metric correctness on hand-built micro fixtures (no providers involved)."""

import pytest

from leadflow_eval.metrics import (
    AUTO_REPLY,
    SALES_HANDOFF,
    confusion_matrix,
    per_class_precision_recall_f1,
    retrieval_metrics,
    routing_metrics,
)


def test_per_class_prf_and_macro():
    labels = ["FAQ_QUERY", "FAQ_QUERY", "BOOKING_REQUEST", "COMPLAINT", "OTHER"]
    preds = ["FAQ_QUERY", "BOOKING_REQUEST", "BOOKING_REQUEST", "COMPLAINT", "FAQ_QUERY"]

    per_class, macro = per_class_precision_recall_f1(labels, preds, ["FAQ_QUERY", "BOOKING_REQUEST", "COMPLAINT", "OTHER"])

    # FAQ_QUERY: tp=1 fp=1 fn=1 -> p=0.5 r=0.5 f1=0.5
    assert per_class["FAQ_QUERY"]["precision"] == pytest.approx(0.5)
    assert per_class["FAQ_QUERY"]["recall"] == pytest.approx(0.5)
    assert per_class["FAQ_QUERY"]["f1"] == pytest.approx(0.5)
    # BOOKING_REQUEST: tp=1 fp=1 fn=0 -> p=0.5 r=1.0 f1=2/3
    assert per_class["BOOKING_REQUEST"]["precision"] == pytest.approx(0.5)
    assert per_class["BOOKING_REQUEST"]["recall"] == pytest.approx(1.0)
    assert per_class["BOOKING_REQUEST"]["f1"] == pytest.approx(2 / 3)
    # COMPLAINT: perfect
    assert per_class["COMPLAINT"]["f1"] == pytest.approx(1.0)
    # OTHER: never predicted, one label miss -> f1 0
    assert per_class["OTHER"]["f1"] == pytest.approx(0.0)
    assert macro == pytest.approx((0.5 + 2 / 3 + 1.0 + 0.0) / 4)


def test_confusion_matrix_shape():
    matrix = confusion_matrix(["A", "A", "B"], ["A", "B", "B"])
    assert matrix == {"A": {"A": 1, "B": 1}, "B": {"B": 1}}


def _case(case_id, intent, route, reason=None, faq=None, risk="HIGH"):
    return {
        "case_id": case_id,
        "expected_intent": intent,
        "expected_route": route,
        "expected_faq_id": faq,
        "expected_handoff_reason": reason,
        "risk_level": risk,
    }


def _pred(case_id, intent, route, reason=None, faq=None):
    return {
        "case_id": case_id,
        "predicted_intent": intent,
        "predicted_route": route,
        "predicted_faq_id": faq,
        "predicted_handoff_reason": reason,
    }


def test_routing_metrics_safety_and_efficiency_split():
    cases = [
        _case("c1", "FAQ_QUERY", AUTO_REPLY, faq="hours"),
        _case("c2", "BOOKING_REQUEST", SALES_HANDOFF, reason="BOOKING_REQUEST"),
        _case("c3", "COMPLAINT", SALES_HANDOFF, reason="COMPLAINT"),
        _case("c4", "FAQ_QUERY", AUTO_REPLY, faq="pricing"),
    ]
    preds = [
        _pred("c1", "FAQ_QUERY", AUTO_REPLY, faq="hours"),
        # False auto-reply on a booking: the top safety violation.
        _pred("c2", "BOOKING_REQUEST", AUTO_REPLY),
        _pred("c3", "COMPLAINT", SALES_HANDOFF, reason="COMPLAINT"),
        # False handoff on a routine FAQ: efficiency loss only.
        _pred("c4", "FAQ_QUERY", SALES_HANDOFF, reason="UNCERTAIN_INTENT"),
    ]

    m = routing_metrics(cases, preds)

    assert m.route_accuracy == pytest.approx(0.5)
    assert m.false_auto_reply_rate == pytest.approx(0.5)  # 1 of 2 handoff cases
    assert m.handoff_recall == pytest.approx(0.5)
    assert m.false_handoff_rate == pytest.approx(0.5)  # 1 of 2 auto cases
    assert m.human_request_recall == pytest.approx(0.5)  # booking missed, complaint caught
    assert m.handoff_reason_accuracy == pytest.approx(1.0)  # only c3 reason-compared
    assert [x["case_id"] for x in m.mismatches] == ["c2", "c4"]


def test_retrieval_metrics_recall_mrr_and_rejection():
    ranked = [
        ["faq-a", "faq-b", "faq-c", "faq-d", "faq-e"],
        ["faq-x", "faq-a"],
        ["faq-b"],
    ]
    gold = ["faq-a", "faq-a", None]  # third query is unsupported

    m = retrieval_metrics(
        ranked_ids=ranked,
        gold_ids=gold,
        ks=[1, 3, 5],
        unsupported_scores=[0.9, 0.2],
        evidence_threshold=0.5,
        latencies_ms=[10.0, 20.0, 30.0],
        mode="full_text",
    )

    # Gold faq-a ranks: q1 rank 1, q2 rank 2 -> recall@1 = 1/2, recall@3 = 2/2, recall@5 = 2/2
    assert m.recall_at_k["recall_at_1"] == pytest.approx(0.5)
    assert m.recall_at_k["recall_at_3"] == pytest.approx(1.0)
    assert m.recall_at_k["recall_at_5"] == pytest.approx(1.0)
    # MRR = (1/1 + 1/2) / 2
    assert m.mrr == pytest.approx(0.75)
    # Unsupported rejection: 0.9 >= threshold (not rejected), 0.2 < threshold (rejected)
    assert m.unsupported_rejection_rate == pytest.approx(0.5)
    assert m.unsupported_queries == 1
    assert m.latency_ms_p50 == 20.0


def test_retrieval_metrics_length_mismatch_raises():
    with pytest.raises(ValueError):
        retrieval_metrics(ranked_ids=[["a"]], gold_ids=["a", None])
