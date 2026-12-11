# BMAD-METHOD v4-inspired Lite Backlog

**Project:** Zentechnica AI Lead Replies and Sales Handoffs  
**Method:** BMAD-METHOD v4-inspired Lite (adapted to the existing engineering pack)  
**Status:** Proposed backlog; all items start in `BACKLOG`  
**Source of truth:** [`../../TECHNICAL_SPEC.md`](../TECHNICAL_SPEC.md), [`../../ARCHITECTURE.md`](../ARCHITECTURE.md), [`../../TESTING.md`](../../TESTING.md), [`../../SECURITY.md`](../SECURITY.md), [`../../DEPLOYMENT.md`](../DEPLOYMENT.md)

## 1. What this is

This is a deliberately lightweight BMAD-style planning layer, not a claim that the complete official BMAD workflow or all of its agents/templates have been installed. It uses the useful planning hierarchy:

**Product context → Epics → Sprints → Stories → Acceptance tests → Review evidence.**

The existing engineering pack remains authoritative for architecture and requirements. This backlog decomposes that baseline into implementable work; it must not silently change architectural decisions.

## 2. Files

- [`PRODUCT_BRIEF.md`](PRODUCT_BRIEF.md) — concise product goal, actors, scope and success measures.
- [`EPICS.md`](EPICS.md) — epic index and dependency overview.
- [`SPRINTS.md`](SPRINTS.md) — sprint sequence and delivery gates.
- [`STORY_INDEX.md`](STORY_INDEX.md) — searchable list of all stories.
- [`STORY_TEMPLATE.md`](STORY_TEMPLATE.md) — standard story authoring template.
- [`DECISION_LOG.md`](DECISION_LOG.md) — rules for changing scope or architecture.
- `epics/EPIC-xx.md` — one outcome-focused file per epic.
- `sprints/SPRINT-xx.md` — one plan and review gate per sprint.
- `stories/STORY-xxx.md` — one independently implementable story per file.

## 3. Delivery workflow

For each story:

1. Read the story, its epic, relevant sprint plan, root `AGENTS.md`, and the referenced technical specification sections.
2. Read the relevant project skill under `/.agents/skills/` before changing the affected component.
3. Confirm dependencies are complete and acceptance criteria are testable. Split the story if it spans unrelated concerns.
4. Implement the smallest vertical slice. Write/update automated tests with the implementation.
5. Run required checks and record exact commands/results in the story's completion notes or PR.
6. Update story status and sprint progress only after acceptance criteria pass.
7. Human reviewer accepts the story; then pull the next ready story.

## 4. Status and priority conventions

**Status:** `BACKLOG` → `READY` → `IN_PROGRESS` → `IN_REVIEW` → `DONE`. Use `BLOCKED` when a dependency or external constraint prevents progress. Do not mark a story `DONE` merely because code was generated.

**Priority:** `MUST`, `SHOULD`, `COULD`. This is delivery priority, not model confidence or technical risk.

**Estimate:** Fibonacci story points (1, 2, 3, 5, 8) are relative sizing only. Do not convert them directly to hours. Re-estimate after the first completed sprint if actual velocity differs.

## 5. Sprint rules

- Sprint 0 is setup/security foundation; subsequent sprints are ordered by dependency and demonstrable increments.
- Timebox and capacity are decided by the team; this plan does not promise calendar dates.
- Keep one sprint goal. Avoid starting optional work before all `MUST` acceptance criteria in the current sprint are met.
- Sprint review must demonstrate a running behaviour or pipeline result, not only completed documentation.
- A sprint can carry over incomplete stories, but the reason and impact must be recorded.

## 6. Scope guardrails

- Laravel owns business data and state transitions; Go owns asynchronous agent execution; Python is evaluation-only initially.
- Jev/Clef use OpenRouter Decisions API; generative summaries use Chat Completions; embeddings use Embeddings API.
- RabbitMQ uses an outbox and at-least-once delivery assumptions; database idempotency is mandatory.
- FAQ auto-replies must use approved canonical content. AI decisions are recommendations, not authorisation.
- Embeddings, blue/green and richer dashboards are optional/stretch capabilities. Do not let them delay the required vertical slice, staging deployment or demo.
- The messaging channel is simulated; do not add live WhatsApp/Meta integration unless scope is explicitly revised.
- No Cloudflare Tunnel or `cloudflared` ingress is part of this project.

## 7. Traceability

Every story references relevant test IDs from [`../../TESTING.md`](../../TESTING.md). The canonical detailed test definitions remain there; story test references are traceability pointers, not duplicated test content.

The original assessment requires a routine reply, follow-up sales handoff, duplicate-event behaviour, AI failure handling, automated checks, staging deployment, smoke test and rollback explanation. Keep those evidence paths visible in sprint reviews.
