# EPIC-04 — AI Decisioning and Safe Generation

**Status:** `BACKLOG`  
**Goal:** Integrate System One decision models and optional generative summaries behind strict provider interfaces and deterministic policy enforcement.  
**Outcome:** Jev/Clef decisions are benchmarkable, validated and fail closed; generative summaries never become authoritative business facts.

## Business value

This epic groups work that delivers one coherent capability required by the case study or needed to demonstrate reliable engineering.

## Scope

### Included

- Integrate OpenRouter System One Decisions API (STORY-016)
- Validate decision outputs and enforce routing policy (STORY-017)
- Generate sales summaries with deterministic fallback (STORY-018)
- Add AI provider resilience and safe degradation (STORY-019)

### Excluded

- Anything explicitly listed as a non-goal in the canonical technical specification.
- New infrastructure or agent autonomy that does not improve acceptance evidence.

## Stories

- [STORY-016 — Integrate OpenRouter System One Decisions API](../stories/STORY-016.md) — Sprint 03 / 5 points / MUST
- [STORY-017 — Validate decision outputs and enforce routing policy](../stories/STORY-017.md) — Sprint 03 / 5 points / MUST
- [STORY-018 — Generate sales summaries with deterministic fallback](../stories/STORY-018.md) — Sprint 03 / 3 points / SHOULD
- [STORY-019 — Add AI provider resilience and safe degradation](../stories/STORY-019.md) — Sprint 03 / 3 points / MUST

## Dependencies

- EPIC-03
- EPIC-07

## Epic acceptance / exit criteria

- [ ] Decision model requests use the OpenRouter Decisions API.
- [ ] Invalid/uncertain/model-failure outcomes escalate safely.
- [ ] Summary generation has a deterministic fallback.
- [ ] Prompt/model/schema versions and usage metadata are recorded safely.

## Risks and controls

- Risk: optional architecture work delays the required case-study workflow. Control: complete all `MUST` stories in dependency order before `COULD` items.
- Risk: external model availability changes. Control: use provider interfaces, pinned model IDs per run and deterministic test doubles.
- Risk: duplicate delivery creates duplicate business actions. Control: transactional writes, unique constraints and action-commit idempotency.

## Review evidence

- Link the relevant test run, demo recording/screenshots, evaluation output or deployment run when the epic is reviewed.
- Record accepted scope changes in [`../DECISION_LOG.md`](../DECISION_LOG.md).
