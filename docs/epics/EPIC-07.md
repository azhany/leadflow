# EPIC-07 — Secrets Management and Platform Security

**Status:** `BACKLOG`  
**Goal:** Protect provider credentials, webhook ingress, internal service calls and customer-provided content.  
**Outcome:** Credentials are least-privilege and security controls are exercised in CI and fault tests.

## Business value

This epic groups work that delivers one coherent capability required by the case study or needed to demonstrate reliable engineering.

## Scope

### Included

- Establish central secrets management and runtime injection (STORY-026)
- Harden webhook, internal APIs and AI input handling (STORY-027)

### Excluded

- Anything explicitly listed as a non-goal in the canonical technical specification.
- New infrastructure or agent autonomy that does not improve acceptance evidence.

## Stories

- [STORY-026 — Establish central secrets management and runtime injection](../stories/STORY-026.md) — Sprint 00 / 3 points / MUST
- [STORY-027 — Harden webhook, internal APIs and AI input handling](../stories/STORY-027.md) — Sprint 05 / 5 points / MUST

## Dependencies

- EPIC-01

## Epic acceptance / exit criteria

- [ ] Secrets are environment-scoped and runtime-injected.
- [ ] Webhook and internal service authentication are validated.
- [ ] Prompt injection is treated as untrusted content.
- [ ] Secret/dependency/image scans have an explicit gate.

## Risks and controls

- Risk: optional architecture work delays the required case-study workflow. Control: complete all `MUST` stories in dependency order before `COULD` items.
- Risk: external model availability changes. Control: use provider interfaces, pinned model IDs per run and deterministic test doubles.
- Risk: duplicate delivery creates duplicate business actions. Control: transactional writes, unique constraints and action-commit idempotency.

## Review evidence

- Link the relevant test run, demo recording/screenshots, evaluation output or deployment run when the epic is reviewed.
- Record accepted scope changes in [`../DECISION_LOG.md`](../DECISION_LOG.md).
