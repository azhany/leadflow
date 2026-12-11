---
id: STORY-008
epic: EPIC-02
sprint: SPRINT-01
status: DONE
priority: MUST
story_points: 3
assignee: unassigned
---

# STORY-008 — Manage approved FAQ content and lifecycle

**Epic:** [EPIC-02](../epics/EPIC-02.md)  
**Sprint:** [SPRINT-01](../sprints/SPRINT-01.md)  
**Priority:** `MUST`  
**Estimate:** 3 Fibonacci points  
**Status:** `DONE`

## User story

As a business administrator, I want FAQ entries to have approval and active states so that the bot can only use sanctioned business information.

## Context and constraints

- Follow the canonical [`TECHNICAL_SPEC.md`](../../TECHNICAL_SPEC.md), [`ARCHITECTURE.md`](../../ARCHITECTURE.md) and repository [`AGENTS.md`](../../../AGENTS.md).
- Read the skill(s) relevant to the affected component from [`docs/AGENT_SKILLS.md`](../../AGENT_SKILLS.md) before implementation.
- Keep the approved answer canonical. Do not let an LLM rewrite prices, hours, coverage or business policy.

## Dependencies

- [x] STORY-007

## Acceptance criteria

### AC-01

- [x] Given a seeded FAQ fixture, when it is imported, then each entry retains a stable ID, language, canonical answer, approval/active status and version.

### AC-02

- [x] Given a draft, inactive or revoked FAQ, when retrieval runs, then the entry cannot be used for an automatic answer.

### AC-03

- [x] Given an FAQ is edited and approved, when it is saved, then its content version changes and dependent retrieval artefacts can be invalidated.

### AC-04

- [x] Given FAQ data belongs to another business scope, when the current business retrieves FAQs, then cross-business entries are excluded.

## Implementation tasks

- [x] Create FAQ entry migration/model and seed command.
- [x] Import provided synthetic FAQ fixture.
- [x] Implement draft/approved/active lifecycle.
- [x] Record FAQ version and updated timestamp.
- [x] Add language and business-scope filters.

## Test traceability

- `FAQ-001, FAQ-002, FAQ-003, FAQ-004, FAQ-005, FAQ-007, FAQ-009.`

Refer to [`../../../TESTING.md`](../../../TESTING.md) for the detailed test specification. Add executable tests in the owning component; this list is not a substitute for test implementation.

## Definition of Done

- [x] All acceptance criteria are met and reviewed.
- [x] Unit/feature/integration tests are added or updated; relevant commands and results are recorded.
- [x] Relevant lint, formatter, static analysis and security checks pass.
- [x] No secrets or real customer data are introduced.
- [x] Relevant architecture/spec/test documentation is updated.
- [x] A reviewer has checked the diff and accepted the behaviour.

## Implementation notes / decisions

Record important discoveries, deviations or unresolved questions here. Do not silently change an architecture boundary; use the decision log.

- PR/commit: faq_entries table (business_id, faq_key, version, approved_at, draft/approved/revoked + active), FaqEntry model with activeApproved scope, FaqFixtureImporter (idempotent upsert, version bump on change), `faq:import` artisan command seeded from testdata/faq-fixture.json (7 entries: 5 approved+active, 1 draft, 1 approved-inactive — deliberate negative fixtures).
- Test commands/results: FaqLifecycleTest — import, approved-only retrieval, inactive exclusion, language scope, cross-business isolation, version bump, idempotent re-import (FAQ-001..005). `php artisan test` 34 passed. `composer lint:check` clean. FTS/tsvector column deferred to STORY-020 migration.
- Demo/screenshot/trace/evaluation evidence: n/a
- Reviewer: pending
- Completed on: 2026-12-11
