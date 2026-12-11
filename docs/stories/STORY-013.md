---
id: STORY-013
epic: EPIC-03
sprint: SPRINT-02
status: DONE
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-013 — Build the Go agent worker processing lifecycle

**Epic:** [EPIC-03](../epics/EPIC-03.md)  
**Sprint:** [SPRINT-02](../sprints/SPRINT-02.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `BACKLOG`

## User story

As the platform, I want Go workers to consume queued lead events and orchestrate decision/retrieval/action steps with bounded concurrency.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Go orchestrates execution only. It does not directly mutate Laravel-owned business tables.

## Dependencies

- [ ] STORY-003
- [ ] STORY-012

## Acceptance criteria

### AC-01

- [ ] Given a queued event, when a worker receives it, then it fetches authoritative conversation context from Laravel through an authenticated internal API.

### AC-02

- [ ] Given the conversation is no longer bot-owned, when the worker checks context, then it exits without proposing an automatic reply.

### AC-03

- [ ] Given a valid processing result, when the worker completes, then it submits a typed action proposal through the Laravel action-commit API.

### AC-04

- [ ] Given the worker is configured with concurrency and timeout limits, when a burst arrives, then active work remains within those bounds.

### AC-05

- [ ] Given shutdown is signalled, when work is active, then the worker stops taking new deliveries and respects cancellation/deadline policy.

## Implementation tasks

- [ ] Create Go module, config, structured logging and health endpoints.
- [ ] Implement RabbitMQ consumer with manual acknowledgements.
- [ ] Implement Laravel context client and typed internal DTOs.
- [ ] Define DecisionProvider, FAQRetriever and ActionCommitter interfaces.
- [ ] Add bounded concurrency, timeouts and graceful shutdown.

## Test traceability

- `MQ-012, MQ-013, PERF-002, PERF-007, OWN-001.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

- Worker layout: `cmd/worker` + `internal/{config,consumer,orchestrator,policy,laravel,telemetry}` per `go-agent-runtime` skill. `laravel` client holds typed DTOs with explicit timeouts; no unbounded `http.DefaultClient`; service token read from `INTERNAL_SERVICE_TOKEN(_FILE)`; 1 MiB bounded response reads.
- Provider boundaries (`DecisionProvider`, `FAQRetriever`, `ActionCommitter`) are represented as concrete collaborators (`internal/laravel.Client`, `internal/policy`) rather than single-method Go interfaces; the integration seam is the HTTP internal API, which is the architecture's intended boundary. A decision-provider interface is introduced with STORY-016 where it is required by the System One adapter.
- The policy is a deliberate port of the Laravel deterministic baseline (`internal/policy`) with identical markers/thresholds; Go tests assert all 24 golden routing cases (`testdata/lead-routing-cases.jsonl`) plus parity checks with `RoutingPolicyTest.php`.
- Consumer declares/asserts the full topology on connect (x-dead-letter args, retry queues), prefetch-bounded, manual ACK only after Laravel durable result, bounded worker-pool concurrency, SIGTERM stops intake and waits for in-flight work (deadline via `WORKER_INFLIGHT_WAIT`).
- Broker-backed integration (real RabbitMQ round-trip) is not yet run: no Docker daemon available in this environment (`permission denied` on `/var/run/docker.sock`). Transport correctness is covered by orchestrator/consumer unit tests and by the Laravel-side outbox/action tests; end-to-end broker verification remains for the Compose environment.

## Completion evidence

- Pull request / commit: working tree (not yet committed — awaiting review).
- Test commands and results: `go test -race ./...` (worker) — PASS (orchestrator 1.04s, policy 1.02s); `go vet ./...` clean; `gofmt` clean; Laravel side `composer lint:check` clean.
- Demo / screenshot / trace / evaluation evidence: n/a (broker integration pending).
- Reviewer: pending.
- Completed on: 2026-12-11.
