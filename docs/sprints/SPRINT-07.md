# SPRINT-07 — Customer-to-Bot-to-Sales Vertical Slice
**Status:** PLANNED · **Stories:** STORY-031–036

## Sequence
1. STORY-032 customer session/ingestion contract.
2. STORY-031 Vue chat experience.
3. STORY-033 durable outbound simulated delivery.
4. STORY-034 ordered customer-visible timeline.
5. STORY-035 authenticated sales manual reply.
6. STORY-036 integration tests and complete demo.

## Exit
From clean seeded environment: customer sends FAQ → receives **delivered** approved answer → asks to book → handoff created → staff claims/replies → customer sees human response. Outbound retry, duplicate, stale bot dispatch, security and crash tests pass. Use `CHAT-001..017`, `CHAT-019`, `CHAT-021..025` and old regressions.
