---
id: STORY-018
epic: EPIC-04
sprint: SPRINT-03
status: DONE
priority: SHOULD
story_points: 3
assignee: unassigned
---

# STORY-018 — Generate sales summaries with deterministic fallback

**Epic:** [EPIC-04](../epics/EPIC-04.md)  
**Sprint:** [SPRINT-03](../sprints/SPRINT-03.md)  
**Priority:** `SHOULD`  
**Estimate:** 3 Fibonacci points  
**Status:** `BACKLOG`

## User story

As a sales representative, I want a concise model-generated summary and suggested next action while retaining the source conversation as the authority.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Generative model is not authorised to send customer-facing prices, booking confirmations or policy facts.

## Dependencies

- [ ] STORY-010
- [ ] STORY-016

## Acceptance criteria

### AC-01

- [x] Given a handoff-worthy conversation, when the summary provider succeeds, then the summary is concise, grounded in recorded messages and accompanied by a suggested next action.

### AC-02

- [x] Given the model introduces a customer fact not present in the history, when summary validation runs, then the unsupported claim is rejected or the deterministic fallback is used.

### AC-03

- [x] Given the generative provider fails, times out or returns invalid structured output, when handoff commits, then a deterministic summary is still present.

### AC-04

- [x] Given any summary is displayed, when sales opens the record, then the original conversation remains accessible and unmodified.

## Implementation tasks

- [x] Implement OpenRouter Chat Completions client for summary-only use.
- [x] Version summary prompt and structured output schema.
- [x] Add deterministic summary fallback.
- [x] Record model/prompt/usage/latency metadata.
- [x] Redact unnecessary sensitive data before generation.

## Test traceability

- `GEN-001 through GEN-010, E2E-007, OBS-007.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [ ] All acceptance criteria are met and reviewed.
- [ ] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [ ] Relevant lint, formatter, static analysis and security checks pass.
- [ ] No secrets or real customer data are introduced.
- [ ] Relevant architecture/spec/test documentation is updated.
- [ ] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

- `internal/providers/chat/client.go`: pinned Chat Completions adapter (`summary-prompt/v1`, temperature 0, max_tokens 256, JSON response format). Failure classification: 401/403→unauthorized, 429→rate-limited, 5xx→provider-error, timeout→timeout (context + http.Client timer both detected).
- `internal/summary`: `FallbackSummary` is deterministic and grounded (reflects only customer messages, never invents prices/confirmations); `UnsupportedClaim` rejects currency amounts, booking-confirmation language, and guarantee/discount commitments that don't appear verbatim in the history; `Generate` orchestrates model→fallback with observability metadata (source, model, prompt version, latency, tokens, cost) merged into the decision answers.
- Anti-injection preamble in the prompt; customer text is untrusted data; phone/customer_ref never enters the prompt.
- Model output rejected (claim validation) → fallback used and handoff still commits (AC-03, GEN-002/003/010).
- OpenRouter chat model is pinned via `OPENROUTER_CHAT_MODEL` (placeholder in `.env.example`; pinned value decided during evaluation, per AGENTS.md).
- Suggested next action from the model is never customer-facing commitment; it guides sales only.

## Completion evidence

- Pull request / commit: working tree (awaiting review).
- Test commands and results: `go test -race ./...` — PASS (10 summary tests: fallback grounding, price/confirmation claim rejection, prompt hardening, provider error/invalid output/nil-provider fallbacks, model success path; 5 chat client tests: valid parse, malformed content, 401/403/429/5xx classification, timeout detection). `gofmt`/`go vet` clean.
- Demo / screenshot / trace / evaluation evidence: n/a (no live key).
- Reviewer: pending.
- Completed on: 2026-12-11.
