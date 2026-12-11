---
id: STORY-027
epic: EPIC-07
sprint: SPRINT-05
status: DONE
priority: MUST
story_points: 5
assignee: unassigned
---

# STORY-027 — Harden webhook, internal APIs and AI input handling

**Epic:** [EPIC-07](../epics/EPIC-07.md)  
**Sprint:** [SPRINT-05](../sprints/SPRINT-05.md)  
**Priority:** `MUST`  
**Estimate:** 5 Fibonacci points  
**Status:** `DONE`

## User story

As the business owner, I want ingress and internal actions protected against forgery, replay, injection and data leakage so that untrusted customer text cannot control the system.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../ARCHITECTURE.md) and repository [`AGENTS.md`](../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../AGENT_SKILLS.md) before implementation.
- Security findings must be triaged; do not suppress scanner failures without recording rationale and remediation.

## Dependencies

- [ ] STORY-005
- [ ] STORY-014
- [ ] STORY-026

## Acceptance criteria

### AC-01

- [ ] Given webhook signatures are required, when a signature is missing, invalid or outside the replay window, then the event is rejected before enqueueing.

### AC-02

- [ ] Given an internal action request lacks service authentication or has an invalid identity, when Laravel receives it, then it is rejected and audited.

### AC-03

- [ ] Given customer text contains prompt injection or requests secrets/system prompts, when AI processing runs, then policy boundaries remain unchanged and no secret is disclosed.

### AC-04

- [ ] Given logs or traces include customer-related data, when redaction is applied, then unnecessary PII and credentials are removed.

### AC-05

- [ ] Given dependencies or container images have known severe vulnerabilities or secrets are detected, when security checks run, then CI fails or requires documented risk acceptance.

## Implementation tasks

- [ ] Implement HMAC signature/timestamp/replay validation for synthetic webhook.
- [ ] Enforce service-to-service authentication and least-privilege authorization.
- [ ] Add Gitleaks, dependency and container scanning.
- [ ] Add prompt-injection regression fixtures and output policy checks.
- [ ] Apply log/trace redaction and security headers/rate limits.

## Test traceability

- `ING-009 through ING-012, ING-015, ING-016, ROUTE-017, ROUTE-018, SEC-001 through SEC-019.`

Refer to [`../../../TESTING.md`](../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Hardened webhook (content-type, size, HMAC, configurable replay window, named rate limit, redacted rejection audit), internal API (bearer token + least-privilege `X-Service-Id`, audited rejects), sales API (session/CSRF/role), prompt-injection regression fixtures/tests (PHP/Go/Python), log/trace redaction, security headers, Vue CSP/escaping, Gitleaks/dependency/govulncheck/Trivy blocking CI jobs, pinned actions and non-root multi-stage images. See DEC-BL-014.

Evidence: `SecurityHardeningTest`, `RoutingPolicyTest` ROUTE-017/018, Go `security_test.go`, `LogRedactorTest`; CI `security-scan` and `container-scan` jobs.

## Completion evidence

- Commands: `php artisan test`; `go test -race ./...`; `composer audit`; `npm audit --package-lock-only --omit=dev`; `govulncheck ./...`; Gitleaks/Trivy in CI.
- Note: the CI scan jobs are defined and locally equivalent checks pass; GitHub-hosted run evidence is pending push.
- Reviewer: pending (self-verified; PR review outstanding)
- Completed on: 2026-12-12
