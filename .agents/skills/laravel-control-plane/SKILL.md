---
name: laravel-control-plane
description: Implement the Laravel business/control plane: simulated webhook, conversation/message persistence, FAQ lifecycle, ownership transitions, internal APIs, transactional action commits, audit trail and admin surface. Use for Laravel domain and API changes. Not for the Go worker runtime or broker delivery mechanics except their Laravel integration points.
---

# Laravel Control Plane Skill

## Ownership boundary

Laravel is the source of truth for conversations, messages, FAQ, conversation owner/status, sales handoffs, outbound message records and audit events. Go submits proposed actions through authenticated internal APIs. Do not let the Go worker directly write these domain tables.

## Domain model

Core entities:

- Conversation (`OPEN`, `SALES_OWNED`, `CLOSED`; owner `BOT` or `SALES`; integer `version`).
- Inbound event (unique provider event ID, payload hash, receive/process state).
- Message (inbound/outbound, direction, source event, body, timestamp).
- FAQ entry (approved answer, active state, version, language and category).
- Agent decision (typed answer JSON, model/provider/schema metadata, usage, cost and latency).
- Sales handoff (unique trigger event, reason, summary, history link/snapshot and next action).
- Outbox event and audit event.

## Required practices

- Inspect current Laravel version and repository conventions first; do not assume a framework version from this document.
- Keep controllers thin; use Form Requests, policies, actions/services and typed DTOs where suitable.
- Validate public and internal request schemas. Internal endpoints require service authentication and authorization.
- Use transactions for inbound persistence + outbox insertion and for final action/ownership changes.
- Enforce uniqueness with database constraints, not only application pre-checks.
- Use row locks or compare-and-swap versioning for ownership/action commits.
- Perform no external LLM/network call inside a database transaction.
- Avoid side effects in model observers unless explicitly documented; use outbox events for external work.
- Use backward-compatible migrations for rolling releases.
- Escape/render customer text safely in the admin UI.

## Inbound webhook

Validate content type, payload size, timestamp and signature/HMAC when present. Insert the inbound event with a unique provider event ID. On duplicate key, return the existing accepted state rather than creating a new message/outbox event. Persist the message and outbox row in the same transaction. Respond quickly with `202 Accepted` after commit.

## Ownership and action commit

For `POST /internal/v1/conversations/{id}/actions`:

1. Authenticate worker service identity.
2. Validate event belongs to conversation.
3. Start transaction and lock the conversation row.
4. Check idempotency key / existing action.
5. Check expected version and current state/owner.
6. Reject stale or sales-owned action.
7. Insert outbound reply or handoff with unique source/action idempotency key.
8. For handoff, set owner `SALES`, status `SALES_OWNED`, increment version.
9. Insert audit and any outbox records.
10. Commit and return durable result.

A replay returns the prior committed result. It must not send a second message.

## FAQ behavior

Only active and approved FAQ records are eligible. Search is scoped by business and language where relevant. The exact approved answer is the canonical text. A nearest vector result does not automatically qualify as sufficient evidence.

## Tests

Feature tests cover duplicate webhook, signature rejection, state transitions, unauthorized internal request, stale version, two concurrent actions, duplicate action commit, FAQ active/version filtering, and no bot response after sales ownership. Use PostgreSQL in integration tests for behavior that depends on unique constraints, JSONB or row locks.
