# ADR-0004: PostgreSQL Full-Text First; Optional pgvector Hybrid Retrieval

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

The case requires a short approved FAQ, not a large enterprise knowledge base. Embeddings are useful for multilingual paraphrase matching but add API calls, vector schema and re-indexing requirements.

## Decision

Implement exact lookup and PostgreSQL full-text search first. Add `pgvector` as an optional evaluation path using a fixed-dimension model such as `baai/bge-m3` (1024 dimensions), then compare lexical, semantic and hybrid retrieval.

## Consequences

- A small FAQ still works if the embedding provider is unavailable.
- Vector retrieval is demonstrable without introducing Qdrant.
- Embedding model ID and FAQ version must be stored; changing model requires re-embedding.
- Unsupported evidence routes to sales; nearest vector alone is not sufficient.

## Alternatives considered

- No embeddings: sufficient minimum implementation, but does not demonstrate embedding-based RAG.
- Separate Qdrant: useful at larger scale, but unnecessary for this assessment dataset.
