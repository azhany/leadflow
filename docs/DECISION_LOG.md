# Backlog Decision Log

Use this file when a product, architecture, scope or sequencing decision changes the agreed engineering baseline. Keep entries concise and link the affected epic/story/ADR.

## Rules

- Do not silently change a hard architecture boundary from [`../../ARCHITECTURE.md`](../ARCHITECTURE.md) or [`../../TECHNICAL_SPEC.md`](../TECHNICAL_SPEC.md).
- Record date, status, context, options, decision and consequences.
- If a decision changes data contracts, test coverage, security posture or deployment compatibility, update affected stories and acceptance criteria.
- Keep rejected alternatives where useful so the team does not revisit the same question without new evidence.

## Entries

### DEC-BL-001 — Keep this as BMAD-inspired Lite

- **Status:** Accepted
- **Context:** The engineering pack already contains the product context, technical specification, architecture, testing strategy and deployment design. A full planning framework installation would add ceremony without improving this case-study delivery.
- **Decision:** Use lightweight product brief → epics → sprints → stories with acceptance criteria, test traceability and definition of done. Preserve existing documents as the source of truth.
- **Consequences:** No duplicated full PRD or separate architecture rewrite. Stories link to canonical documents and test IDs.

### DEC-BL-002 — Prioritise the deterministic vertical slice

- **Status:** Accepted
- **Context:** The assessment requires working routine replies, sales handoff, deduplication and AI failure behaviour.
- **Decision:** Complete Sprint 1 without live model dependencies, then add RabbitMQ/Go execution and real model adapters incrementally.
- **Consequences:** Provider models, embeddings, dashboards and blue/green cannot delay core business invariants or the minimum staging deployment.

### DEC-BL-003 — Embeddings and blue/green are optional enhancements

- **Status:** Accepted
- **Context:** A small FAQ can be handled by PostgreSQL full-text search; the case-study deployment requirement can be satisfied by a staging deployment, smoke test and rollback path.
- **Decision:** Feature-flag embeddings and mark blue/green as `COULD`/stretch. Benchmark before enabling semantic retrieval. Implement staging delivery regardless.
- **Consequences:** Keep full-text fallback and do not claim production readiness solely from optional infrastructure work.
