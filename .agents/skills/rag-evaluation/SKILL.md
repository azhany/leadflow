---
name: rag-evaluation
description: Implement approved-FAQ retrieval, OpenRouter embeddings, PostgreSQL full-text search, pgvector hybrid retrieval, evidence gating and retrieval/model evaluation. Use for RAG, embeddings or retrieval benchmarking. Not for general chat generation or conversation ownership transitions.
---

# RAG and Evaluation Skill

## Retrieval principle

The business FAQ is a controlled knowledge source. The objective is to find the correct approved FAQ record, not to generate a plausible answer. If there is insufficient evidence, route to sales.

## Start with lexical retrieval

Implement exact lookup and PostgreSQL full-text search first. This gives the project a functioning answer path when embeddings are disabled or unavailable. For a tiny FAQ set, vector search may not improve outcomes enough to justify its complexity.

## Embedding path

OpenRouter embeddings endpoint:

`POST https://openrouter.ai/api/v1/embeddings`

Project candidate: `baai/bge-m3` (listed as multilingual and 1024-dimensional; verify live catalogue/pricing before use). Configure a vector column dimension to match the selected model. Store:

- embedding model ID and resolved version where available;
- vector dimension;
- FAQ ID and content version;
- embedded timestamp.

Never combine vectors from different models/dimensions in the same index as if they were comparable. Re-embed when model or FAQ content version changes.

## Hybrid retrieval

1. Filter active/approved FAQs by business and language.
2. Run full-text retrieval.
3. Run vector similarity if enabled.
4. Merge candidates using a documented method (e.g. reciprocal-rank fusion).
5. De-duplicate FAQ IDs.
6. Apply relevance/evidence threshold calibrated from the dataset.
7. Optionally ask a decision model whether the supplied evidence directly supports the customer's question.
8. If unsupported, ambiguous or below threshold, hand off.
9. If supported, return the exact approved answer text.

A decision-model support judgment cannot override FAQ approval status, tenant/business filters or deterministic policies.

## Evaluation

Maintain labelled query-to-FAQ pairs and unsupported queries. Compare lexical, vector and hybrid modes with Recall@1/3/5, MRR, latency and unsupported-question rejection rate. Use both English and Bahasa Melayu/mixed-language examples. Keep dataset and report versions.

## Tests

- Correct paraphrase retrieves expected FAQ.
- BM/English paraphrases retrieve expected FAQ.
- Inactive FAQ is never returned.
- Wrong business/tenant FAQ is never returned.
- Unsupported query is escalated.
- Embedding provider outage falls back to lexical search.
- Embedding model change forces re-indexing rather than mixing incompatible vectors.
