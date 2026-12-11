# Incremental Implementation Plan

> **Status note (2026-12-11):** SPRINT-00 through SPRINT-02 are implemented and verified (64 Laravel tests, Go policy/orchestrator tests with `-race`). SPRINT-03 onwards remain. See `docs/STORY_INDEX.md` for per-story status and `docs/QUEUES.md` for the queue topology. The full 30-story execution plan lives in `~/.commandcode/plans/leadflow-backlog-implementation.md`.

The order below keeps the solution demonstrable early and prevents infrastructure work from blocking the core workflow.

## Phase 0 — Repository and contracts

- Create Laravel, Go worker, Vue UI and Python evaluation folders.
- Add `.env.example`, `.gitignore`, formatting/lint commands and Docker Compose skeleton.
- Define OpenAPI/JSON contracts for simulated webhook, internal context, FAQ search and action commit.
- Add architecture decision records and baseline synthetic fixtures.

**Exit:** local services boot, health endpoints work, no secrets in Git, CI runs a placeholder test suite.

## Phase 1 — Deterministic business workflow

- Implement simulated webhook receiver and inbound event persistence.
- Implement conversation/message models, ownership state machine and admin timeline.
- Implement approved FAQ table and full-text retrieval.
- Implement deterministic rule-based routing as a baseline (no model required yet).
- Implement sales handoff record with history, summary placeholder, reason and next action.
- Add unique constraints and duplicate-event tests.

**Exit:** the case's example messages work deterministically and idempotently.

## Phase 2 — Outbox and Go worker

- Implement transactional outbox in Laravel.
- Implement RabbitMQ publisher and queue topology (main, retry, dead-letter).
- Implement Go worker, context fetch and action-commit client.
- Add manual ACK, bounded prefetch/concurrency, retry limits and graceful shutdown.
- Add stale conversation version rejection.

**Exit:** worker processes an event end-to-end; replay and crash tests prove no duplicate business effect.

## Phase 3 — System One decisions

- Implement OpenRouter Decisions API adapter.
- Start with `typesafe/jev-1.14`; add `cloudflare/clef-flash` as a swappable provider/model.
- Version decision questions/schema; parse typed answers strictly.
- Build a golden decision dataset and benchmark script.
- Calibrate thresholds; retain deterministic hard constraints and fail-closed behavior.

**Exit:** the selected model is supported by measured evidence and model failure safely hands off.

## Phase 4 — Optional semantic FAQ retrieval

- Add `pgvector` extension and 1024-dimension embedding column for `baai/bge-m3`.
- Add embedding generation on FAQ create/update/approve.
- Add query embedding and hybrid retrieval.
- Build BM25, vector and hybrid retrieval benchmarks.
- Add embedding provider failure fallback to full-text, then handoff if unsupported.

**Exit:** retrieval benchmark is repeatable and unsupported questions are not automatically answered.

## Phase 5 — Sales summary generation and observability

- Add OpenRouter Chat Completions adapter for summary generation only.
- Add deterministic summary fallback.
- Add model/prompt/usage metadata, structured logs and trace propagation.
- Add queue, latency, error, handoff and cost metrics.

**Exit:** a handoff includes useful context even when generative inference fails.

## Phase 6 — Security and deployment

- Integrate Infisical machine identities (CI via OIDC where configured; runtime read-only identity).
- Mount file-backed secrets to the minimum required containers.
- Add Gitleaks, dependency and container scanning.
- Add GitHub PR workflow, immutable image build, staging deployment and smoke test.
- Add rollback script and rehearse failure recovery.
- Optionally demonstrate blue/green slot switching after schema compatibility is proven.

**Exit:** clean pipeline run and recorded staging smoke/rollback evidence.

## Phase 7 — Interview packaging

- Prepare five-minute architecture walkthrough.
- Prepare live demo: FAQ reply → booking follow-up → sales handoff.
- Demonstrate duplicate replay and AI failure.
- Show evaluation results, telemetry and CI/CD deployment.
- Keep a pre-seeded fallback demo dataset in case external model provider availability is poor.

**Exit:** the demo is repeatable using synthetic data and can run without depending on a live external model for every test.

## Priority rule

Do not build the semantic/vector path, blue/green deployment, dashboards or generative summary before the deterministic workflow, ownership and idempotency tests are correct. Those features improve the engineering story but do not compensate for a broken core workflow.
