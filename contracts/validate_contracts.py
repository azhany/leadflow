#!/usr/bin/env python3
"""Validates contract fixtures against the JSON Schemas in this directory.

Valid fixtures must validate; invalid fixtures must fail. Exits non-zero on
any mismatch so CI can gate on it. Uses only the `jsonschema` package.
"""

import json
import sys
from pathlib import Path

from jsonschema import Draft202012Validator, FormatChecker, ValidationError

ROOT = Path(__file__).resolve().parent

FIXTURE_TO_SCHEMA = {
    "admin-faq-draft-request.json": "admin-faq-draft-request.schema.json",
    "admin-faq-draft-invalid.json": "admin-faq-draft-request.schema.json",
    "sales-conversations-response.json": "sales-conversations-response.schema.json",
    "customer-message-request.json": "customer-message-request.schema.json",
    "customer-message-invalid.json": "customer-message-request.schema.json",
    "customer-session-response.json": "customer-session-response.schema.json",
    "webhook-event.json": "webhook-event.schema.json",
    "webhook-event-bm-emoji.json": "webhook-event.schema.json",
    "webhook-missing-event-id.json": "webhook-event.schema.json",
    "webhook-bad-schema-version.json": "webhook-event.schema.json",
    "webhook-text-too-long.json": "webhook-event.schema.json",
    "webhook-bad-fields.json": "webhook-event.schema.json",
    "internal-context-response.json": "internal-context-response.schema.json",
    "faq-search-request.json": "faq-search-request.schema.json",
    "faq-search-bad-params.json": "faq-search-request.schema.json",
    "faq-search-missing-event-id.json": "faq-search-request.schema.json",
    "faq-search-response.json": "faq-search-response.schema.json",
    "action-commit-faq-reply.json": "action-commit-request.schema.json",
    "action-commit-handoff.json": "action-commit-request.schema.json",
    "action-commit-unknown-action.json": "action-commit-request.schema.json",
    "action-commit-handoff-missing-reason.json": "action-commit-request.schema.json",
    "action-commit-faq-missing-id.json": "action-commit-request.schema.json",
    "action-commit-response.json": "action-commit-response.schema.json",
    "decision.json": "decision.schema.json",
    "decision-bad-enum-and-types.json": "decision.schema.json",
}


def load(path: Path):
    with path.open(encoding="utf-8") as fh:
        return json.load(fh)


def main() -> int:
    failures: list[str] = []

    for group, expect_valid in (("valid", True), ("invalid", False)):
        for fixture in sorted((ROOT / "fixtures" / group).glob("*.json")):
            schema_name = FIXTURE_TO_SCHEMA.get(fixture.name)
            if schema_name is None:
                failures.append(f"{fixture.name}: no schema mapping registered")
                continue
            schema = load(ROOT / schema_name)
            validator = Draft202012Validator(schema, format_checker=FormatChecker())
            errors: list[ValidationError] = list(validator.iter_errors(load(fixture)))
            if expect_valid and errors:
                details = "; ".join(e.message for e in errors[:3])
                failures.append(f"{group}/{fixture.name}: expected valid, got: {details}")
            elif not expect_valid and not errors:
                failures.append(f"{group}/{fixture.name}: expected invalid, but it validated")

    if failures:
        for failure in failures:
            print(f"FAIL {failure}")
        print(f"\n{len(failures)} contract fixture(s) failed")
        return 1

    print("All contract fixtures validated as expected")
    return 0


if __name__ == "__main__":
    sys.exit(main())
