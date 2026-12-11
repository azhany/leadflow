# SPRINT-05 — Sales Operations, Observability and Security Hardening

**Status:** `NOT_STARTED`  
**Timebox:** To be set by the team; use actual capacity and demonstrated velocity.  
**Sprint goal:** Make handoffs easy to inspect and the complete workflow supportable, traceable and safer.

## Sprint backlog

| Story | Priority | Points | Dependencies | Status |
|---|---:|---:|---|---|
| [STORY-024 — Build the sales inbox and conversation detail UI](../stories/STORY-024.md) | SHOULD | 5 | STORY-007, STORY-010 | `BACKLOG` |
| [STORY-025 — Add correlated logs, traces and operational metrics](../stories/STORY-025.md) | SHOULD | 5 | STORY-011, STORY-013, STORY-016 | `BACKLOG` |
| [STORY-027 — Harden webhook, internal APIs and AI input handling](../stories/STORY-027.md) | MUST | 5 | STORY-005, STORY-014, STORY-026 | `BACKLOG` |

## Suggested execution order

1. **STORY-024 — Build the sales inbox and conversation detail UI:** As a sales representative, I want to see assigned handoffs and their conversation context so that I can understand and act on leads quickly.
2. **STORY-025 — Add correlated logs, traces and operational metrics:** As an operator, I want to trace each inbound event through queueing, inference and action commit so that failures and latency bottlenecks can be diagnosed.
3. **STORY-027 — Harden webhook, internal APIs and AI input handling:** As the business owner, I want ingress and internal actions protected against forgery, replay, injection and data leakage so that untrusted customer text cannot control the system.

## Sprint guardrails

Keep dashboard scope deliberately narrow: this is a demo sales inbox, not a CRM.

## Sprint review / demo

Demonstrate a handoff in the UI and trace it end-to-end.

## Exit criteria

- [ ] Sales inbox exposes history, summary, reason and next action.
- [ ] Trace IDs correlate webhook, broker, worker and action commit.
- [ ] Metrics show queue health, provider failure and latency.
- [ ] Security checks cover webhook, internal API, secrets, PII and prompt injection.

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
