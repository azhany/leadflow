# Observability and Operations

**Owner:** Sprint 5 (STORY-025)  
**Scope:** correlation, structured logs, metrics, alert conditions and runbook. This is a deliberately lightweight implementation for the case study: it emits OpenTelemetry-compatible correlation fields and Prometheus text, without requiring an OTel collector to keep the workflow runnable.

## 1. Correlation model

| Field | Produced by | Propagated through |
|---|---|---|
| `trace_id` | Webhook receiver generates a 128-bit hex ID when the caller omits one (or accepts `X-Trace-Id` / `traceparent`) | `inbound_events.trace_id`, outbox payload, AMQP headers, worker context, internal API `X-Trace-Id` + `traceparent`, response header `X-Trace-Id` |
| `event_id` | Laravel inbound event UUID / provider event ID | outbox payload, AMQP headers, worker logs, action-commit request |
| `conversation_id` | Laravel conversation UUID | outbox payload, AMQP headers, worker logs, internal API path |
| `worker_attempt` / `x-leadflow-attempts` | Consumer retry ladder | AMQP headers and worker logs |

The Laravel `RequestContext` middleware accepts a W3C `traceparent`, stores the trace ID on the request and shares it with structured logs; every response carries `X-Trace-Id`. The Go worker extracts the trace from the envelope/AMQP headers, puts it on the context, and the typed Laravel client sends both `X-Trace-Id` and `traceparent`.

This is intentionally not a full OpenTelemetry SDK integration. It preserves the operational contract the case study needs (correlating webhook → outbox → broker → worker → commit) and can be replaced with an OTel exporter later without changing business code.

## 2. Structured logs and redaction

- Laravel: `LOG_CHANNEL=json` in containers writes JSON to stderr via `App\Logging\RedactingJsonFormatter`.
- Worker: `internal/telemetry` uses `log/slog` JSON to stdout through a redacting handler.
- Redaction removes credentials (`authorization`, `password`, `token`, `secret`, `api_key`, `cookie`), obvious customer PII keys (`customer_ref`, `phone`, `email`, `body`, `prompt`) and secret-shaped substrings (`Bearer …`, `sk-…`, `sha256=…`).
- Business code never logs message bodies, prompts, raw provider headers or chain-of-thought. Log opaque IDs and metadata only.
- Telemetry writes are best-effort: a logging/metric failure must not change a business transaction.

## 3. Metrics endpoints

| Endpoint | Served by | Notes |
|---|---|---|
| `GET http://127.0.0.1:8000/metrics` | Laravel | Database-derived business/outbox metrics; set `METRICS_TOKEN(_FILE)` to require bearer auth |
| `GET http://127.0.0.1:9100/metrics` | Go worker | In-process counters; private compose network/loopback only |
| `GET /health/live`, `GET /health/ready` | Laravel | Liveness and database readiness |
| `GET /healthz`, `GET /readyz` | Go worker | Liveness and consumer + Laravel readiness |

Prometheus scrape example:

```yaml
scrape_configs:
  - job_name: leadflow-backend
    static_configs:
      - targets: ["backend:8000"]
    authorization:
      type: Bearer
      credentials_file: /run/secrets/metrics_token   # omit when METRICS_TOKEN is unset
  - job_name: leadflow-worker
    static_configs:
      - targets: ["worker:9100"]
```

### Metric catalogue

Laravel:

- `leadflow_webhook_events_total{outcome="accepted|duplicate|rejected"}`
- `leadflow_duplicate_prevented_total`
- `leadflow_outbox_pending`, `leadflow_outbox_failed`, `leadflow_outbox_oldest_pending_age_seconds`
- `leadflow_handoffs_total{reason="…"}`, `leadflow_handoffs_open`, `leadflow_handoffs_closed`
- `leadflow_decision_latency_ms{quantile="0.5|0.95"}` (recent 500 decisions)
- `leadflow_decision_outcomes_total{outcome,reason}`
- `leadflow_ai_cost_usd_total` (recorded `usage.cost` when the provider returns it)

Worker:

- `leadflow_worker_events_total{result="ok|retryable|permanent|unclassified"}`
- `leadflow_worker_event_errors_total{class="retryable|permanent|unclassified"}`
- `leadflow_worker_event_duration_ms_total`
- `leadflow_worker_actions_total{result="committed|already_completed|ignored_sales_owned|stale_version|unexpected"}`
- `leadflow_worker_handoffs_total{reason="…"}`
- `leadflow_worker_provider_failures_total{kind="timeout|http_5xx|rate_limited|unauthorized|malformed|refusal|circuit_open|…"}`

## 4. Alert conditions

Thresholds are starting points; calibrate from observed traffic before production use.

| Alert | Condition | First action |
|---|---|---|
| Queue backlog | `leadflow_outbox_pending > 50` for 10m, or `leadflow_outbox_oldest_pending_age_seconds > 120` | Check RabbitMQ connectivity, publisher logs, consumer readiness |
| Publishing failures | `leadflow_outbox_failed > 0` | Inspect `outbox_events.last_error` (redacted), broker health; replay after fix |
| DLQ depth/age | `leadflow.dead` queue > 0 for 15m | Follow `docs/QUEUES.md` inspection/replay; do not discard silently |
| Duplicate spike | `rate(leadflow_duplicate_prevented_total[5m])` materially above normal | Check provider retries/replay; verify idempotency still holds |
| Provider failure | `rate(leadflow_worker_provider_failures_total[5m]) > 0.1` or any `kind="unauthorized"` | Provider/credential check; confirm handoffs still commit (fail closed) |
| Decision latency | P95 > configured `AI_DECISION_TIMEOUT` for 10m | Provider status, model routing, circuit breaker; inspect traces by `trace_id` |
| Handoff ratio | `handoffs / accepted` changes materially | Inspect by reason and language; compare with evaluation report |
| Cost anomaly | `leadflow_ai_cost_usd_total` rate > budget | Check prompt/context bounds and model pinning |
| Telemetry exporter down | Metrics/log scrape failing | Business processing should continue; fix telemetry separately |

## 5. Runbook

### Diagnose one event end-to-end

1. Obtain `trace_id` or `event_id` from the webhook response/audit log.
2. Search Laravel JSON logs for `trace_id`.
3. Check `inbound_events`/`outbox_events` rows for the event and their status timestamps.
4. Check worker JSON logs for the same `trace_id` (attempt, decision, commit result).
5. Check `agent_decisions` and `audit_events` for the durable outcome.
6. If the event is stuck: inspect `outbox_events.last_error` and RabbitMQ queue depth/DLQ; do not ack/delete blindly.

### Queue backlog or broker outage

- Keep the webhook ACK path healthy: inbound events stay durable and outbox rows remain `pending`.
- Verify `outbox:publish --work` is running (Laravel scheduler/worker process).
- Restore RabbitMQ; the publisher retries with backoff and the consumer redelivers unacked messages.
- Never drop `lead.dead` messages without recording the event ID, attempt count and sanitised failure class.

### Provider outage

- The worker classifies timeout/5xx/429/401-403/malformed/refusal failures.
- It fails closed to `AI_PROVIDER_FAILURE` handoff; the deterministic summary path still commits.
- A 401/403 is a configuration alert, not a retry loop; check `OPENROUTER_API_KEY` injection and rotation runbook.
- Confirm the handoff exists and auto-replies are paused before closing the incident.

### Telemetry failure

- Logs/metrics are non-critical. If the JSON formatter or metrics query fails, the request/worker continues.
- Alert only on telemetry health; do not block the lead workflow.

## 6. Test traceability

- `OBS-001`: trace propagation test (`SecurityHardeningTest`, Go client/telemetry tests).
- `OBS-002`: `agent_decisions` records provider/model/schema/latency/usage; no chain-of-thought.
- `OBS-003`: provider failure kind is logged/metric-tagged without secrets.
- `OBS-004`: outbox pending/age metrics and alert guidance above.
- `OBS-005`: duplicate counter increments with no second effect.
- `OBS-006`: handoff-by-reason metrics and ratio guidance.
- `OBS-007`: deterministic summary fallback is labelled in decision answers/audit.
- `OBS-008`: telemetry paths are best-effort and tested for non-fatal failure.
- `SEC-011/012`: rotation runbook in `docs/SECURITY.md`; image scan in CI.
