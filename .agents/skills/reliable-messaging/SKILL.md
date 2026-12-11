---
name: reliable-messaging
description: Implement RabbitMQ topology, transactional outbox publishing, at-least-once consumers, retries, dead-letter queues, acknowledgements and idempotent event/action processing. Use for message delivery and replay reliability. Not for AI prompt/model design or Laravel domain policy details beyond the transactional integration.
---

# Reliable Messaging Skill

## Delivery model

Assume at-least-once delivery. RabbitMQ can redeliver after a worker crash or lost acknowledgement. Exactly-once transport is not the design target; effective-once business effects are achieved with unique database keys and transactional state validation.

## Topology

Suggested logical queues:

- `lead.inbound` — normal processing.
- `lead.retry.30s`, `lead.retry.2m` — bounded delayed retries (use TTL/dead-letter or a supported delayed exchange pattern).
- `lead.dead` — exhausted/permanent processing failures requiring inspection.

Use durable exchanges/queues, persistent messages, publisher confirms, manual acknowledgements, dead-letter routing and bounded prefetch. The exact topology depends on the RabbitMQ version and deployment configuration; verify current official documentation.

## Transactional outbox

Laravel transaction inserts both the inbound event/message and outbox row. A publisher process reads unpublished outbox rows with safe claiming/locking, publishes persistent event messages and waits for broker confirmation before marking them published. A crash between publish and marking can cause a duplicate publication; the consumer must be idempotent.

## Consumer flow

1. Decode and validate event envelope/schema version.
2. Fetch authoritative context from Laravel.
3. Process and submit action to Laravel.
4. Wait for durable application response.
5. ACK only after the action is committed or already completed/ignored.

On transient failures, retry with bounded exponential backoff and jitter. On permanent invalid input, do not retry forever. When retries are exhausted, route to a durable handoff or dead-letter with an operator-visible reason.

## Idempotency keys

- Inbound: unique provider event ID.
- Outbound reply: stable key derived from source event ID and action type.
- Handoff: unique triggering event ID (or a unique action generation if multiple distinct handoffs per conversation are explicitly allowed).

Database uniqueness constraints are mandatory. Do not use an in-memory map as the sole deduplication mechanism.

## Concurrency

Use conversation version/ownership revalidation in Laravel. Queue partitioning by conversation can reduce contention but does not replace final transactional validation. Configure worker concurrency, RabbitMQ prefetch and model-provider rate limits together.

## Failure tests

- Publisher crash before publish.
- Publisher crash after publish before marking outbox row.
- Worker crash before action commit.
- Worker crash after action commit before ACK.
- Duplicate webhook and duplicate broker delivery.
- Broker restart and retry queue behavior.
- Poison message to dead-letter queue.

## Operational controls

Track queue depth, oldest message age, redelivery count, retry count, dead-letter depth and consumer utilisation. Alert on growing queue age and sustained dead-letter activity. Provide an operator-safe replay process that preserves the original event ID/idempotency behavior.
