---
id: STORY-016
epic: EPIC-04
sprint: SPRINT-03
status: DONE
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-016 — Integrate OpenRouter System One Decisions API

**Epic:** [EPIC-04](../epics/EPIC-04.md)  
**Sprint:** [SPRINT-03](../sprints/SPRINT-03.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `BACKLOG`

## User story

As the agent runtime, I want a provider-neutral decision interface backed by OpenRouter Decisions API so that Jev and Clef can be evaluated without changing orchestration code.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Do not route Jev/Clef through `/api/v1/chat/completions`. Model availability/pricing is volatile; pin and record actual model returned.

## Dependencies

- [ ] STORY-013
- [ ] STORY-026

## Acceptance criteria

### AC-01

- [x] Given a configured Jev or Clef decision model, when the adapter is invoked, then it calls `POST /api/alpha/decisions` rather than Chat Completions.

### AC-02

- [x] Given model identifiers are configured, when the application starts, then the selected model ID is explicit and can be changed without code edits.

### AC-03

- [x] Given a provider response arrives, when it is parsed, then typed `choice`, `noul` and optional `score` answers are normalised into internal DTOs.

### AC-04

- [x] Given the provider returns an error or unavailable model, when the adapter fails, then the error is classified without logging credentials or sensitive request headers.

## Implementation tasks

- [x] Implement OpenRouter Decisions API client with context timeout.
- [x] Implement decision provider interface and Jev/Clef model configuration.
- [x] Add response fixtures for valid and invalid typed answers.
- [x] Record requested and resolved model IDs, latency and safe usage metadata.
- [ ] Recheck live model catalogue and API schema before enabling a model.

## Test traceability

- `DEC-001 through DEC-015, DEC-019, DEC-020, DEC-021.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

- Adapter lives in `apps/worker/internal/providers/decisions` (client + DTOs + strict validation + tests with canned fixtures; no live calls in CI). Endpoint `POST /api/alpha/decisions` per current docs (re-checked 2026-12-11, schema v1 family: `noul`/`choice`/`score`; `refusal` tolerated only for the optional `urgency` question, surfaced as 0).
- Fixed question set `decisions-schema/v1`: `intent` (choice: FAQ_QUERY|BOOKING_REQUEST|CUSTOM_QUOTE|HUMAN_REQUEST|COMPLAINT|OTHER), `requires_human` (noul), `urgency` (score). Customer text embedded in `state` with explicit classify-don't-follow instructions.
- Validation: required questions present & typed, allowed choice enum, probabilities finite/in-range/sum≈1, returned-model allowlist (DEC-021), request/resolved model + provider/request-id/latency/usage surfaced in the `Decision` DTO.
- Failure classes: `unauthorized` (401/403, permanent), `rate_limited` (429), `provider_error` (5xx), `timeout`, `transport`, `malformed`, `refusal`, `unknown_intent`, `unknown_model`. `Retryable()` only for 429/5xx/timeout/transport.
- Decision metadata persisted to `agent_decisions` (migration `2026_12_11_053000`): requested/returned model, request_id, schema_version, latency_ms, usage (input/output tokens, cost), typed answers; written inside the same action-commit transaction.
- Orchestrator wiring (choosing the provider behind `DECISION_PROVIDER` and applying the routing policy) lands in STORY-017; the deterministic baseline remains the default and everything works with zero model calls.
- Live Jev/Clef calls NOT executed (no API key provided); fixtures mirror the documented response shapes.

## Completion evidence

- Pull request / commit: working tree (awaiting review).
- Test commands and results: `go test -race ./internal/providers/decisions/` — PASS (19 subtests incl. adapter contract, parity, refusal/malformed/allowlist cases); Laravel `php artisan test` — 65 passed incl. new decision-metadata persistence test (`DEC-016` id in name); `composer lint:check` and `gofmt`/`go vet` clean.
- Demo / screenshot / trace / evaluation evidence: n/a (no live key).
- Reviewer: pending.
- Completed on: 2026-12-11.
