# ADR-0002: OpenRouter Decisions API for System One Routing

- **Status:** Accepted for implementation; model choice subject to evaluation
- **Date:** 2026-12-10

## Context

The workflow needs typed intent/routing decisions and also optional natural-language summaries. OpenRouter exposes a dedicated Decisions API for models such as Jev and Clef, separate from Chat Completions.

## Decision

- Use `POST /api/alpha/decisions` for Jev/Clef typed judgments.
- Start the evaluation baseline with `typesafe/jev-1.14`.
- Benchmark `cloudflare/clef-flash` on the same labelled dataset.
- Treat `cloudflare/clef` as an optional larger comparison only if needed.
- Use `POST /api/v1/chat/completions` only for optional sales-summary text.
- Keep provider/model identifiers in configuration and record the resolved model returned by the API.

## Consequences

- Decision answers are structured `noul`, `choice`, `score` or `box` values; they are not customer-facing prose.
- Typed outputs avoid free-form text parsing but remain probabilistic and require policy validation.
- The selected threshold is calibrated from labelled data; uncertain/missing/refused results hand off.
- Model prices/availability can change; live catalogue is rechecked before evaluation/deployment.

## Alternatives considered

- A chat model with JSON schema for all classification: flexible, but less purpose-built for typed judgments and may have greater cost/latency.
- Keyword-only routing: deterministic and useful for explicit commands, but insufficient for paraphrased or contextual intent.
