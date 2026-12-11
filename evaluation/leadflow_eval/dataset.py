"""Dataset loading and provenance for versioned synthetic evaluation data."""

from __future__ import annotations

import hashlib
import json
from dataclasses import dataclass
from pathlib import Path
from typing import Any

REPO_ROOT = Path(__file__).resolve().parents[2]
DEFAULT_DATASET = REPO_ROOT / "testdata" / "lead-routing-cases.jsonl"
DEFAULT_FAQ_FIXTURE = REPO_ROOT / "testdata" / "faq-fixture.json"


@dataclass(frozen=True)
class DatasetInfo:
    """Provenance metadata for one dataset file (docs/EVALUATION.md §9)."""

    path: str
    sha256: str
    rows: int
    faq_snapshots: tuple[str, ...]


def load_cases(path: str | Path = DEFAULT_DATASET) -> list[dict[str, Any]]:
    """Load labelled routing cases from JSONL, preserving file order."""
    cases: list[dict[str, Any]] = []
    with Path(path).open(encoding="utf-8") as fh:
        for line_no, line in enumerate(fh, start=1):
            line = line.strip()
            if not line:
                continue
            try:
                cases.append(json.loads(line))
            except json.JSONDecodeError as exc:  # pragma: no cover - defensive
                raise ValueError(f"{path}:{line_no}: invalid JSON: {exc}") from exc
    return cases


def dataset_info(path: str | Path = DEFAULT_DATASET) -> DatasetInfo:
    """Compute the dataset provenance block recorded in every report."""
    resolved = Path(path)
    raw = resolved.read_bytes()
    cases = load_cases(resolved)
    snapshots = tuple(sorted({str(case.get("business_faq_snapshot", "")) for case in cases}))
    return DatasetInfo(
        path=str(resolved),
        sha256=hashlib.sha256(raw).hexdigest(),
        rows=len(cases),
        faq_snapshots=snapshots,
    )


def last_user_message(case: dict[str, Any]) -> str:
    """The latest customer message is what routing/retrieval must judge."""
    for turn in reversed(case.get("conversation", [])):
        if turn.get("role") == "user":
            return str(turn.get("content", ""))
    return ""


def load_active_faqs(path: str | Path = DEFAULT_FAQ_FIXTURE) -> list[dict[str, Any]]:
    """Active+approved FAQ entries from the synthetic fixture (the corpus
    retrieval and the fixture router may see)."""
    fixture = json.loads(Path(path).read_text(encoding="utf-8"))
    entries = fixture.get("entries", [])
    return [
        entry
        for entry in entries
        if str(entry.get("status", "")).upper() == "APPROVED" and bool(entry.get("active", False))
    ]
