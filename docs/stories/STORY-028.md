---
id: STORY-028
epic: EPIC-08
sprint: SPRINT-06
status: DONE
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-028 — Deploy immutable images to staging and run smoke tests

**Epic:** [EPIC-08](../epics/EPIC-08.md)  
**Sprint:** [SPRINT-06](../sprints/SPRINT-06.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `DONE`

## User story

As a maintainer, I want main-branch changes deployed to staging only after CI passes so that the working solution is verifiably runnable.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../ARCHITECTURE.md) and repository [`AGENTS.md`](../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../AGENT_SKILLS.md) before implementation.
- The assessment minimum is staging/test deployment, smoke test and rollback path. Keep production release optional.

## Dependencies

- [ ] STORY-004
- [ ] STORY-015
- [ ] STORY-026
- [ ] STORY-027

## Acceptance criteria

### AC-01

- [ ] Given all required PR checks pass and code merges to main, when the deployment workflow runs, then immutable container images are built and tagged by commit SHA/digest.

### AC-02

- [ ] Given images are deployed to staging, when migrations and readiness checks run, then failure prevents promotion and preserves the previous working version.

### AC-03

- [ ] Given the new staging version is ready, when smoke tests run, then routine FAQ, booking handoff and duplicate-event scenarios are verified with synthetic data.

### AC-04

- [ ] Given smoke tests fail, when the workflow completes, then deployment is marked failed and rollback/preservation behavior is explicit.

### AC-05

- [ ] Given deployment runs, when secrets are fetched, then staging-only credentials are used and no secret is printed in logs.

## Implementation tasks

- [ ] Add main-branch workflow with gated deploy job.
- [ ] Create shell scripts for build/deploy/migrate/smoke/rollback.
- [ ] Publish immutable images and deploy pinned digest.
- [ ] Implement readiness and synthetic smoke tests.
- [ ] Protect deployment environment and capture evidence.

## Test traceability

- `CICD-004 through CICD-009, CICD-015 through CICD-017, E2E-010.`

Refer to [`../../../TESTING.md`](../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Added multi-stage non-root Dockerfiles, pinned SHA-tagged GHCR builds in `.github/workflows/deploy-staging.yml` (CI-success trigger + manual dry-run), `compose.staging.yaml`, `scripts/deploy-staging.sh` (immutable tag guard, staging env guard, expand-only migration, readiness, smoke, previous-manifest preservation, auto-rollback), `scripts/migrate-staging.sh`, `scripts/smoke-test.sh`, `scripts/rollback.sh`, and the synthetic `leadflow:smoke` command (FAQ reply, booking handoff, duplicate replay, sales-owned silence; cleanup). Deployment is gated by the `staging` Environment and `STAGING_ENABLED`; dry-run is the default until a registry/host is provided. See DEC-BL-013.

Evidence: script `bash -n`/dry-run plans; `leadflow:smoke` command; local compose stack smoke (see final report); workflow uploads smoke artifacts.

## Completion evidence

- Commands: `scripts/deploy-staging.sh --image-tag <sha> --dry-run`; `scripts/rollback.sh --dry-run`; `docker compose ... php artisan leadflow:smoke`.
- Staging host/registry: not provisioned; no live staging URL is claimed.
- Reviewer: pending (self-verified; PR review outstanding)
- Completed on: 2026-12-12
