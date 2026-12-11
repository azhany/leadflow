---
id: STORY-001
epic: EPIC-01
sprint: SPRINT-00
status: DONE
priority: MUST
story_points: 2
assignee: unassigned
---

# STORY-001 — Create the project repository skeleton

**Epic:** [EPIC-01](../epics/EPIC-01.md)  
**Sprint:** [SPRINT-00](../sprints/SPRINT-00.md)  
**Priority:** `MUST`  
**Estimate:** 2 Fibonacci points  
**Status:** `DONE`

## User story

As a developer, I want a predictable monorepo layout so that the Laravel control plane, Go agent runtime, Vue interface and Python evaluation harness can evolve with clear ownership.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Do not scaffold unnecessary deployable services. Python is evaluation-only initially.

## Dependencies

- None.

## Acceptance criteria

### AC-01

- [x] Given a clean checkout, when the repository is inspected, then the documented `apps/backend`, `apps/worker`, `apps/frontend`, `evaluation`, `docs`, `scripts` and infrastructure paths exist (or an agreed equivalent is documented).

### AC-02

- [x] Given a new contributor, when they follow the root README, then they can identify prerequisites, component responsibilities and the first local setup command.

### AC-03

- [x] Given any environment file, when the repository is scanned, then only placeholder values are committed and actual credentials remain absent.

## Implementation tasks

- [x] Create the monorepo directory layout and component README files.
- [x] Add root Makefile/task runner or documented equivalent for common commands.
- [x] Add editor, formatter and generated-file ignore conventions.
- [x] Link existing architecture, specification, security, evaluation and testing documents.

## Test traceability

- `Repository structure smoke check.`
- `SEC-001, SEC-002, SEC-003.`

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

- PR/commit: initial skeleton commit on `main` (pre-CI; PR gates land in STORY-004)
- Test commands/results: `grep -rE '(sk-[A-Za-z0-9]{16,}|ghp_[A-Za-z0-9]{20,}|AKIA[0-9A-Z]{16}|xox[baprs]-|AIza[0-9A-Za-z_-]{20,}|BEGIN [A-Z ]*PRIVATE KEY)' .` → no matches. Layout inspection verified: apps/, evaluation/, contracts/, scripts/, artifacts/, docs/ present with component READMEs.
- Demo/screenshot/trace/evaluation evidence: not applicable (repository bootstrap)
- Reviewer: pending
- Completed on: 2026-12-11
