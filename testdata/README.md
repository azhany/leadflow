# Synthetic Test Data

All data in this directory is fictional and safe to commit. Do not replace it with real customer messages, phone numbers, credentials or production records.

- `faq-fixture.json`: approved, draft and inactive FAQ records. Draft/inactive rows are negative fixtures that must never be returned as customer answers.
- `lead-routing-cases.jsonl`: 24 labelled synthetic conversations for routing tests and model evaluation.
- `lead-routing-case.schema.json`: JSON Schema for each JSONL case.

Before using the dataset for a model comparison, manually review the expected labels and freeze a version. Do not change labels to make a model score better; create a new dataset version with a documented reason.
