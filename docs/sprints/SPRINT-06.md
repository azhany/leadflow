# SPRINT-06 — Staging Release, Rollback and Interview Demo

**Status:** `DONE_WITH_CARRYOVER`
**Timebox:** To be set by the team; use actual capacity and demonstrated velocity.
**Sprint goal:** Meet the case-study deployment requirements and package the demonstration evidence.

## Sprint backlog

| Story | Priority | Points | Dependencies | Status |
|---|---:|---:|---|---|
| [STORY-028 — Deploy immutable images to staging and run smoke tests](../stories/STORY-028.md) | MUST | 5 | STORY-004, STORY-015, STORY-026, STORY-027 | `DONE` |
| [STORY-029 — Implement blue/green release and rehearse rollback](../stories/STORY-029.md) | COULD | 5 | STORY-028 | `CARRIED_OVER` |
| [STORY-030 — Prepare the repeatable interview demonstration and evidence pack](../stories/STORY-030.md) | MUST | 3 | STORY-017, STORY-018, STORY-023, STORY-025, STORY-028 | `DONE` |

## Suggested execution order

1. **STORY-028 — Deploy immutable images to staging and run smoke tests:** As a maintainer, I want main-branch changes deployed to staging only after CI passes so that the working solution is verifiably runnable.
2. **STORY-029 — Implement blue/green release and rehearse rollback:** As an operator, I want a new application slot validated before traffic switches so that a failed release can return to the previous version quickly.
3. **STORY-030 — Prepare the repeatable interview demonstration and evidence pack:** As the candidate, I want a repeatable demonstration and concise technical walkthrough so that the solution can be evaluated against the supplied scorecard.

## Sprint guardrails

STORY-029 is a stretch goal. Do not sacrifice required staging deployment and smoke-test evidence to implement blue/green.

## Sprint review / demo

Show the pipeline, staging smoke result, rollback evidence and five-minute technical walkthrough.

## Exit criteria

- [x] PR checks gate merges (defined; GitHub-hosted run pending push).
- [x] Main deployment builds immutable SHA-tagged images; staging deploy is environment-gated and dry-run until a host is provided.
- [x] Smoke test verifies FAQ, handoff and duplicate replay locally; staging run pending target provisioning.
- [ ] Rollback script exercised on staging; blue/green rehearsal pending (STORY-029 carried over).
- [x] Interview demo works with pre-seeded synthetic data and has an offline/deterministic fallback.

## Sprint retrospective

STORY-028 and STORY-030 are `DONE`; STORY-029 is `CARRIED_OVER` (COULD). Staging deployment workflow and smoke/rollback scripts are delivered with a dry-run gate because no staging host/registry is provisioned here. Local smoke and rollback plans are verified; live staging and blue/green rehearsal are not claimed.

- What went well: vertical slice stayed deterministic and testable; failure paths (auth, injection, provider failure, duplicate replay) were covered before demo packaging.
- What caused rework or blocked progress: no staging host/registry/Infisical identity in this environment; GitHub-hosted CI and live provider runs cannot be executed locally.
- What should change in the next sprint: provision the staging target and run the rollback drill before claiming deployment acceptance.
- Stories carried over and why: STORY-029 (COULD) — no second slot/proxy to rehearse; helper delivered.

## Definition of Done

- All story acceptance criteria in the sprint are met or explicitly carried over with a reason.
- Automated tests are added/updated and the documented relevant test commands pass.
- Security and data-handling rules in `AGENTS.md` remain satisfied.
- Documentation and configuration examples are updated.
- No secret, synthetic test data containing real PII, or unverified benchmark claim is committed.
