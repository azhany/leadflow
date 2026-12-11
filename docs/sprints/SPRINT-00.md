# SPRINT-00 — Repository Bootstrap and Security Baseline

**Status:** `NOT_STARTED`  
**Timebox:** To be set by the team; use actual capacity and demonstrated velocity.  
**Sprint goal:** Create a clean, reproducible development foundation and prevent secret-handling mistakes from the beginning.

## Sprint backlog

| Story | Priority | Points | Dependencies | Status |
|---|---:|---:|---|---|
| [STORY-001 — Create the project repository skeleton](../stories/STORY-001.md) | MUST | 2 | None | `BACKLOG` |
| [STORY-002 — Provide a reproducible Docker Compose development environment](../stories/STORY-002.md) | MUST | 3 | STORY-001 | `BACKLOG` |
| [STORY-003 — Define versioned API and event contracts](../stories/STORY-003.md) | MUST | 3 | STORY-001 | `BACKLOG` |
| [STORY-004 — Establish continuous integration quality gates](../stories/STORY-004.md) | MUST | 2 | STORY-001 | `BACKLOG` |
| [STORY-026 — Establish central secrets management and runtime injection](../stories/STORY-026.md) | MUST | 3 | STORY-001, STORY-002 | `BACKLOG` |

## Suggested execution order

1. **STORY-001 — Create the project repository skeleton:** As a developer, I want a predictable monorepo layout so that the Laravel control plane, Go agent runtime, Vue interface and Python evaluation harness can evolve with clear ownership.
2. **STORY-002 — Provide a reproducible Docker Compose development environment:** As a developer, I want the required local dependencies to start consistently so that the complete vertical slice can be exercised without manually installing infrastructure services.
3. **STORY-003 — Define versioned API and event contracts:** As an engineer, I want explicit, versioned contracts between the simulated channel, Laravel and Go so that services can be implemented and tested independently.
4. **STORY-004 — Establish continuous integration quality gates:** As a maintainer, I want pull requests to run the relevant quality checks so that broken or unsafe changes are caught before merge.
5. **STORY-026 — Establish central secrets management and runtime injection:** As a maintainer, I want credentials stored outside source control and injected only into the services that require them so that provider and infrastructure keys cannot leak.

## Sprint guardrails

Do not begin model integration until secret paths and mock-provider strategy exist.

## Sprint review / demo

Repository skeleton, local infra, contracts, CI skeleton and secret manager bootstrap.

## Exit criteria

- [ ] Local Compose stack starts with health checks.
- [ ] Versioned contracts are committed.
- [ ] CI runs baseline checks.
- [ ] Developer secret workflow is documented and no secrets are committed.

## Sprint retrospective

Fill this section at sprint close:

- What went well:
- What caused rework or blocked progress:
- What should change in the next sprint:
- Stories carried over and why:
- Evidence links (CI runs, reports, traces, screenshots):

## Definition of Done

- All story acceptance criteria in the sprint are met or explicitly carried over with a reason.
- Automated tests are added/updated and the documented relevant test commands pass.
- Security and data-handling rules in `AGENTS.md` remain satisfied.
- Documentation and configuration examples are updated.
- No secret, synthetic test data containing real PII, or unverified benchmark claim is committed.
