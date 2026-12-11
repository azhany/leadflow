# EPIC-08 — CI/CD, Deployment and Assessment Readiness

**Status:** `BACKLOG`  
**Goal:** Deliver the required staging deployment and prepare reliable evidence for the second-interview demonstration.  
**Outcome:** A commit can pass checks, deploy to staging, pass a synthetic smoke test and be rolled back; the demo is repeatable.

## Business value

This epic groups work that delivers one coherent capability required by the case study or needed to demonstrate reliable engineering.

## Scope

### Included

- Deploy immutable images to staging and run smoke tests (STORY-028)
- Implement blue/green release and rehearse rollback (STORY-029)
- Prepare the repeatable interview demonstration and evidence pack (STORY-030)

### Excluded

- Anything explicitly listed as a non-goal in the canonical technical specification.
- New infrastructure or agent autonomy that does not improve acceptance evidence.

## Stories

- [STORY-028 — Deploy immutable images to staging and run smoke tests](../stories/STORY-028.md) — Sprint 06 / 5 points / MUST
- [STORY-029 — Implement blue/green release and rehearse rollback](../stories/STORY-029.md) — Sprint 06 / 5 points / COULD
- [STORY-030 — Prepare the repeatable interview demonstration and evidence pack](../stories/STORY-030.md) — Sprint 06 / 3 points / MUST

## Dependencies

- EPIC-01
- EPIC-03
- EPIC-06
- EPIC-07

## Epic acceptance / exit criteria

- [ ] Main deploys immutable images to staging only after gates pass.
- [ ] Smoke tests cover the lead-response workflow.
- [ ] Rollback is documented and rehearsed.
- [ ] Interview demonstration and evidence are repeatable.

## Risks and controls

- Risk: optional architecture work delays the required case-study workflow. Control: complete all `MUST` stories in dependency order before `COULD` items.
- Risk: external model availability changes. Control: use provider interfaces, pinned model IDs per run and deterministic test doubles.
- Risk: duplicate delivery creates duplicate business actions. Control: transactional writes, unique constraints and action-commit idempotency.

## Review evidence

- Link the relevant test run, demo recording/screenshots, evaluation output or deployment run when the epic is reviewed.
- Record accepted scope changes in [`../DECISION_LOG.md`](../DECISION_LOG.md).
