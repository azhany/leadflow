# Queue topology and recovery — leadflow

**Broker:** RabbitMQ 3.13 (Compose service `rabbitmq`).
**Declared by:** `php artisan rabbitmq:topology` (idempotent) and automatically by the outbox publisher before each publish batch. The Go worker also declares-or-asserts on connect; argument mismatch is a hard error by design.

## Entities

| Entity | Kind | Arguments / bindings |
|---|---|---|
| `leadflow.events` | topic exchange (durable) | binds `lead.inbound` with key `lead.inbound` |
| `leadflow.dlx` | topic exchange (durable) | dead-letter exchange for main + retry queues |
| `lead.inbound` | durable queue | `x-dead-letter-exchange=leadflow.dlx`, `x-dead-letter-routing-key=lead.dead` |
| `lead.retry.30s` | durable queue | `x-message-ttl=30000`, DLX `leadflow.dlx` → `lead.inbound` |
| `lead.retry.2m` | durable queue | `x-message-ttl=120000`, DLX `leadflow.dlx` → `lead.inbound` |
| `lead.dead` | durable queue | bound to `leadflow.dlx` key `lead.dead` |

## Retry ladder (worker-driven)

The Go worker republishes on transient failure and ACKs the original delivery. Attempt counting lives in an explicit message header `x-leadflow-attempts` (0 = fresh delivery), not in `x-death`:

1. Delivery from `lead.inbound` fails and `x-leadflow-attempts = 0` → publish a copy to `leadflow.dlx` with routing key `retry.30s` (→ `lead.retry.30s`) with `x-leadflow-attempts = 1` → ACK.
2. After 30s TTL the message dead-letters back to `lead.inbound`.
3. Fails again with `x-leadflow-attempts = 1` → publish to `leadflow.dlx` key `retry.2m` (→ `lead.retry.2m`) with `x-leadflow-attempts = 2` → ACK.
4. After 120s → back to `lead.inbound`.
5. Fails a third time (`x-leadflow-attempts >= 2`) → worker NACKs with `requeue=false` → `leadflow.dlx` → `lead.dead`.

Permanent/invalid events (schema, poison payload) skip the ladder entirely: worker NACKs with `requeue=false` → `leadflow.dlx` → `lead.dead`. Provider 5xx/timeouts are retried **in-process** with bounded backoff+jitter and never reach the broker ladder; after the retry budget the worker commits a fail-closed handoff (`AI_PROVIDER_FAILURE`) and ACKs. If the republish itself fails, the original delivery is left unacknowledged so the broker redelivers.

## Inspecting the dead-letter queue

```bash
docker compose exec rabbitmq rabbitmqadmin list_queue_names | grep lead
docker compose exec rabbitmq rabbitmqadmin get queue=lead.dead count=5 ackmode=nack_requeue_true
```

Or the management UI on `http://127.0.0.1:15672` (local dev only, loopback-published).

## Replay / recovery

1. Inspect `lead.dead`; confirm the payload's `provider_event_id`.
2. Fix the underlying defect (schema, config, dependency).
3. Re-drive: `php artisan outbox:publish` republishes *unpublished* outbox rows — but for a DLQ'd message, re-publish to `leadflow.events` key `lead.inbound` with the **original** `provider_event_id` (webhook replay returns the original event id; consumer idempotency via `provider_event_id` uniqueness + completion checks makes this safe).
4. Never delete messages from `lead.dead` without recording why; poison-message evidence is part of the incident review.

## Alerting

Page on: `lead.dead` depth > 0 sustained 5m; `lead.inbound` depth > 100 or oldest message age > 5m; `lead.retry.*` depth growing cycle-over-cycle (retry storm).

## Failure semantics

- Worker crash before action commit → broker redelivers; consumer idempotency (provider_event_id + version checks) keeps it safe.
- Worker crash after commit, before ACK → redelivery returns `already_completed`; no duplicate reply/handoff.
- Laravel/database unavailable → worker does not ACK; broker ladder applies; outbox stays `pending` until the publisher succeeds (never lost).
