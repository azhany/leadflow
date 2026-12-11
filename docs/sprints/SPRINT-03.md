# SPRINT-03 — System One Decisioning and Summary Fallback

**Status:** `NOT_STARTED`  
**Timebox:** To be set by the team; use actual capacity and demonstrated velocity.  
**Sprint goal:** Add the real AI boundary with Jev/Clef decision adapters, strict policy validation and safe optional summaries.

## Sprint backlog

| Story | Priority | Points | Dependencies | Status |
|---|---:|---:|---|---|
| [STORY-016 — Integrate OpenRouter System One Decisions API](../stories/STORY-016.md) | MUST | 5 | STORY-013, STORY-026 | `BACKLOG` |
| [STORY-017 — Validate decision outputs and enforce routing policy](../stories/STORY-017.md) | MUST | 5 | STORY-009, STORY-016 | `BACKLOG` |
| [STORY-018 — Generate sales summaries with deterministic fallback](../stories/STORY-018.md) | SHOULD | 3 | STORY-010, STORY-016 | `BACKLOG` |
| [STORY-019 — Add AI provider resilience and safe degradation](../stories/STORY-019.md) | MUST | 3 | STORY-016, STORY-017, STORY-018 | `BACKLOG` |

## Suggested execution order

1. **STORY-016 — Integrate OpenRouter System One Decisions API:** As the agent runtime, I want a provider-neutral decision interface backed by OpenRouter Decisions API so that Jev and Clef can be evaluated without changing orchestration code.
2. **STORY-017 — Validate decision outputs and enforce routing policy:** As the business, I want AI decisions to be treated as untrusted recommendations so that only valid, sufficiently supported outcomes can trigger an automated answer.
3. **STORY-018 — Generate sales summaries with deterministic fallback:** As a sales representative, I want a concise model-generated summary and suggested next action while retaining the source conversation as the authority.
4. **STORY-019 — Add AI provider resilience and safe degradation:** As an operator, I want provider timeouts, throttling and outages to degrade safely so that leads are not lost and the system does not retry forever.

## Sprint guardrails

Use recorded fixtures and mocked providers in CI; live-provider experiments run separately and are opt-in.

## Sprint review / demo

Demonstrate one Jev/Clef classification and a simulated provider outage.

## Exit criteria

- [ ] Decision adapter uses OpenRouter Decisions API.
- [ ] Jev/Clef model IDs and response metadata are recorded.
- [ ] Malformed/uncertain/provider-failure outputs hand off safely.
- [ ] Generative summary failure uses deterministic fallback.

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
