# ADR-0003: RabbitMQ + Transactional Outbox + Database Idempotency

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

Webhook handling should acknowledge quickly while AI calls run asynchronously. The case explicitly requires duplicate event replay to create neither duplicate replies nor duplicate handoffs.

## Decision

Use RabbitMQ for asynchronous work, a PostgreSQL transactional outbox for reliable publication, manual consumer acknowledgements, bounded retries and a dead-letter queue. Enforce idempotency through unique database keys and transactional state checks.

## Consequences

- Adds broker operation and topology setup.
- Supports retry, backpressure and worker scaling.
- Delivery is treated as at-least-once; correctness is enforced by database uniqueness and idempotent action commits.
- A message is acknowledged only after an authoritative outcome has been committed or recognised as already completed.

## Alternatives considered

- Synchronous webhook to LLM: simple, but ties webhook latency/availability to external provider latency.
- Laravel database queue only: valid lower-complexity option; RabbitMQ is selected to demonstrate explicit broker semantics and independent Go workers.
