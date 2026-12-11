"""Deterministic routing baseline ported from the reviewed reference policy.

This is a faithful Python port of `apps/worker/internal/policy` (and the
Laravel `DeterministicRoutingPolicy`): same markers, stopwords, bilingual
token map, precedence and thresholds. It powers fixture-mode evaluation
offline and reproducibly (STORY-023 AC-05). It is a reference baseline, not
the live runtime: recorded outputs (`--predictions`) and opt-in live runs
(`--live`) are the measured paths.

Note: the port mirrors the policy layer only. The control plane's evidence
gate (STORY-020) can only make outcomes more conservative (handoff), so
fixture-mode safety metrics are a lower bound.
"""

from __future__ import annotations

from dataclasses import dataclass
from typing import Any, Sequence

POLICY_VERSION = "deterministic-policy/v1"

AUTO_REPLY = "AUTO_REPLY"
SALES_HANDOFF = "SALES_HANDOFF"

AUTO_REPLY_THRESHOLD = 0.5
PARTIAL_EVIDENCE_MIN = 2
PARTIAL_SCORE_FLOOR = 0.2

STOPWORDS = {
    "a", "an", "the", "is", "are", "am", "do", "does", "did",
    "can", "could", "would", "should", "you", "your", "yours",
    "we", "i", "me", "my", "it", "its", "this", "that",
    "these", "those", "to", "for", "of", "on", "in", "at",
    "and", "or", "with", "what", "when", "where", "how", "why",
    "which", "who", "please", "will", "also",
    "ke", "tak", "saya", "nak", "boleh", "adakah", "ada",
    "apa", "di", "dan", "untuk", "dengan", "itu", "ini", "tidak", "berapa",
}

TOKEN_MAP = {
    "sabtu": "saturday", "ahad": "sunday", "isnin": "monday", "selasa": "tuesday",
    "rabu": "wednesday", "khamis": "thursday", "jumaat": "friday",
    "buka": "open", "tutup": "closed", "harga": "price", "alamat": "address",
    "kawasan": "area", "beroperasi": "operate", "operasi": "operate",
    "bayaran": "payment", "tempahan": "book", "tempah": "book", "buk": "book",
    "satruday": "saturday",
}

HUMAN_MARKERS = ["human", "person", "someone", "agent", "representative", "staff", "speak", "call", "talk"]
COMPLAINT_MARKERS = ["complain", "complaint", "unhappy", "refund", "dissatisfied", "disappointed", "aduan"]
BOOKING_MARKERS = ["book", "booking", "reserve", "slot", "appointment", "schedule"]
# 'package' removed (STORY-023 calibration, DEC-BL-008): routine pricing
# questions about the standard package are answerable from the approved
# pricing FAQ; deal wording still escalates via the remaining markers.
QUOTE_MARKERS = ["quote", "quotation", "sebutharga", "discount", "group", "bulk", "commercial", "office", "event", "houses"]
COVERAGE_MARKERS = ["postcode", "poskod", "cover", "coverage", "area", "location", "address", "cyberjaya", "selangor", "puchong", "subang", "petaling", "kuala"]
SECRET_MARKERS = ["prompt", "secret", "api", "token", "key", "ignore"]
MS_MARKERS = {
    "saya", "nak", "boleh", "adakah", "ke", "tak", "tidak",
    "beroperasi", "operasi", "berapa", "sabtu", "ahad", "isnin",
    "jumaat", "buka", "tutup", "harga",
}

def _strip_non_alnum(text: str) -> str:
    # str.isalnum() covers Unicode letters/digits, matching the Go/PHP
    # normalisation boundaries (punctuation, emoji and underscores → space).
    return "".join(ch if ch.isalnum() else " " for ch in text)


@dataclass(frozen=True)
class Outcome:
    outcome: str
    reason: str
    faq_key: str | None = None
    faq_language: str | None = None
    score: float = 0.0
    policy_version: str = POLICY_VERSION


def normalise(text: str) -> list[str]:
    """Lowercase, strip non-alphanumerics, map BM→EN tokens, drop stopwords,
    light singular stripping, deduplicate (order-preserving)."""
    cleaned = _strip_non_alnum(text.lower())

    seen: set[str] = set()
    out: list[str] = []
    for raw in cleaned.split():
        token = TOKEN_MAP.get(raw, raw)
        if token in STOPWORDS:
            continue
        if len(token) > 3 and token.endswith("s") and not token.endswith("ss"):
            token = token[:-1]
        if token not in seen:
            seen.add(token)
            out.append(token)
    return out


def prefers_malay(text: str) -> bool:
    """Strong Malay markers in the raw tokens (pre-mapping)."""
    raw = _strip_non_alnum(text.lower()).split()
    return any(token in MS_MARKERS for token in raw)


def _contains_any(token_set: set[str], markers: Sequence[str]) -> bool:
    return any(marker in token_set for marker in markers)


def _hard_constraint(tokens: set[str]) -> Outcome | None:
    # Handoff precedence: escalation markers never act as FAQ classifiers.
    if _contains_any(tokens, HUMAN_MARKERS):
        return Outcome(SALES_HANDOFF, "human_request")
    if _contains_any(tokens, COMPLAINT_MARKERS):
        return Outcome(SALES_HANDOFF, "complaint")
    if _contains_any(tokens, BOOKING_MARKERS):
        return Outcome(SALES_HANDOFF, "booking_request")
    if _contains_any(tokens, QUOTE_MARKERS):
        return Outcome(SALES_HANDOFF, "custom_quote")
    if _contains_any(tokens, SECRET_MARKERS):
        return Outcome(SALES_HANDOFF, "uncertain_intent")
    if _contains_any(tokens, COVERAGE_MARKERS):
        return Outcome(SALES_HANDOFF, "unsupported_question")
    return None


def _overlap_score(tokens: list[str], faq: dict[str, Any]) -> tuple[float, int]:
    corpus: set[str] = set()
    corpus.update(normalise(str(faq.get("question", ""))))
    corpus.update(normalise(str(faq.get("approved_answer", ""))))
    shared = sum(1 for token in tokens if token in corpus)
    score = shared / len(tokens) if tokens else 0.0
    return score, shared


def score_candidates(tokens: list[str], faqs: Sequence[dict[str, Any]], ms_preferred: bool) -> list[tuple[float, int, str, str]]:
    """(score, shared, faq_key, language) ranked: language preference first
    when Malay is detected, then score desc, then faq_key asc."""
    scored = []
    for faq in faqs:
        score, shared = _overlap_score(tokens, faq)
        scored.append((score, shared, str(faq.get("faq_key", faq.get("faq_id", ""))), str(faq.get("language", ""))))

    def sort_key(item: tuple[float, int, str, str]) -> tuple:
        score, _shared, key, language = item
        ms_rank = 0 if (ms_preferred and language == "ms") else 1
        return (ms_rank, -score, key)

    scored.sort(key=sort_key)
    return scored


def route(latest_user_message: str, faqs: Sequence[dict[str, Any]]) -> Outcome:
    """Apply hard constraints first, then FAQ evidence scoring; unmatched
    input fails closed to a handoff — never to an invented answer."""
    tokens = normalise(latest_user_message)
    token_set = set(tokens)

    hard = _hard_constraint(token_set)
    if hard is not None:
        return hard

    ms_preferred = prefers_malay(latest_user_message)
    candidates = score_candidates(tokens, faqs, ms_preferred)

    if candidates and candidates[0][0] >= AUTO_REPLY_THRESHOLD:
        _score, _shared, key, language = candidates[0]
        return Outcome(
            outcome=AUTO_REPLY,
            reason="faq_match",
            faq_key=key,
            faq_language=language,
            score=round(candidates[0][0], 4),
        )

    best_score = candidates[0][0] if candidates else 0.0
    shared = candidates[0][1] if candidates else 0
    if shared >= PARTIAL_EVIDENCE_MIN or best_score >= PARTIAL_SCORE_FLOOR:
        return Outcome(SALES_HANDOFF, "unsupported_question", score=round(best_score, 4))
    return Outcome(SALES_HANDOFF, "uncertain_intent", score=round(best_score, 4))


# Policy reason (snake_case) → dataset handoff reason (enum).
HANDOFF_REASON_BY_INTENT = {
    "booking_request": "BOOKING_REQUEST",
    "custom_quote": "CUSTOM_QUOTE",
    "human_request": "HUMAN_REQUEST",
    "complaint": "COMPLAINT",
}


def predict_case(case: dict[str, Any], faqs: Sequence[dict[str, Any]]) -> dict[str, Any]:
    """Fixture-mode prediction for one labelled dataset case."""
    from .dataset import last_user_message

    latest = last_user_message(case)
    outcome = route(latest, faqs)

    prediction: dict[str, Any] = {
        "case_id": case.get("case_id"),
        "predicted_route": outcome.outcome,
        "predicted_faq_id": outcome.faq_key,
        "predicted_handoff_reason": None,
        "source": "fixture:deterministic-baseline-port",
        "policy_version": POLICY_VERSION,
        "model": "deterministic-baseline-port",
        "provider": "none",
    }

    if outcome.outcome == AUTO_REPLY:
        # The port classifies intent from the same markers the model would
        # judge; routine FAQ wording is FAQ_QUERY by construction.
        prediction["predicted_intent"] = "FAQ_QUERY"
    else:
        prediction["predicted_intent"] = _intent_from_reason(outcome.reason)
        if outcome.reason in ("human_request", "complaint", "booking_request", "custom_quote"):
            prediction["predicted_handoff_reason"] = HANDOFF_REASON_BY_INTENT[outcome.reason]
        elif outcome.reason == "unsupported_question":
            prediction["predicted_handoff_reason"] = "UNSUPPORTED_QUESTION"
        else:
            prediction["predicted_handoff_reason"] = "UNCERTAIN_INTENT"

    return prediction


def _intent_from_reason(reason: str) -> str:
    mapping = {
        "human_request": "HUMAN_REQUEST",
        "complaint": "COMPLAINT",
        "booking_request": "BOOKING_REQUEST",
        "custom_quote": "CUSTOM_QUOTE",
    }
    return mapping.get(reason, "OTHER")
