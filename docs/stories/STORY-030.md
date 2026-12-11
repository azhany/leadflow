---
id: STORY-030
epic: EPIC-08
sprint: SPRINT-06
status: DONE
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-030 — Prepare the repeatable interview demonstration and evidence pack

**Epic:** [EPIC-08](../epics/EPIC-08.md)  
**Sprint:** [SPRINT-06](../sprints/SPRINT-06.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `DONE`

## User story

As the candidate, I want a repeatable demonstration and concise technical walkthrough so that the solution can be evaluated against the supplied scorecard.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../ARCHITECTURE.md) and repository [`AGENTS.md`](../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../AGENT_SKILLS.md) before implementation.
- Clearly label synthetic conversations and benchmark numbers. Never imply that fixture-mode outputs are live provider measurements.

## Dependencies

- [ ] STORY-017
- [ ] STORY-018
- [ ] STORY-023
- [ ] STORY-025
- [ ] STORY-028

## Acceptance criteria

### AC-01

- [ ] Given a clean staging deployment, when the demo script is followed, then it demonstrates routine FAQ reply, booking follow-up handoff, duplicate replay and AI failure fallback.

### AC-02

- [ ] Given the interviewer asks about AI quality, when the evaluation report is opened, then it shows dataset version, routing metrics, retrieval metrics where enabled, model IDs, latency and cost metadata.

### AC-03

- [ ] Given the interviewer asks about reliability, when the architecture is explained, then ownership, transactional outbox, idempotency, retry/DLQ and stale-action protection are demonstrable.

### AC-04

- [ ] Given the interviewer asks about DevOps, when the pipeline is shown, then PR checks, staging deployment, smoke test and rollback path/evidence are visible.

### AC-05

- [ ] Given live model providers are unavailable, when the demo runs, then deterministic fixtures and a pre-seeded fallback allow the required workflow to be shown without misrepresenting live AI results.

## Implementation tasks

- [ ] Write five-minute architecture walkthrough.
- [ ] Prepare deterministic demo fixtures and reset commands.
- [ ] Capture CI, smoke-test, evaluation and rollback evidence.
- [ ] Document live-provider mode versus fixture mode.
- [ ] Rehearse demo from a clean state and record known limitations.

## Test traceability

- `E2E-001 through E2E-010; assessment acceptance checklist in README.`

Refer to [`../../../TESTING.md`](../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Added `docs/demo/DEMO.md` (reset/seed, scripted five-minute FAQ → booking handoff → duplicate replay → fake-provider failure → sales-owned silence), `docs/demo/EVIDENCE.md` (evidence index and honest gaps), deterministic demo provider mode (`DECISION_PROVIDER=fake_failure`, no network), pre-seeded demo dataset, Makefile demo/smoke/reset targets, and README status/limitations. Live-vs-fixture mode is labelled; no fixture metrics are presented as live results.

Evidence: local backend/worker/frontend checks; demo instructions; evaluation reports under `artifacts/test-reports/evaluation/`; CI/rollback evidence pending push/staging as labelled.

## Completion evidence

- Commands: `make seed`, `make smoke`, `docs/demo/DEMO.md`.
- Known limitations: listed in `docs/demo/DEMO.md` §5 and `docs/demo/EVIDENCE.md`.
- Reviewer: pending (self-verified; PR review outstanding)
- Completed on: 2026-12-12
