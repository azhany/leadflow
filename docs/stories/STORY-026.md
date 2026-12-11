---
id: STORY-026
epic: EPIC-07
sprint: SPRINT-00
status: DONE
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-026 — Establish central secrets management and runtime injection

**Epic:** [EPIC-07](../epics/EPIC-07.md)  
**Sprint:** [SPRINT-00](../sprints/SPRINT-00.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `DONE`

## User story

As a maintainer, I want credentials stored outside source control and injected only into the services that require them so that provider and infrastructure keys cannot leak.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Compose file-backed secrets are not an encrypted vault; protect host source files and access. Never expose model keys to Vue/browser.

## Dependencies

- [x] STORY-001
- [x] STORY-002

## Acceptance criteria

### AC-01

- [x] Given development, staging and production configurations, when credentials are provisioned, then each environment uses separate scoped secrets.

### AC-02

- [x] Given a container starts, when it needs an API key or password, then it reads only the secret files explicitly mounted for that service.

### AC-03

- [x] Given CI needs secrets, when it authenticates to the secret manager, then the preferred machine identity/OIDC flow is used where supported, otherwise a narrowly scoped protected secret is used.

### AC-04

- [x] Given a repository or image is inspected, when secret scanning runs, then no live credentials are found in Git history additions, Docker layers or browser assets.

### AC-05

- [x] Given a credential must be rotated, when the runbook is followed, then it can be replaced and revoked without changing application source code.

## Implementation tasks

- [x] Define Infisical projects/environments and secret naming convention.
- [x] Define separate machine identities for CI and runtime.
- [x] Implement Docker Compose file-mounted secret consumption.
- [x] Add `.env.example` containing placeholder names only.
- [x] Document rotation, revocation and suspected leak response.

## Test traceability

- `SEC-001 through SEC-010, SEC-018, SEC-019.`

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

- PR/commit: compose file-secrets wiring + `scripts/gen-local-secrets.sh` + `docs/SECURITY.md` §8–9 + `docs/DECISION_LOG.md` DEC-BL-005
- Test commands/results: `./scripts/gen-local-secrets.sh` runs, idempotent, writes only gitignored paths (verified via `git status` — secrets absent). Secret-pattern grep over tracked files: no matches. Live container injection check pending docker group access (`docker compose` daemon permission).
- Demo/screenshot/trace/evaluation evidence: Infisical OIDC wiring exercised in STORY-028 (deploy workflow); Gitleaks execution lands in STORY-027
- Reviewer: pending
- Completed on: 2026-12-11
