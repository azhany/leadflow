# ADR-0001: Laravel Control Plane + Go Agent Runtime + Python Evaluation

- **Status:** Accepted
- **Date:** 2026-12-10

## Context

The project needs a conventional business application (webhook, admin, conversations, FAQ and ownership) and an asynchronous agent execution loop with concurrent model API calls. It also needs measurable AI evaluation.

## Decision

Use Laravel as the authoritative business control plane, Go as the asynchronous worker/orchestrator, Vue 3 for the UI and Python for offline evaluation. Do not run a separate Python production inference service in the first version.

## Consequences

- Responsibilities and state ownership remain explicit.
- Go can process asynchronous work with bounded concurrency and context cancellation.
- Laravel keeps mature business CRUD/auth/migration capability.
- Python provides evaluation ecosystem benefits without a third production runtime.
- Internal service contracts and deployment complexity increase compared with Laravel-only.
- Go must not write directly to Laravel-owned domain tables.

## Alternatives considered

- Laravel-only: simpler and faster; viable minimum case-study implementation but less explicit runtime separation.
- Go-only: clean backend runtime but unnecessary effort for administrative/domain CRUD.
- Python-only: strong AI ecosystem, but no custom inference/training is required for API-based orchestration.
