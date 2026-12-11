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

### DEC-BL-006 — Evidence-gated retrieval keeps one driver-independent evidence score

- **Status:** Accepted
- **Date:** 2026-12-11
- **Context:** STORY-020 requires PostgreSQL full-text retrieval with a calibrated evidence threshold and tie/conflict policy. ts_rank scores are driver-specific and not comparable with a calibrated 0–1 threshold; unit/feature tests run on SQLite while CI and Compose run PostgreSQL.
- **Decision:** PostgreSQL FTS (`to_tsvector('english', …)` generated column + GIN index, `websearch_to_tsquery`) gates the candidate set on PostgreSQL; the evidence score itself is the driver-independent normalized token overlap (same bilingual normalization as the deterministic routing policy). If FTS yields no candidates, a lexical scan is used as a fail-safe; the threshold, tie-margin and duplicate-content policy in `FaqSearchService` are the only gates to an automatic reply. The worker additionally restricts retrieval to `ms` content when high-precision Malay markers are detected (FAQ-005 fail-closed); otherwise both languages compete and the policy's language preference decides.
- **Consequences:** Thresholds mean the same thing on every driver and stay configurable (`FAQ_EVIDENCE_THRESHOLD`, `FAQ_TIE_MARGIN`, `FAQ_SEARCH_LIMIT`). FTS quirks can never silently zero out recall, and retrieval never fabricates answer text.

### DEC-BL-007 — faq-search/v1 and action-commit/v1 finalised pre-release (STORY-020)

- **Status:** Accepted
- **Date:** 2026-12-11
- **Context:** The STORY-003 contract sketches predated the implementations. The shipped `/internal/v1/faq/search` returned an unranked full list that did not match `faq-search/v1`, and `action-commit/v1` omitted implemented proposal fields (`faq_key`, model/provider/score/decision metadata) while listing a never-implemented `NO_ACTION`.
- **Decision:** Finalise both schemas against the implementation without a version bump: the only producer (Go worker) and consumer (Laravel) were updated in the same change and no external consumer exists. `faq-search/v1` is now event-scoped (`event_id` required; `business_id` an optional cross-check) and carries the `evidence` sufficiency verdict plus per-candidate `faq_key`/`version`. `action-commit/v1` adds optional `faq_entry_id`/`faq_version` so Laravel can reject stale FAQ evidence at commit (AC-04); `RECORD_IGNORED` replaces `NO_ACTION`. Recorded in `contracts/README.md`.
- **Consequences:** Contract, implementation, fixtures and worker DTOs agree from STORY-020 onward; future changes must follow the documented compatibility policy (bump on breaking).

### DEC-BL-008 — Evaluation-driven policy calibration and golden/expanded dataset split

- **Status:** Accepted
- **Date:** 2026-12-11
- **Context:** STORY-023 expanded `testdata/lead-routing-cases.jsonl` from 24 to 60 cases. Two component tests (PHP `RoutingPolicyTest`, Go `TestRoutingCases`) asserted parity over the whole file, so expansion required a decision on what the tests guard. The new `ROUTE-028` case ("How much is the standard package?") exposed that the `package` keyword in the custom-quote markers hijacked a routine pricing question that the approved pricing FAQ answers.
- **Decision:**
  1. Remove `package` from the quote markers in the Laravel policy, the Go policy and the evaluation port; genuine deal wording still escalates via `quote/group/bulk/commercial/office/event`. Regression tests added in all three components (`ROUTE-028 calibration`).
  2. Split the dataset surface: `ROUTE-001..024` remain the reviewed golden set asserted by component tests and the harness `--golden-parity` CI gate; `ROUTE-025..060` are the measurement surface of `evaluation/scripts/evaluate_routing.py`, including documented calibration gaps (see `testdata/README.md`).
  3. Keep the one measured false auto-reply (`ROUTE-036`, two-token query at the evidence threshold) as a documented, test-tracked gap rather than relabelling it; the harness reports it under the top safety metric.
  4. Evaluation reports are committed under `artifacts/test-reports/evaluation/` as versioned evidence (gitignore exception); fixture-mode reports always state their `source`.
- **Consequences:** Golden parity is preserved (all 24 reviewed labels still pass in PHP, Go and the Python port). Policy precision improved without loosening any safety constraint; future threshold changes must come from harness measurements, recorded here and in `docs/EVALUATION.md`.
