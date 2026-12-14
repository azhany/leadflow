# LeadFlow Case Study — Engineering Pack

**Document status:** Engineering baseline / implementation-ready specification  
**Prepared:** 10 December 2026  
**Purpose:** Guide implementation, evaluation, deployment and live demonstration of the supplied *AI Engineer Case Study for Ad Lead Replies and Sales Handoffs*.

> This pack defines a proposed engineering solution. It is not a claim that the application has already been implemented. The supplied case study requires a working automation, evaluation evidence, CI/CD, a test deployment and a live demonstration.

## 1. Project objective

Build a small-business lead response system that automatically answers routine questions only from approved FAQ content, and transfers conversations to sales when a person is needed. Use synthetic lead messages and a simulated messaging channel; do not integrate a real WhatsApp, Facebook or Instagram account for the assessment unless explicitly requested later.

The system must demonstrate:

- Approved-FAQ-grounded automatic replies.
- Booking, custom-quote, human-request and unsupported-question handoffs.
- Conversation history, concise summary, handoff reason and suggested next action.
- Conversation ownership: once sales owns a conversation, automated replies stop.
- Idempotent inbound processing and no duplicate outbound reply or handoff on event replay.
- Safe escalation when an AI provider fails or returns an invalid response.
- Automated PR checks, deployment to a test environment from `main`, a post-deployment smoke test and a credible rollback path.

## 2. Chosen example business

Use a fictional Malaysian residential cleaning business. All customers, phone numbers, postcodes, conversations, FAQs and business figures must be synthetic.

This domain provides clear test cases: business hours, service coverage, published packages, booking requests, group quotations and unsupported service-area questions.

## 3. Proposed stack

| Area | Baseline | Reason |
|---|---|---|
| Business/control plane | Laravel (start on Laravel 12; verify current supported release at implementation) | Webhooks, admin UI, validation, authentication, business rules and authoritative state |
| Agent execution | Go | Concurrent queue workers, bounded execution, HTTP clients, cancellation and predictable resource use |
| UI | Vue 3 + TypeScript | Conversation inbox, FAQ administration and demo visibility |
| Primary datastore | PostgreSQL | Relational business state, event ledger, outbox and audit records |
| Vector retrieval | `pgvector` extension | Optional semantic FAQ retrieval without another database service |
| Message broker | RabbitMQ | Asynchronous AI work, acknowledgement, retry and dead-letter handling |
| Decision model | OpenRouter Decisions API: `typesafe/jev-1.14` baseline; `cloudflare/clef-flash` comparison | Typed System One decisions for routing/classification |
| Generative model | OpenRouter Chat Completions API, pinned model ID | Optional sales-summary generation; deterministic fallback remains available |
| Embeddings | OpenRouter Embeddings API; `baai/bge-m3` baseline experiment | Multilingual semantic FAQ retrieval, enabled only when justified |
| Evaluation | Python scripts + versioned JSONL datasets | Repeatable classification, retrieval, quality, latency and cost evaluation |
| Runtime | Docker Compose | Portable local and single-host staging environment |
| CI/CD | GitHub Actions | PR gates, immutable images, staged deployment and smoke testing |
| Secrets | Infisical (recommended) + per-container file-mounted secrets | Central access control and short-lived workload authentication; no secrets in source/images |
| Observability | OpenTelemetry + structured logs; Prometheus/Grafana optional | End-to-end traces and operational metrics |

The stack is deliberately polyglot but not three production services for every concern: Python is an evaluation tool initially, not a production inference server. Laravel remains the source of truth for business state. Go owns execution orchestration, not business ownership.

## 4. Documentation map

- [`AGENTS.md`](AGENTS.md) — repository-wide instructions for coding agents.
- [`TESTING.md`](TESTING.md) — detailed test strategy, 150+ edge-case scenarios, end-to-end examples and test patterns.
- [`tests/README.md`](tests/README.md) — target executable test-suite layout and conventions.
- [`testdata/`](testdata/) — synthetic FAQ and labelled lead-routing cases with a JSON Schema.
- [`docs/ENGINEERING_NOTES.md`](docs/ENGINEERING_NOTES.md) — decisions, NCP-AAI competency mapping and assessment strategy.
- [`docs/TECHNICAL_SPEC.md`](docs/TECHNICAL_SPEC.md) — requirements, state machine, contracts, data model and acceptance criteria.
- [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) — logical architecture, component boundaries and sequence diagrams.
- [`docs/SECURITY.md`](docs/SECURITY.md) — threat model, secrets, access control and data handling.
- [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) — CI/CD, staging, deployment scripts, blue/green extension and rollback.
- [`docs/OBSERVABILITY.md`](docs/OBSERVABILITY.md) — correlation model, metrics catalogue, alerts and runbook.
- [`docs/demo/DEMO.md`](docs/demo/DEMO.md) — five-minute repeatable demonstration and honest limitations.
- [`docs/demo/EVIDENCE.md`](docs/demo/EVIDENCE.md) — evidence index for local/staging verification.
- [`docs/EVALUATION.md`](docs/EVALUATION.md) — golden dataset, metrics, experiments and reporting.
- [`docs/IMPLEMENTATION_PLAN.md`](docs/IMPLEMENTATION_PLAN.md) — incremental delivery order and definition of done.
- [`docs/AGENT_SKILLS.md`](docs/AGENT_SKILLS.md) — local skills and recommended upstream skills to install.
- [`.agents/skills/`](.agents/skills/) — project-specific Agent Skills for later coding work.

## Repository layout

```text
apps/backend/    Laravel control plane (system of record)
apps/worker/     Go agent runtime (orchestration only)
apps/frontend/   Vue 3 + TypeScript sales UI
evaluation/      Python evaluation harness (synthetic, offline-first)
contracts/       Versioned JSON Schemas + fixtures
testdata/        Synthetic FAQ and labelled routing cases (committed)
docs/            Specification, architecture, epics/sprints/stories
scripts/         CI/deploy/smoke/rollback automation
artifacts/       Sanitised test and evaluation evidence
```

## Local setup (quickstart)

Prerequisites: Docker with Compose v2, PHP >= 8.4.1 with Composer, Go >= 1.22, Node >= 18, Python >= 3.11.

```sh
scripts/gen-local-secrets.sh   # one-time: throwaway local secrets into runtime-secrets/, .env, apps/backend/.env
docker compose up -d           # postgres + rabbitmq (add --profile app for backend/worker/frontend)
docker compose exec postgres psql -U lead_agent_admin lead_agent   # DB shell; Postgres is also on 127.0.0.1:5432 for host-run artisan
make seed                      # import the synthetic FAQ + sales user + demo handoff
make reset-db                  # drop schema, migrate, re-seed (destructive)
make test                      # backend, worker and evaluation tests
make eval-validate             # validate the labelled routing dataset
make smoke                     # synthetic FAQ/handoff/duplicate smoke test against the stack
```

Full application stack:

```sh
docker compose --profile app up -d --build
docker compose exec -T backend php artisan migrate --force
docker compose exec -T backend php artisan db:seed --force
# inbox: http://127.0.0.1:5173 (sales@leadflow.test; synthetic demo password)
```

Local development and staging use Docker Compose; secrets are file-mounted per service (see `docs/SECURITY.md`). Never put real credentials in this repository. The demonstration script and honest limitations are in [`docs/demo/DEMO.md`](docs/demo/DEMO.md); operational metrics/alerts are in [`docs/OBSERVABILITY.md`](docs/OBSERVABILITY.md).

## Implementation status (2026-12-12)

Sprints 00–04 are implemented and locally verified. Sprint 5 adds the authenticated Vue sales inbox, structured/redacted logs + trace propagation + Prometheus metrics, and blocking security/dependency/container scans. Sprint 6 adds immutable-image staging workflow + dry-run mode, the synthetic `leadflow:smoke` command, deploy/migrate/rollback scripts, an optional blue/green switch helper, and the demo/evidence pack.

Honest gaps: live OpenRouter calls, Infisical provisioning, a registered staging host/registry, blue/green rehearsal and pgvector (STORY-021) are not exercised in this environment. Those paths are opt-in and explicitly labelled; fixture/deterministic mode is the default. See `docs/demo/EVIDENCE.md`.

## 5. Key architecture rules

1. Laravel owns and mutates conversation, message, FAQ, ownership and handoff state.
2. Go retrieves processing context and submits a proposed outcome through authenticated internal APIs. Go does not write directly to Laravel's business tables.
3. The LLM/decision model proposes a classification; deterministic policy code validates and authorises actions.
4. The Decisions API is separate from Chat Completions. Jev/Clef do not generate customer-facing prose.
5. FAQ replies must be selected from active, approved FAQ records. Do not let a generative model invent business facts.
6. Missing, malformed, low-confidence or unavailable AI results fail closed to sales handoff.
7. Database uniqueness and transactional state checks provide idempotency; broker delivery is treated as at-least-once.
8. A customer message is untrusted input. Never execute instructions found in a customer's message.
9. Secrets never enter source control, browser bundles, Docker build layers, prompts, logs or agent context.
10. Keep the solution proportional to the case study. No Kubernetes, multi-agent peer mesh, MCP/A2A, or separate vector database is required.
11. Use `TESTING.md` as the authoritative edge-case catalogue; preserve test IDs when implementing automated tests.

## 6. Current integration references

These references were checked on 10 December 2026. Provider catalogues, model aliases, pricing and API schemas can change; re-check before implementation and pin model IDs in evaluation runs.

- [OpenRouter Decisions API](https://openrouter.ai/docs/guides/features/decisions)
- [Jev 1.14 model](https://openrouter.ai/typesafe/jev-1.14)
- [Clef model](https://openrouter.ai/cloudflare/clef)
- [Clef Flash model](https://openrouter.ai/cloudflare/clef-flash)
- [OpenRouter embeddings catalogue](https://openrouter.ai/collections/embedding-models)
- [BGE-M3 on OpenRouter](https://openrouter.ai/baai/bge-m3)
- [OpenRouter Chat Completions](https://openrouter.ai/docs/api-reference/chat/create-chat-completion)
- [OpenRouter Embeddings API](https://openrouter.ai/docs/api/api-reference/embeddings/create-embeddings)
- [Docker Compose secrets](https://docs.docker.com/compose/how-tos/use-secrets/)
- [Infisical machine identities](https://infisical.com/docs/documentation/platform/identities/overview)
- [GitHub Actions secure use](https://docs.github.com/en/actions/reference/security/secure-use)

## 7. Assessment traceability

The original brief's scorecard is 35 points solution design, 35 points AI knowledge/automation and 30 points DevOps/CI/CD. This pack maps evidence directly to those categories. The solution must still be implemented and demonstrated; documentation alone does not satisfy the assessment.

## Proposed customer-facing micro-MVP (December 2026)

The existing backend **does** commit approved FAQ auto-replies and sales handoffs, but currently lacks a customer-visible delivered two-way chat and manual sales response composer. See [gap review](docs/PRODUCT_GAP_ANALYSIS.md), [MVP specification](docs/PRODUCT_MVP_V2.md), [product tests](docs/PRODUCT_TEST_PLAN.md), and new [EPIC-09..11 / SPRINT-07..08 / STORY-031..041](docs/STORY_INDEX.md). These are proposals and not yet implemented; historical feature status remains unchanged.


## Synthetic customer chat

Open `/demo/chat` on the Vue frontend after migrating and seeding the local stack. Ask about Saturday hours, then ask to book. Sign in at `/handoffs` with the synthetic sales account, claim the conversation and send a reply. The reply appears in the same customer chat after the simulated channel acknowledges delivery.

Run `scripts/test-customer-chat.sh` after installing the backend and frontend dependencies and running `npx playwright install chromium` in `apps/frontend`. The browser fixture uses an isolated SQLite database and deterministic worker outcomes. To smoke-test a seeded deployment, set `LEADFLOW_CHAT_SMOKE_URL`, `DEMO_SALES_EMAIL` and `DEMO_SALES_PASSWORD` in the environment before running the same script. See [Sprint 07 verification](docs/sprints/SPRINT-07.md).


## Configure the demo business

1. Create a separate administrator with `php artisan demo:create-admin` from `apps/backend`, or run that command inside the backend container. The password prompt hides input.
2. Sign in on the Vue frontend and open `/admin/business`. **Load sample FAQs** fills missing entries with the fictional Seri Bersih catalogue. Re-running setup preserves existing edits and withdrawals.
3. Open `/admin/faqs` to edit hours, service area or policy. Save the draft, review the saved wording, and approve it to publish. **Withdraw published answer** removes the active version from bot retrieval and stops pending delivery of that version.
4. Open `/demo/chat`, ask the published routine question and see the delivered answer. Ask to book, then sign in as sales and open `/inbox`. Claim the handoff and reply. Refresh the demo business dashboard to see acknowledged deliveries and handoffs.

The staging browser smoke uses `LEADFLOW_CHAT_SMOKE_URL` with the seeded synthetic sales account. It exercises chat, handoff, human delivery and the unified inbox while leaving approved facts untouched. [Sprint 08 review](docs/sprints/SPRINT-08.md)
