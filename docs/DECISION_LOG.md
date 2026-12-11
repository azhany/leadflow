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

### DEC-BL-004 — User-space toolchain bootstrap; elevation deferred to owner

- **Status:** Accepted
- **Date:** 2026-12-11
- **Context:** The host has no PHP, Go, Node, Composer or docker-compose plugin, and `azhany` is not in the `docker` group; `sudo` requires an interactive password. Network access works.
- **Decision:** Install Go 1.27.5 (`~/.local/go`), Node 26.15.0 (`~/.local/node`) and a Python venv with `get-pip.py` in user space. System packages (`php-*`, `composer`, `docker-compose-v2`, `docker` group membership) are installed by the repository owner via one apt command. Until elevation happens, PHP/Laravel work is written but not executed locally; verification falls back to CI.
- **Consequences:** Local `go`/`node` invocations require `PATH="$HOME/.local/go/bin:$HOME/.local/node/bin:$PATH"`. Docker-based Compose verification waits on the group change; `.env.example` and Compose files remain placeholder-only meanwhile.

### DEC-BL-005 — Local dev uses a single RabbitMQ admin account; staging/prod split publisher/consumer

- **Status:** Accepted
- **Date:** 2026-12-11
- **Context:** The `rabbitmq` image only creates the default user from `RABBITMQ_DEFAULT_USER/PASS`; provisioning separate vhost-scoped publisher and consumer identities locally requires custom init plumbing that does not exist yet. `docs/SECURITY.md` §2 requires per-service credentials outside local dev.
- **Decision:** Local Compose wires the local admin account as publisher+consumer via file-mounted `RABBITMQ_ADMIN_PASSWORD`. Staging/prod provision separate `leadflow_publisher` / `leadflow_consumer` users on a dedicated vhost, injected from Infisical (see `docs/SECURITY.md` §9). Separate local users are introduced when the broker-user bootstrap exists (with STORY-012 or deployment work).
- **Consequences:** Local-only credential sharing is accepted risk for throwaway environments; no local credential is committed or reused anywhere else.
