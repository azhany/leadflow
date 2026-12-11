---
id: STORY-017
epic: EPIC-04
sprint: SPRINT-03
status: DONE
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-017 — Validate decision outputs and enforce routing policy

**Epic:** [EPIC-04](../epics/EPIC-04.md)  
**Sprint:** [SPRINT-03](../sprints/SPRINT-03.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `BACKLOG`

## User story

As the business, I want AI decisions to be treated as untrusted recommendations so that only valid, sufficiently supported outcomes can trigger an automated answer.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- A probability is not a guarantee of correctness or authorisation. Do not expose hidden chain-of-thought; store concise rationale/evidence only.

## Dependencies

- [ ] STORY-009
- [ ] STORY-016

## Acceptance criteria

### AC-01

- [x] Given a valid typed intent, when it is passed to policy evaluation, then the result is mapped to an allowed internal route.

### AC-02

- [x] Given unknown answer types/enums, missing questions, invalid probabilities, refusals or malformed output, when validation runs, then the result fails closed to handoff.

### AC-03

- [x] Given booking, custom quote, human request, complaint or `requires_human=true`, when routing runs, then sales handoff takes precedence over FAQ.

### AC-04

- [x] Given confidence is below the calibrated threshold, when routing runs, then the outcome is `UNCERTAIN_INTENT`; threshold comparator semantics are explicit and tested.

### AC-05

- [x] Given the provider is Jev or Clef and returns equivalent normalised decisions, when policy runs, then application-level outcomes are equivalent.

## Implementation tasks

- [x] Define versioned System One question schema and allowed enums.
- [x] Implement strict typed-output validation.
- [x] Implement deterministic precedence and threshold policy.
- [x] Keep thresholds in config with documented calibration source.
- [x] Persist decision evidence and policy version.

## Test traceability

- `DEC-004 through DEC-010, DEC-016 through DEC-020, ROUTE-010 through ROUTE-019.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

- `internal/policy/model.go` implements `DecideWithModel`: deterministic hard constraints first (human/complaint/booking/quote/secret/coverage markers — never overridden), then typed-output handling (adapter-validated in STORY-016), then intent mapping, then the FAQ evidence gate. Anything unusable fails closed to sales.
- Human-intent precedence beats model confidence, including mixed intent (FAQ_QUERY + requires_human ≥ threshold → `UNCERTAIN_INTENT`; OTHER + human signal → `HUMAN_REQUEST`).
- Comparator semantics: both thresholds are `>=`, pinned by test (`TestThresholdComparatorInclusive`). Defaults are **placeholder** 0.5 values to be calibrated from the golden dataset via the evaluation harness — not a safety guarantee.
- Threshold config: `AI_DECISION_CONFIDENCE_THRESHOLD`, `AI_HUMAN_CONFIDENCE_THRESHOLD` (env), documented in `.env.example`.
- Decision metadata (requested/returned model, provider, request id, schema version, latency, usage cost/tokens, typed answers incl. probabilities) flows through the action commit into `agent_decisions` for audit and later evaluation.
- `DECISION_PROVIDER=deterministic|openrouter` selects the path; deterministic is the default and runs with zero model calls.
- Failure mapping: provider failure → `AI_PROVIDER_FAILURE` handoff; model reasons map to the handoff enum (BOOKING_REQUEST/CUSTOM_QUOTE/HUMAN_REQUEST/COMPLAINT/UNSUPPORTED_QUESTION/UNCERTAIN_INTENT).
- Parity test: same logical decision via Jev and Clef Flash fixtures routes identically (DEC-019).
- Live Jev/Clef calls NOT executed; CI uses recorded fixtures only.

## Completion evidence

- Pull request / commit: working tree (awaiting review).
- Test commands and results: `go test -race ./...` — PASS (policy suite incl. 9 model-policy tests: precedence, comparator inclusivity, evidence gate, parity, fail-closed paths; orchestrator model-path tests assert CREATE_HANDOFF with AI_PROVIDER_FAILURE fallback and decision metadata in the proposal); `gofmt`/`go vet` clean; Laravel suite still 65 passed.
- Demo / screenshot / trace / evaluation evidence: n/a (no live key).
- Reviewer: pending.
- Completed on: 2026-12-11.
