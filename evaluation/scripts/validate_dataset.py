#!/usr/bin/env python3
"""Validates testdata/lead-routing-cases.jsonl against its JSON Schema.

Also checks dataset-only invariants: unique case_id values and that every
referenced expected_faq_id exists in testdata/faq-fixture.json. Exits non-zero
on any failure. Stdlib + jsonschema only; safe for CI.
"""

import json
import sys
from pathlib import Path

from jsonschema import Draft202012Validator, FormatChecker

ROOT = Path(__file__).resolve().parents[2]
SCHEMA_PATH = ROOT / "testdata" / "lead-routing-case.schema.json"
DATASET_PATH = ROOT / "testdata" / "lead-routing-cases.jsonl"
FAQ_PATH = ROOT / "testdata" / "faq-fixture.json"


def main() -> int:
    schema = json.loads(SCHEMA_PATH.read_text(encoding="utf-8"))
    validator = Draft202012Validator(schema, format_checker=FormatChecker())

    faq_fixture = json.loads(FAQ_PATH.read_text(encoding="utf-8"))
    faq_ids = {entry["faq_id"] for entry in faq_fixture.get("entries", [])}

    failures: list[str] = []
    seen_ids: set[str] = set()
    total = 0

    with DATASET_PATH.open(encoding="utf-8") as fh:
        for line_no, line in enumerate(fh, start=1):
            line = line.strip()
            if not line:
                continue
            total += 1
            try:
                row = json.loads(line)
            except json.JSONDecodeError as exc:
                failures.append(f"line {line_no}: invalid JSON: {exc}")
                continue
            for error in validator.iter_errors(row):
                failures.append(f"line {line_no} ({row.get('case_id', '?')}): {error.message}")
            case_id = row.get("case_id")
            if case_id in seen_ids:
                failures.append(f"line {line_no}: duplicate case_id {case_id}")
            seen_ids.add(case_id)
            faq_id = row.get("expected_faq_id")
            if faq_id and faq_ids and faq_id not in faq_ids:
                failures.append(f"line {line_no} ({case_id}): expected_faq_id {faq_id!r} not in faq-fixture.json")

    print(f"lines validated: {total}")
    if failures:
        for failure in failures:
            print(f"FAIL {failure}")
        print(f"\n{len(failures)} dataset problem(s) found")
        return 1

    print("Dataset valid")
    return 0


if __name__ == "__main__":
    sys.exit(main())
