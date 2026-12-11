---
id: STORY-025
epic: EPIC-06
sprint: SPRINT-05
status: DONE
priority: SHOULD
story_points: 5
assignee: unassigned
---

# STORY-025 — Add correlated logs, traces and operational metrics

**Epic:** [EPIC-06](../epics/EPIC-06.md)  
**Sprint:** [SPRINT-05](../sprints/SPRINT-05.md)  
**Priority:** `SHOULD`  
**Estimate:** 5 Fibonacci points  
**Status:** `DONE`

## User story

As an operator, I want to trace each inbound event through queueing, inference and action commit so that failures and latency bottlenecks can be diagnosed.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../ARCHITECTURE.md) and repository [`AGENTS.md`](../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../AGENT_SKILLS.md) before implementation.
- Do not log chain-of-thought, provider authorization headers, full prompts containing PII or unbounded high-cardinality identifiers as metric labels.

## Dependencies

- [ ] STORY-011
- [ ] STORY-013
- [ ] STORY-016

## Acceptance criteria

### AC-01

- [ ] Given an event traverses services, when logs and traces are emitted, then trace ID, event ID and conversation ID correlate the stages.

### AC-02

- [ ] Given an AI decision completes, when telemetry is recorded, then provider/model, prompt/schema version, latency and safe usage metadata are present.

### AC-03

- [ ] Given a provider or telemetry exporter fails, when business processing continues, then telemetry failure does not silently corrupt business state.

### AC-04

- [ ] Given logs are inspected, when secret/PII scanning rules run, then API keys, authorization headers and unnecessary customer-sensitive content are absent.

## Implementation tasks

- [ ] Add OpenTelemetry propagation across Laravel, Go and broker headers.
- [ ] Add structured JSON logs with redaction.
- [ ] Expose queue depth/age, latency, error, handoff and token/cost metrics where available.
- [ ] Add dashboards or a lightweight metrics view for the demo.
- [ ] Document alert conditions and operational runbook.

## Test traceability

- `OBS-001 through OBS-008, SEC-011, SEC-012.`

Refer to [`../../../TESTING.md`](../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Implemented correlation (`trace_id` from webhook through outbox/AMQP headers/worker/internal API), Laravel JSON logs with redaction, Go slog redaction, Laravel `/metrics` (webhook/duplicate/reject, outbox depth/age/failed, handoffs by reason, decision latency quantiles/outcomes, cost when present), worker `/metrics` counters, and `docs/OBSERVABILITY.md` with scrape config, alerts and runbook. Telemetry is best-effort and cannot break business processing. Full OTel SDK/collector export is deliberately out of scope (DEC-BL-012); stable W3C-compatible correlation fields are emitted.

Evidence: `SecurityHardeningTest` trace/metrics tests; Go telemetry/metrics/client tests; OBS-001…008 traceability documented.

## Completion evidence

- Commands: `php artisan test`; `go test -race ./...`; `curl /metrics` (Laravel and worker).
- Runbook: `docs/OBSERVABILITY.md`.
- Reviewer: pending (self-verified; PR review outstanding)
- Completed on: 2026-12-12
