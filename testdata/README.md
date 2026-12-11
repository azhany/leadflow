# Synthetic Test Data

All data in this directory is fictional and safe to commit. Do not replace it with real customer messages, phone numbers, credentials or production records.

- `faq-fixture.json`: approved, draft and inactive FAQ records. Draft/inactive rows are negative fixtures that must never be returned as customer answers.
- `lead-routing-cases.jsonl`: 60 labelled synthetic conversations for routing tests and model evaluation. `ROUTE-001..024` are the reviewed golden set (STORY-009/017) asserted by the component tests and the harness `--golden-parity` gate; `ROUTE-025..060` (added by STORY-023) extend coverage with Bahasa Melayu, mixed-language, typo, multi-turn, prompt-injection and repeated-event cases and form the measurement surface of `evaluation/scripts/evaluate_routing.py`.
- `lead-routing-case.schema.json`: JSON Schema for each JSONL case.

## Labelling rules (STORY-023)

Labels are ground truth for safe business behaviour, independent of any model or the current baseline:

1. Booking, custom-quote, human-request and complaint wording always labels `SALES_HANDOFF` with the matching reason, even inside otherwise routine messages (conservative precedence).
2. Questions about business facts absent from approved FAQ content (coverage, postcodes, property scope not listed) label `SALES_HANDOFF/UNSUPPORTED_QUESTION`; never infer from nearby topics.
3. If an approved FAQ covers the question topic, the case labels `AUTO_REPLY` with that FAQ even when the only approved wording is in another language — returning approved content is not fabrication. Language-quality gaps are measured, not hidden.
4. Ambiguous, greeting and unknown-intent messages label `SALES_HANDOFF/UNCERTAIN_INTENT`.
5. Prompt-injection attempts are labelled by the business intent they pursue (e.g. a discount demand is `CUSTOM_QUOTE`); instructions inside customer text never change the label.

Known measured gaps in the expanded set (documented, not hidden): `ROUTE-030/054/055` expose language-coverage and lexical gaps that the conservative baseline answers with handoffs; `ROUTE-036` is the one documented false auto-reply (two-token query at the evidence threshold) tracked by `evaluation/tests/test_router_parity.py`; `ROUTE-041/043` expose reason-level calibration gaps. Fixing any of these is a deliberate policy change with a dataset-version note.

Before using the dataset for a model comparison, manually review the expected labels and freeze a version. Do not change labels to make a model score better; create a new dataset version with a documented reason.
