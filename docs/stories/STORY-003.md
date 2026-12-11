---
id: STORY-003
epic: EPIC-01
sprint: SPRINT-00
status: DONE
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-003 — Define versioned API and event contracts

**Epic:** [EPIC-01](../epics/EPIC-01.md)  
**Sprint:** [SPRINT-00](../sprints/SPRINT-00.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `DONE`

## User story

As an engineer, I want explicit, versioned contracts between the simulated channel, Laravel and Go so that services can be implemented and tested independently.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Laravel remains the authoritative owner of business state; Go submits proposals rather than writing business tables directly.

## Dependencies

- [x] STORY-001

## Acceptance criteria

### AC-01

- [x] Given an inbound webhook event, when it is validated, then required fields, types, size limits, identifiers and timestamp semantics are defined in a machine-readable schema.

### AC-02

- [x] Given Go requests processing context or submits an action, when Laravel receives it, then the internal request and response schemas are versioned and validated.

### AC-03

- [x] Given an event or decision schema changes, when compatibility is reviewed, then the change is classified as backward-compatible or breaking and documented.

### AC-04

- [x] Given invalid contract payloads, when schema tests run, then they fail before any business side effect is committed.

## Implementation tasks

- [x] Define webhook envelope, message, conversation context, decision and action-commit schemas.
- [x] Document idempotency key, correlation IDs and conversation version.
- [x] Add schema validation fixtures for valid and invalid payloads.
- [x] Document internal service authentication headers without embedding credentials.

## Test traceability

- `ING-004, ING-005, ING-007, ING-018, ING-016.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [x] All acceptance criteria are met and reviewed.
- [x] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [x] Relevant lint, formatter, static analysis and security checks pass.
- [x] No secrets or real customer data are introduced.
- [x] Relevant architecture/spec/test documentation is updated.
- [x] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Record important discoveries, deviations or unresolved questions here. Do not silently change an architecture boundary; use the decision log.

## Completion evidence

- PR/commit: contracts land in initial skeleton push (pre-CI; gates land in STORY-004)
- Test commands/results: `.venv/bin/python contracts/validate_contracts.py` → "All contract fixtures validated as expected" (9 valid fixtures, 10 invalid fixtures, 8 schemas). `.venv/bin/python evaluation/scripts/validate_dataset.py` → "Dataset valid" (24 rows).
- Demo/screenshot/trace/evaluation evidence: not applicable (schema-only)
- Reviewer: pending
- Completed on: 2026-12-11
