---
name: testing-observability
description: Add unit, integration, contract and end-to-end tests plus structured logs, traces, metrics and operational dashboards for the lead workflow. Use for quality, failure simulation and observability tasks. Not for model prompt/schema design alone or deployment pipeline authoring alone.
---

# Testing and Observability Skill

## Test pyramid

- Unit: policies, state transitions, typed response parsing, idempotency-key derivation, summary fallback.
- Contract: Laravel-Go internal DTOs, OpenRouter decision/chat/embedding response adapters.
- Integration: PostgreSQL constraints/transactions, RabbitMQ outbox and consumer ack behavior.
- End-to-end: simulated routine FAQ, booking follow-up, unsupported query, duplicate replay and provider failure.
- Evaluation: live provider comparisons with synthetic data, outside normal PR workflow.

## Minimum test cases

1. FAQ query returns exact approved answer.
2. Booking request hands off with earlier messages.
3. Custom quote/human request hands off.
4. Unsupported query hands off.
5. Duplicate webhook and queue delivery do not duplicate effects.
6. Bot is paused after sales owns conversation.
7. Invalid/missing/refused decision fails closed.
8. Decision provider failure triggers handoff.
9. Generation provider failure uses deterministic summary.
10. Embedding outage falls back to full text then handoff if unsupported.
11. Stale conversation version rejects the action.
12. Outbox publisher/worker crash paths are replay-safe.
13. Deployment smoke test verifies actual deployed version.

## Observability fields

Carry `trace_id`, `event_id`, `conversation_id`, `message_id`, `worker_attempt`, `decision_model`, `returned_model`, `provider`, `schema_version`, `prompt_version`, `embedding_model`, latency, token counts, provider cost and outcome. Avoid logging whole customer messages by default; use redacted snippets only where essential and synthetic data during the assessment.

## Metrics

- webhook accepted/rejected/duplicate count;
- queue depth, oldest age, redeliveries, retries and DLQ depth;
- decision latency P50/P95, error/refusal/invalid response rate;
- false auto-reply and handoff precision/recall from offline evaluation;
- FAQ retrieval Recall@K/MRR;
- model calls, tokens and cost per conversation;
- handoff count/reason and time to sales ownership;
- outgoing simulated-message count and duplicate prevention count.

## Tracing

Use spans for webhook persistence, outbox publish, queue wait, context load, decision call, FAQ retrieval, generation, action commit and simulated send. Propagate correlation IDs across Laravel, RabbitMQ and Go. Ensure span attributes never include credentials or unnecessary PII.

## Failure injection

Use a fake provider that can return timeout, rate limit, 5xx, malformed JSON, refusal and slow response. Use broker test hooks to simulate redelivery and crash timing. Avoid depending on unpredictable free model outages to prove failure handling.
