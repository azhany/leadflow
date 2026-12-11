# Product Brief — Lead Reply and Sales Handoff

## Problem

A small business receives more inbound messages from paid advertisements than its sales team can answer promptly. Routine enquiries consume sales capacity, while booking requests, custom quotations and uncertain questions need human attention.

## Product goal

Build a reliable, demonstrable automation that answers routine questions only from approved FAQ information and transfers human-required conversations to sales with enough context for a useful follow-up.

## Primary actor

- **Customer/lead:** sends messages through a simulated messaging channel.
- **Sales representative:** receives handoffs, reviews context and takes ownership.
- **Business administrator:** maintains approved FAQ information and monitors the workflow.
- **Developer/operator:** deploys, evaluates and troubleshoots the system.

## Core outcomes

1. Correct automatic response for supported FAQ questions.
2. Sales handoff for booking, custom quote, human request, complaint, unsupported question, uncertainty or AI decision failure.
3. Handoff contains conversation history, summary, reason and suggested next action.
4. Sales ownership pauses all automated customer replies.
5. Duplicate event delivery and worker crashes do not create duplicate customer-visible effects.
6. Model and retrieval quality can be evaluated from synthetic labelled data.
7. Pull requests run checks; main deploys to a test/staging environment; smoke test and rollback are evidenced.

## Product principles

- Approved information only; no invented business facts.
- Human ownership overrides automation.
- Deterministic policy is authoritative; model decisions are advisory.
- Store messages and state before asynchronous inference.
- Fail closed to sales when confidence, evidence or provider availability is insufficient.
- Keep the solution proportional to the two-page case-study brief.

## Scope

### Included

Simulated webhook, conversation timeline, FAQ management/seeding, decision-model integration, optional hybrid retrieval, sales handoff, event broker/worker, evaluation harness, observability, secrets management, staging CI/CD and live demo.

### Excluded

Real messaging provider integration, real customer PII, payment processing, booking calendar, CRM integration, autonomous discount approval, autonomous booking confirmation, Kubernetes, peer-to-peer agent mesh and model training.

## Success measures

- All required end-to-end scenarios pass.
- No unsupported FAQ answer is sent in the golden test set.
- Handoff and ownership transitions are correct under replay and concurrency tests.
- Evaluation reports model IDs, dataset version, classification metrics, retrieval metrics when enabled, latency and cost metadata.
- Staging smoke test succeeds from a pinned image; rollback path has been rehearsed.

## Constraints and assumptions

- All business names, leads, messages and FAQ records are synthetic.
- Laravel is the authoritative business/control plane.
- Go performs asynchronous agent orchestration and submits actions through Laravel APIs.
- Python is used for evaluation initially, not as a mandatory production service.
- OpenRouter is the provider gateway for decision, generation and embedding APIs. Actual model availability, IDs, pricing and provider policies must be rechecked before a benchmark run.
- PostgreSQL is the primary database; pgvector is optional and feature-flagged.
- RabbitMQ is selected to demonstrate asynchronous processing, retries and DLQ; the outbox and database idempotency are required.
