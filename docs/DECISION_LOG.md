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

### DEC-BL-009 — Hybrid retrieval degrades to full-text with diagnostics; fusion keeps the evidence scale

- **Status:** Accepted
- **Date:** 2026-12-11
- **Context:** STORY-022 requires lexical+semantic candidate fusion (documented method, dedupe, deterministic tie-break, diagnostics) while STORY-021 (pgvector) is deferred. The endpoint must stay honest about what retrieval actually ran.
- **Decision:**
  1. `HybridCandidateMerger` implements Reciprocal Rank Fusion (RRF, `FAQ_RRF_K` default 60) over ranked source lists: dedupe by FAQ id, deterministic FAQ-key tie-break. Fusion decides ordering only; each candidate keeps its normalized 0..1 evidence score so the calibrated evidence threshold keeps its meaning (documented score-scale contract for the future vector retriever).
  2. `mode=hybrid` with no vector retriever configured degrades to full-text and says so in a `diagnostics` block (`requested_mode`, `effective_mode`, `vector_available`, `fused`, `notes`) — STORY-022 AC-03. `mode=vector` alone is rejected (422) until STORY-021 wires a retriever. Diagnostics carry no customer text or PII.
  3. Scope/approval filters stay upstream of fusion: retrievers apply business/language/approval/version filters before candidates reach the merger (AC-02).
  4. The evaluation harness compares recorded `full_text`/`vector`/`hybrid` results on the same dataset (AC-04); baseline full-text runs offline by default.
- **Consequences:** Full-text-only operation remains the guaranteed baseline (sprint guardrail). When STORY-021 lands, it supplies a vector retriever implementing the same evidence-scale contract and hybrid fusion activates without endpoint changes.

### DEC-BL-010 — STORY-021 (pgvector embeddings) deferred within Sprint 4

- **Status:** Accepted (carry-over)
- **Date:** 2026-12-11
- **Context:** STORY-021 is `COULD` (stretch). The Sprint 4 plan explicitly allows skipping it ("Skip if benchmark shows no gain — full-text is the guaranteed baseline"), and DEC-BL-003 already frames embeddings as optional. Practically: the CI and Compose PostgreSQL images do not ship the pgvector extension, Docker daemon access is unavailable in the current environment to verify a modified image locally, and the approved FAQ corpus is five entries — too small for semantic retrieval to demonstrate a measurable gain over the calibrated full-text baseline (retrieval benchmark: R@3 = 1.0).
- **Decision:** Defer STORY-021 with the FTS baseline as the production retrieval path. The hybrid machinery (DEC-BL-009) leaves a clean insertion point: a vector retriever implementing the evidence-scale contract activates `mode=hybrid` fusion when `FAQ_VECTOR_ENABLED` and a pgvector-capable image are available. If a future corpus/benchmark shows gain, implement with: dimension-matched `baai/bge-m3` (1024), `faq_embeddings` table with `embedding_model_id`/`faq_version`/`embedded_at`, unique (faq_id, version, model), never mixing models/dimensions, re-embed command on model change.
- **Consequences:** Sprint 4 exit criterion "optional vector retrieval stores model/version/dimension metadata" is carried over with this reason; all MUST/SHOULD Sprint 4 outcomes (STORY-020, 022, 023) are delivered. No retrieval claim beyond full-text is made anywhere in docs or reports.

### DEC-BL-011 — Sales inbox uses Laravel session auth + CSRF, handoff claim metadata, version-checked actions

- **Status:** Accepted
- **Date:** 2026-12-12
- **Context:** STORY-024 requires a Vue 3/TS inbox with authenticated sales access, optimistic concurrency and audit. The project does not use Sanctum; adding a token stack would expand scope. A separate frontend origin would complicate cookies/CSRF.
- **Decision:**
  1. Serve the SPA same-origin in production through nginx, and proxy via Vite in development, so the standard Laravel `web` session cookie applies. `GET /sales/api/session` returns the CSRF token; mutating calls send `X-CSRF-TOKEN`.
  2. Authorisation is a `sales.auth` middleware reading the authenticated user role (`sales`/`admin`) and returning 401/403 JSON without conversation content; failures are audited.
  3. Claim state lives on `sales_handoffs` (`claimed_by_user_id`, `claimed_at`, `closed_at`); claim increments `conversations.version` and audits, close uses the existing `SALES_OWNED→CLOSED` transition. Every action requires `expected_conversation_version` and returns 409 on stale/conflicting state.
  4. The demo user and password are synthetic and seeded separately (`SalesUserSeeder`); staging must override them.
- **Consequences:** No new auth dependency; the UI remains a thin same-origin SPA. The frontend never holds server secrets. Claim/replay/concurrent-state behaviour is covered by `SalesInboxTest`.

### DEC-BL-012 — Lightweight trace correlation + Prometheus text instead of embedding a full OTel stack

- **Status:** Accepted
- **Date:** 2026-12-12
- **Context:** STORY-025 asks for OTel propagation and metrics without breaking the workflow. Shipping the OTel SDK/collector in every container adds operational weight to a single-host case study and risks telemetry failures affecting requests.
- **Decision:**
  1. Generate/propagate a W3C-compatible `traceparent` and stable `trace_id/event_id/conversation_id` through webhook → outbox → AMQP headers → worker → internal API. Laravel also accepts inbound `traceparent`/`X-Trace-Id`.
  2. Emit JSON logs with redaction on both sides and expose Prometheus text from Laravel (DB-derived) and the worker (in-process counters). Telemetry is best-effort; no exporter call is in the business transaction.
  3. Document the scrape/alert/runbook in `docs/OBSERVABILITY.md` and leave an OTel collector as an optional deployment extension.
- **Consequences:** The case-study correlation requirement is demonstrable without extra infrastructure; no claim of full distributed tracing UI is made. The stable fields can be mapped to OTel spans later.

### DEC-BL-013 — Staging deployment is environment-gated with a dry-run default until a host/registry exists

- **Status:** Accepted
- **Date:** 2026-12-12
- **Context:** STORY-028 requires immutable images, staging deployment, smoke tests and rollback. No staging host, registry or Infisical identity is available in the current environment; inventing a live URL would be dishonest.
- **Decision:**
  1. Deliver pinned-SHA GHCR builds, `compose.staging.yaml`, and deploy/migrate/smoke/rollback scripts. Deployment runs only when `vars.STAGING_ENABLED == 'true'` and the `staging` GitHub Environment approves; otherwise images are built and a notice is emitted.
  2. Manual workflow runs support a true dry-run plan. `scripts/deploy-staging.sh --dry-run` prints the exact steps without Docker/secret access.
  3. Smoke runs inside the backend container (`php artisan leadflow:smoke`) so it can verify committed state without exposing internal credentials to the host; it uses synthetic data and cleans up.
  4. Rollback is image-tag only and never reverses destructive migrations; the previous tag is recorded before every deploy.
- **Consequences:** The mandatory delivery path is reviewable and locally verifiable, but staging/rollback drill evidence remains pending until the target is provisioned. This is labelled in README/EVIDENCE rather than claimed.

### DEC-BL-014 — Security scans are blocking; synthetic sentinel allowlist is narrow

- **Status:** Accepted
- **Date:** 2026-12-12
- **Context:** STORY-027 requires secret/dependency/container scanning; test fixtures deliberately contain obvious fake tokens, and existing docs contain placeholders. A broad allowlist could hide a real credential.
- **Decision:** CI runs Gitleaks (blocking), `composer audit`, `npm audit --omit=dev`, `govulncheck` and Trivy HIGH/CRITICAL scans. `.gitleaks.toml` allowlists only test/fixture paths and unmistakable sentinel values (`*-not-a-real-secret`, `REPLACE_WITH_*`); docs/README matches are included to avoid false positives on placeholder examples. No suppression is added for an actual-format credential.
- **Consequences:** A real secret in application code, compose, scripts or CI remains detectable. Any future exception needs a documented, time-bounded risk acceptance, not a silent allowlist entry.

### DEC-BL-015 — Complete customer-facing simulated chat before new infrastructure
- **Date:** 2026-12-14
- **Status:** Proposed
- **Context:** Outbound FAQ reply rows and sales handoffs exist but the customer cannot see channel-delivered replies or receive a human reply through the current UI. Market alternatives already deliver complete two-way inbox experiences.
- **Decision:** Add EPIC-09..11, SPRINT-07..08 and STORY-031..041; build scoped simulated customer chat, idempotent outbound delivery/receipt, sales reply composer and minimal approved FAQ management. Preserve the historical backlog, architecture and tests.
- **Tradeoffs:** No real messaging providers, billing, booking or vector database. Correctness and full customer↔bot↔sales journey before new features. See `docs/PRODUCT_MVP_V2.md`.
