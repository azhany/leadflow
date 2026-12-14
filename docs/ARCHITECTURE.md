# Architecture

## 1. Architecture style

Use a **modular control plane plus asynchronous agent runtime**:

- Laravel is the control plane and system of record.
- Go is the bounded execution/orchestration runtime.
- RabbitMQ transports asynchronous work.
- PostgreSQL stores authoritative business state and the transactional outbox.
- OpenRouter exposes separate decision, generation and embedding capabilities.
- Python is initially an offline evaluation harness.

This is a hierarchical orchestration pattern, not a peer-to-peer multi-agent network. One workflow orchestrator invokes bounded capabilities and deterministic policy code. The model never owns business state.

## 2. System context

```mermaid
flowchart LR
    Lead[ Synthetic Lead ] --> Channel[ Simulated Messaging Channel ]
    Channel --> API[ Laravel Webhook / Control Plane ]
    API --> DB[(PostgreSQL)]
    API --> UI[ Vue Sales Inbox / FAQ Admin ]
    DB --> Outbox[ Transactional Outbox ]
    Outbox --> Broker[(RabbitMQ)]
    Broker --> Worker[ Go Agent Runtime ]
    Worker --> ORD[ OpenRouter Decisions API ]
    Worker --> ORC[ OpenRouter Chat Completions ]
    Worker --> ORE[ OpenRouter Embeddings ]
    Worker --> Internal[ Laravel Internal API ]
    Internal --> DB
    Eval[ Python Evaluation Harness ] --> ORD
    Eval --> ORC
    Eval --> ORE
```

## 3. Component responsibilities

### Laravel control plane

- Receives simulated webhook events, validates them and persists them.
- Owns conversations, inbound messages, approved FAQs, status/owner, handoffs and outbound message records.
- Creates outbox events in the same transaction as inbound event/message persistence.
- Publishes outbox events to RabbitMQ (publisher-confirm aware).
- Exposes authenticated internal context, FAQ-search and action-commit endpoints to Go.
- Rechecks current conversation version and ownership atomically before committing an action.
- Provides a minimal Vue sales inbox (session-authenticated list/detail, claim/close) for messages, status, decision metadata and handoffs.
- Exposes Prometheus text metrics and structured JSON logs with trace correlation; see `docs/OBSERVABILITY.md`.

### Go agent runtime

- Consumes RabbitMQ events with manual acknowledgement and bounded prefetch.
- Retrieves current context via Laravel internal API.
- Runs policy pre-checks and OpenRouter Decisions API adapter.
- Calls FAQ retrieval through Laravel; optionally sends query embeddings to the FAQ search endpoint.
- Calls a generative model only when a natural-language sales summary is useful.
- Validates all provider outputs and constructs a proposed action.
- Commits the action through Laravel; acknowledges the broker event only after durable outcome.
- Exposes liveness/readiness and `/metrics`, emits redacted structured telemetry, and propagates `trace_id`/`traceparent` to Laravel.

### PostgreSQL

- System of record for all business state.
- Stores inbox/outbox, conversations/messages, FAQ records, embedding metadata, decisions, handoffs, audit events and outbound actions.
- Uses unique constraints, foreign keys, check constraints and row locks/version checks to enforce invariants.

### RabbitMQ

- Decouples webhook latency from AI/provider latency.
- Uses durable queue, persistent messages, publisher confirms, manual consumer acknowledgements, prefetch, bounded retries and dead-letter handling.
- Does not replace idempotency or database state checks.

### OpenRouter

| Purpose | Endpoint | Models |
|---|---|---|
| System One decisions | `/api/alpha/decisions` | `typesafe/jev-1.14`, `cloudflare/clef-flash`, optional `cloudflare/clef` |
| Generative summary | `/api/v1/chat/completions` | A pinned free/low-cost chat model evaluated for summary quality |
| Embeddings | `/api/v1/embeddings` | `baai/bge-m3` baseline; compare other current catalogue options |

### Python evaluation harness

- Holds synthetic JSONL datasets and expected labels.
- Calls model endpoints only in opt-in live benchmark mode.
- Computes classification, retrieval, latency and cost metrics.
- Saves versioned report artifacts; must not write application business state.

## 4. Processing sequence

```mermaid
sequenceDiagram
    autonumber
    participant Lead
    participant Sim as Simulated Channel
    participant L as Laravel
    participant DB as PostgreSQL
    participant Pub as Outbox Publisher
    participant MQ as RabbitMQ
    participant G as Go Worker
    participant OR as OpenRouter

    Lead->>Sim: Send message
    Sim->>L: POST simulated webhook + event ID
    L->>DB: Transaction: inbound event + message + outbox
    DB-->>L: Commit
    L-->>Sim: 202 Accepted
    Pub->>DB: Read unpublished outbox rows
    Pub->>MQ: Publish persistent event + confirm
    Pub->>DB: Mark published
    MQ->>G: Deliver event (manual ack)
    G->>L: GET processing context (status/version/history)
    L->>DB: Read authoritative context
    DB-->>L: Context
    L-->>G: Context
    alt Conversation is sales-owned or closed
        G->>L: Commit ignored/recorded result (idempotent)
    else Conversation is bot-owned
        G->>OR: Decisions API typed classification
        OR-->>G: Typed answer + probabilities + usage
        alt FAQ query
            G->>OR: Embeddings API (if vector mode enabled)
            OR-->>G: Query vector
            G->>L: Search approved FAQ candidates
            L-->>G: FAQ evidence and scores
        else Human required / uncertain / provider failure
            G->>OR: Chat completion for concise summary (optional)
            OR-->>G: Summary or failure
        end
        G->>L: POST proposed action + source event + expected version
        L->>DB: Lock conversation, re-check ownership/version, insert unique action and transition
        DB-->>L: Commit or return prior idempotent result
        L-->>G: Durable action result
    end
    G->>MQ: ACK only after durable result
```

## 5. Ownership and concurrency

The conversation state is authoritative only in Laravel/PostgreSQL. The Go worker works on an observed snapshot and must submit `expected_conversation_version`. The action endpoint uses a transaction/row lock (or equivalent compare-and-swap) to reject stale work. Two workers processing two different events for one conversation cannot both commit bot replies after sales ownership has been acquired.

A duplicate RabbitMQ delivery can still happen. The application action endpoint returns the already committed result for a repeated idempotency key. This is the intended effective-once business behaviour built on at-least-once transport.

## 6. Why no direct Go database writes?

Allowing both Laravel and Go to mutate the same domain tables creates dual ownership, duplicated domain rules and hard-to-debug races. Laravel owns business mutations; Go owns AI orchestration. The internal API is a deliberate boundary. If the project later moves to a Go-owned domain service, migrate ownership explicitly rather than letting both services write arbitrarily.

## 7. Retrieval architecture

First release: PostgreSQL full-text search and direct FAQ lookup. Optional RAG path: OpenRouter embedding call → `pgvector` candidate search → full-text candidates → candidate fusion → answerability/evidence check → exact approved answer. No separate Qdrant service is necessary for this dataset.

## 8. Scaling model

Scale the Go worker horizontally by adding replicas. Bound concurrency per replica and global provider calls through a shared rate limit or broker prefetch strategy. Scale Laravel web and queue publisher independently as needed. PostgreSQL remains the authority; monitor connection pools and queue age. Do not claim unlimited linear scaling: model provider quota, database throughput and external API latency are bottlenecks.

## 9. Observability

Propagate `trace_id`, `event_id`, `conversation_id`, `message_id` and `worker_attempt` through logs and trace spans. Record decision model, provider, response model version, decision schema version, generation model, embedding model, latency, retries and token/cost usage. Redact secrets and PII. Do not log hidden chain-of-thought.

## Proposed customer-facing message delivery extension

The existing Laravel action commit creates `outbound_messages`. Add durable dispatch + idempotent simulated adapter, delivery receipt/status, a scoped customer timeline and sales human reply API. Continue to route all mutations through Laravel; Go only proposes; recheck bot ownership immediately before delayed dispatch. See [MVP v2 architecture](PRODUCT_MVP_V2.md). No real channel or tunnel service is needed.


## Synthetic customer chat

Laravel issues an expiring token scoped to one demo conversation and authenticates it by digest. Browser messages use the same atomic inbound event, message and RabbitMQ outbox writes as webhook ingestion. The worker sees chat context ordered through the triggering message even if later messages are already queued.

The publisher process also dispatches synthetic outbound actions. Each web-chat action creates a durable pending delivery row. The dispatcher revalidates conversation ownership and FAQ evidence under the conversation lock. A simulated acknowledgement and its visible outbound message commit together. Delivery retries use the same outbound ID. Timeline positions are allocated while holding the conversation lock so cursor polling follows publication order, including when acknowledgements arrive out of sequence.

Sales can reply once they claim a sales-owned web-chat conversation. The sales session and its CSRF token authorize the request, and the final transaction checks the claim, expected version and replay key.


## Approved facts and operator views

The administrator uses the same session and CSRF middleware as the sales workspace with a separate role check. The FAQ row stores proposed wording and an editorial revision alongside the active record. Draft changes do not affect retrieval. Publish and withdrawal hold the FAQ row lock, increment its evidence version and write an audit event. Chat dispatch checks the same version before acknowledging a reply.

The unified inbox reads Laravel conversations with cursor pagination and joins the simulated receipts to show delivery failures. Demo setup reuses the fixture importer in a mode that inserts missing entries only. The dashboard derives delivery totals from receipts and handoff records.
