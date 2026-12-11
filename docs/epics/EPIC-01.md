# EPIC-01 — Developer Foundation and Contracts

**Status:** `BACKLOG`  
**Goal:** Establish a reproducible, secure starting point and explicit contracts across the polyglot repository.  
**Outcome:** A new contributor can start the local stack, run CI, and understand versioned service boundaries.

## Business value

This epic groups work that delivers one coherent capability required by the case study or needed to demonstrate reliable engineering.

## Scope

### Included

- Create the project repository skeleton (STORY-001)
- Provide a reproducible Docker Compose development environment (STORY-002)
- Define versioned API and event contracts (STORY-003)
- Establish continuous integration quality gates (STORY-004)

### Excluded

- Anything explicitly listed as a non-goal in the canonical technical specification.
- New infrastructure or agent autonomy that does not improve acceptance evidence.

## Stories

- [STORY-001 — Create the project repository skeleton](../stories/STORY-001.md) — Sprint 00 / 2 points / MUST
- [STORY-002 — Provide a reproducible Docker Compose development environment](../stories/STORY-002.md) — Sprint 00 / 3 points / MUST
- [STORY-003 — Define versioned API and event contracts](../stories/STORY-003.md) — Sprint 00 / 3 points / MUST
- [STORY-004 — Establish continuous integration quality gates](../stories/STORY-004.md) — Sprint 00 / 2 points / MUST

## Dependencies

- None; this is a foundation epic.

## Epic acceptance / exit criteria

- [ ] A fresh checkout has documented setup and health checks.
- [ ] API/event schemas are versioned and validated.
- [ ] PR CI runs the implemented component checks.
- [ ] No real credentials are committed or baked into images.

## Risks and controls

- Risk: optional architecture work delays the required case-study workflow. Control: complete all `MUST` stories in dependency order before `COULD` items.
- Risk: external model availability changes. Control: use provider interfaces, pinned model IDs per run and deterministic test doubles.
- Risk: duplicate delivery creates duplicate business actions. Control: transactional writes, unique constraints and action-commit idempotency.

## Review evidence

- Link the relevant test run, demo recording/screenshots, evaluation output or deployment run when the epic is reviewed.
- Record accepted scope changes in [`../DECISION_LOG.md`](../DECISION_LOG.md).
