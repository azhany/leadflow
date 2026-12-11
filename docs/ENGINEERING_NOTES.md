# Engineering Notes

**Purpose:** Explain the reasoning behind the solution and show how it demonstrates the competencies expected of an AI Engineer.

## 1. Source requirements versus design choices

The supplied candidate brief requires a simulated messaging channel, approved FAQ, automatic replies for supported routine questions, sales handoffs for booking/custom quotes/person requests/unsupported questions, conversation history and summary in the handoff, ownership pause after escalation, duplicate-event protection, AI-failure fallback, runnable automation, evaluation and CI/CD evidence. The brief permits any AI tool/model provider; it does not prescribe a framework, language, database, broker, embedding model or deployment platform.

Therefore, the stack and architecture in this pack are engineering recommendations, not requirements quoted from the assessment.

## 2. NCP-AAI competency mapping

| Competency | How it appears in this solution | Evidence to demonstrate |
|---|---|---|
| Agent architecture and design | Hierarchical orchestration with a central Go workflow runner, Laravel business control plane, System One decision capability and a constrained generation capability | Component diagram, event sequence, policy boundary, typed model/provider contracts |
| Agent development | Tool/API integration, typed Decisions API questions, prompt/schema versioning, bounded context and deterministic action execution | Jev/Clef adapter, OpenRouter chat adapter, fake-provider tests, tool boundary tests |
| Evaluation and tuning | Golden lead dataset, decision-model comparison, retrieval metrics, latency and cost measurements, threshold calibration | Reproducible evaluation report and benchmark configuration |
| Deployment and scaling | Containerized Laravel, Go worker, Postgres and RabbitMQ; configurable concurrency and replicas | Docker Compose, health/readiness checks, load test and deployment workflow |
| Cognition, planning and memory | State-machine-controlled workflow, System One typed decisions, concise recent context and persistent conversation history | Multi-turn test, stored decision record, state-transition audit |
| Knowledge integration and data handling | Approved FAQ store, PostgreSQL full-text search, optional embeddings/pgvector, hybrid retrieval and evidence gate | BM25 vs vector vs hybrid retrieval report; unsupported FAQ test |
| Run, monitor and maintain | Structured events, traces, queue metrics, provider health, cost/latency tracking, model/prompt version control | Trace screenshot/export, dashboard, provider-failure simulation, rollback drill |

### Deliberate restraint

ReAct, Tree of Thoughts, peer-to-peer multi-agent messaging and unrestricted tool use are not needed for this case. A small number of typed model judgments plus deterministic orchestration is more auditable. Demonstrate that you know these patterns and can justify not using them.

## 3. Model/API architecture

OpenRouter exposes three separate API paths for our responsibilities:

| Responsibility | Endpoint | Output |
|---|---|---|
| System One decision | `POST https://openrouter.ai/api/alpha/decisions` | Typed `noul`, `choice`, `score` or `box` answers with probability data |
| Generative summary | `POST https://openrouter.ai/api/v1/chat/completions` | Text or structured generation response |
| Embedding | `POST https://openrouter.ai/api/v1/embeddings` | Dense embedding vectors |

Do not send Jev or Clef to Chat Completions and expect ordinary chat text. Decision models do not produce conversational prose. The OpenRouter Decisions API documentation describes the typed question schema and model discovery via `GET /api/v1/models?output_modalities=decisions`.

### Decision-model candidates (catalogue checked 10 Dec 2026)

| Role | Model ID | Why test it |
|---|---|---|
| Baseline | `typesafe/jev-1.14` | Current Jev release listed on OpenRouter; System One classification and high-accuracy positioning |
| Low-latency alternative | `cloudflare/clef-flash` | Fast 9B Clef-family decision model listed for routing/filtering |
| Larger comparison | `cloudflare/clef` | Larger multimodal decision-model comparison; likely not needed for routine text routing |

Indicative OpenRouter input prices at the time checked: Jev 1.14 about **US$0.042 / 1M input tokens**; Clef Flash about **US$0.038 / 1M** (provider/discount dependent); Clef about **US$0.24 / 1M** (provider/discount dependent). All list zero output-token price in the current pages. Treat these as a dated snapshot, not a contract. Re-check live model and provider metadata before benchmarking or deployment.

Recommended initial run: start with `typesafe/jev-1.14` as the reproducible baseline; run `cloudflare/clef-flash` on the identical golden set. Select the default only after comparing error costs, latency and availability. Store the exact dated model returned by the API in each benchmark record.

Decision outputs are probabilistic judgments, not truth or policy authorization. Calibrate thresholds on labelled data. Missing, refused, malformed or low-confidence output must route to sales.

## 4. Generative model selection

Use an OpenRouter chat model only where natural language is actually needed, initially for a concise sales summary. Pin a concrete model ID for repeatability; do not use a dynamic free-model alias in benchmark baselines. A free model may be used for development, but availability, queueing, limits, provider data retention and model behavior may vary.

The generated summary is advisory context, not a replacement for the original message history. If generation fails, create a deterministic summary from the latest customer request and recent message snippets.

Keep customer-facing FAQ wording deterministic: retrieve an approved FAQ record and return its exact approved answer, optionally with a fixed greeting/closing template. The model must not invent prices, hours, availability or coverage.

## 5. Embeddings: include as an evaluated capability, not a hard dependency

A small FAQ (e.g. 15–30 entries) can be served by PostgreSQL full-text search plus deterministic filters. It does not require an embedding model.

However, an embedding path is useful for the assessment if you want to demonstrate RAG and multilingual paraphrase retrieval. The current OpenRouter catalogue lists `baai/bge-m3` as a multilingual 1024-dimensional embedding model at roughly US$0.01 / 1M input tokens. It is a sensible low-cost benchmark candidate for mixed Malay/English questions. The exact model and price must be rechecked at run time.

Recommended sequence:

1. Implement active FAQ lookup and PostgreSQL full-text search first.
2. Add `pgvector` with a fixed dimension for the selected embedding model.
3. Embed FAQ entries when approved or revised; embed user queries at inference time.
4. Combine full-text and vector candidates; deduplicate and rank.
5. Pass only top evidence snippets to the support/answerability check.
6. Return the stored approved FAQ answer only when evidence supports it; otherwise hand off.

Do not mix vectors produced by different embedding models or dimensions. Persist the model ID and FAQ content version with every embedding. Re-embed all active FAQ records when the embedding model changes.

## 6. Why Laravel + Go + Python (and why not all Python/PHP)?

### Laravel — business/control plane

Laravel is the best fit for the conventional business application surface: webhook receiver, authentication, administration UI/API, FAQ lifecycle, conversation ownership, transactional transitions, audit and sales inbox. It has a mature database/migration and validation ecosystem. There is no need to rewrite this domain in Go.

### Go — asynchronous agent execution runtime

Go is appropriate for long-lived queue consumers and bounded concurrent processing. It provides goroutines, contexts, cancellation, HTTP clients and straightforward container deployment. The workload is mostly orchestration and network I/O, not model training. Go is a deliberate runtime boundary, not a claim that PHP queues cannot scale.

### Python — evaluation first

Python has a strong AI/ML and evaluation ecosystem. For this project, use it for offline dataset execution, metric calculation and model benchmarking. Do not add a separate Python production service unless later requirements demand complex parsing, model inference, multimodal processing, reranking or data pipelines.

### Trade-off

Laravel-only would be the fastest minimum implementation and could meet the brief. Laravel + Go demonstrates a meaningful separation of business state from agent execution. Adding Python as an evaluation tool gives AI benchmarking capability without adding another production service. This is the chosen balance for a technically impressive but bounded case study.

## 7. Why RabbitMQ?

The webhook should acknowledge quickly; it should not hold an inbound HTTP request open while waiting for an LLM. RabbitMQ decouples event ingestion from AI processing and gives us consumer acknowledgements, bounded prefetch, retries and dead-letter queues. Use a PostgreSQL transactional outbox so a committed message is not lost if broker publication fails.

RabbitMQ is not strictly required for a tiny synchronous prototype. It is selected because asynchronous execution, retry/failure behavior and replay are central to the assessment. It must be paired with database idempotency because delivery is treated as at-least-once, not exactly-once.

## 8. Security and secret management

Use Infisical as the recommended central secret manager, with separate project environments and machine identities for CI and runtime. Prefer GitHub OIDC to authenticate CI to Infisical, avoiding a long-lived Infisical client secret in GitHub where the integration supports it. Runtime workloads receive only the credentials they need. For Docker Compose, mount secret values as read-only files. Compose file-backed secrets are host file mounts, not an encrypted secret vault; protect source files and host access.

At minimum protect: OpenRouter key, database credentials, RabbitMQ credentials, Laravel application key, internal service authentication key, webhook signing secret and deployment identity. Never expose any provider key in the Vue app or browser. Do not log raw prompts containing customer content or authorization headers.

## 9. CI/CD and release strategy

Required assessment path: PR checks → merge to `main` → build immutable images → deploy to test/staging → smoke test → report result. Shell scripts should hold repeatable deployment operations; workflow YAML should orchestrate jobs and gates.

Blue/green deployment is a production-grade extension, not a minimum requirement in the brief. If demonstrated, retain the old application slot until the new slot passes readiness and smoke checks, switch traffic, monitor, and keep the old slot available for rollback. Use expand/contract database migrations and backward-compatible queue event schemas. Do not claim full blue/green safety if database or worker compatibility is not addressed.

## 10. Scorecard evidence

| Score area | Evidence package |
|---|---|
| Solution design (35) | Architecture diagram, ownership state machine, decision table, idempotency/outbox design, example handoff record |
| AI knowledge and automation (35) | Jev vs Clef Flash benchmark, FAQ grounding test, retrieval comparison, model failure drill, prompt/schema versioning, cost/latency report |
| DevOps and CI/CD (30) | PR pipeline run, deployment run, smoke test output, secret scanning, container scan, rollback demonstration |

## 11. Explicit non-goals

- Real WhatsApp/Meta production integration.
- Multi-tenant commercial SaaS architecture.
- Kubernetes or service mesh.
- Unrestricted multi-agent autonomy.
- Model fine-tuning or self-hosted inference.
- Mandatory vector database separate from PostgreSQL.
- Cloudflare Tunnel or `cloudflared` ingress.
- Real customer PII or production secrets in the demonstration.
