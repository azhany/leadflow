---
id: STORY-004
epic: EPIC-01
sprint: SPRINT-00
status: BACKLOG
priority: MUST
story_points: 2
assignee: unassigned
---

# STORY-004 — Establish continuous integration quality gates

**Epic:** [EPIC-01](../epics/EPIC-01.md)  
**Sprint:** [SPRINT-00](../sprints/SPRINT-00.md)  
**Priority:** `MUST`  
**Estimate:** 2 Fibonacci points  
**Status:** `BACKLOG`

## User story

As a maintainer, I want pull requests to run the relevant quality checks so that broken or unsafe changes are caught before merge.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Secret scanning is introduced as a hardening story; do not claim CI is secure until it is enabled.

## Dependencies

- [ ] STORY-001

## Acceptance criteria

### AC-01

- [ ] Given a pull request, when CI runs, then it executes the available Laravel, Go and Python fixture/schema checks.

### AC-02

- [ ] Given linting, formatting or tests fail, when the workflow completes, then the check fails and merge protection can block it.

### AC-03

- [ ] Given a pull request, when the workflow runs, then it does not deploy or expose production secrets.

### AC-04

- [ ] Given a check has not yet been implemented, when CI runs, then the gap is explicit rather than silently reported as passed.

## Implementation tasks

- [ ] Create GitHub Actions PR workflow.
- [ ] Add PHP formatting/static checks and PHPUnit invocation.
- [ ] Add Go formatting, vet/lint and unit-test invocation.
- [ ] Add Python formatting/lint and JSONL/schema validation invocation.
- [ ] Add workflow permissions with least privilege and dependency caching.

## Test traceability

- `CICD-001, CICD-002.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Record important discoveries, deviations or unresolved questions here. Do not silently change an architecture boundary; use the decision log.

## Completion evidence

- Pull request / commit:
- Test commands and results:
- Demo / screenshot / trace / evaluation evidence:
- Reviewer:
- Completed on:
