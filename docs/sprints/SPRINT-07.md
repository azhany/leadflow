# SPRINT-07 — Customer-to-Bot-to-Sales Vertical Slice
**Status:** IN PROGRESS · **Stories:** STORY-031–036

## Sequence
1. STORY-032 customer session/ingestion contract (DONE).
2. STORY-031 Vue chat experience.
3. STORY-033 durable outbound simulated delivery.
4. STORY-034 ordered customer-visible timeline.
5. STORY-035 authenticated sales manual reply.
6. STORY-036 integration tests and complete demo.

## Exit
From clean seeded environment: customer sends FAQ → receives **delivered** approved answer → asks to book → handoff created → staff claims/replies → customer sees human response. Outbound retry, duplicate, stale bot dispatch, security and crash tests pass. Use `CHAT-001..017`, `CHAT-019`, `CHAT-021..025` and old regressions.


## Review evidence

The seeded Laravel feature tests exercise session creation, Saturday FAQ acknowledgement, booking handoff, claim, manual reply, customer timeline and replay. The browser suite is configured in CI. Staging verification uses the deployed stack with a synthetic sales account.

- `php artisan test --filter='CustomerJourneyTest|CustomerSessionTest|SimulatedDeliveryTest'` passed 12 tests with 141 assertions.
- `scripts/test-customer-chat.sh` seeded a clean SQLite database, but could not start its HTTP server in the workspace. A separate Chromium launch also failed due to restricted socket operations.
- `php artisan test` passed 126 tests with 599 assertions. Pint, PHPStan in debug mode, Vue lint, type-check, build and contract validation also passed.
- `go vet ./...` passed. A fresh `go test -race -count=1 ./...` was blocked in suites that bind local HTTP test servers.
- Docker socket access was denied. The deployed PostgreSQL, RabbitMQ and Go journey has no new runtime evidence.
- Sprint 08 remains planned until the Sprint 07 browser journey is demonstrated.
