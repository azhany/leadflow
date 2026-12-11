---
id: STORY-019
epic: EPIC-04
sprint: SPRINT-03
status: DONE
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-019 — Add AI provider resilience and safe degradation

**Epic:** [EPIC-04](../epics/EPIC-04.md)  
**Sprint:** [SPRINT-03](../sprints/SPRINT-03.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As an operator, I want provider timeouts, throttling and outages to degrade safely so that leads are not lost and the system does not retry forever.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Database unavailability is not an AI fallback: do not ACK queue work until the authoritative handoff/action can be committed.

## Dependencies

- [ ] STORY-016
- [ ] STORY-017
- [ ] STORY-018

## Acceptance criteria

### AC-01

- [x] Given decision inference times out or returns 5xx, when the workflow cannot obtain a valid decision within its deadline, then it creates an `AI_PROVIDER_FAILURE` handoff.

### AC-02

- [x] Given provider responds with 401/403, when the request fails, then the system raises a configuration alert and does not retry indefinitely.

### AC-03

- [x] Given provider returns 429, when bounded retry budget is exhausted, then the system hands off rather than silently dropping the lead.

### AC-04

- [x] Given the summary provider fails after a valid handoff decision, when the handoff is committed, then deterministic summary fallback is used.

### AC-05

- [x] Given circuit breaker is open, when new work arrives, then policy routes safely without calling the unhealthy provider.

## Implementation tasks

- [x] Classify provider failures and retryability.
- [x] Add per-provider deadlines, bounded retries and circuit breaker.
- [x] Add fake-provider fault injection.
- [x] Ensure fallback handoff can commit independently of AI provider availability.

## Test traceability

- `DEC-011 through DEC-015, GEN-005, PERF-004, E2E-006, E2E-007.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

- Failure classification already existed (`Failure{Kind}`): unauthorized (no retry, ERROR-level config alert via `decision_failure_kind` meta + Error log), rate_limited (429), provider_error (5xx), timeout (context **and** http.Client timer, both detected), transport, malformed, refusal (never retried), unknown_intent, circuit_open (new).
- `Decide` now wraps the call in bounded retry (default `AI_MAX_RETRIES=2`) with exponential backoff + jitter (~100ms×2.5^n capped 2s) for retryable kinds only; 4xx-other-than-429 and validation failures never retry.
- In-memory circuit breaker: opens after `AI_CIRCUIT_BREAKER_THRESHOLD=5` consecutive failures, stays open for `AI_CIRCUIT_BREAKER_COOLDOWN_SECONDS=30`, then allows a probe (counter resets on success). Open circuit short-circuits without calling the provider (AC-05).
- Provider failure → `AI_PROVIDER_FAILURE` handoff commits independently of provider availability (AC-01, AC-03); circuit-open behaves identically (fail closed).
- Config alert on 401/403: ERROR log + `decision_failure_kind` recorded in `agent_decisions.answers` for audit.
- Refusal/malformed output → `AI_PROVIDER_FAILURE` handoff; fallback summary always available.
- Fault injection via httptest servers: 429→recovery, 401→no retry, 5xx exhaustion, breaker open/close/recover, refusal→no retry (DEC-011..015, GEN-005).

## Completion evidence

- Pull request / commit: working tree (awaiting review).
- Test commands and results: `go test -race ./...` — PASS (recovery, classification, breaker open/block/recover, exhaustion, no-retry-on-refusal tests; orchestrator model-path AI_PROVIDER_FAILURE test). `gofmt`/`go vet` clean.
- Demo / screenshot / trace / evaluation evidence: n/a (no live key).
- Reviewer: pending.
- Completed on: 2026-12-11.
