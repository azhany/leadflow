# Test Suite Layout (Target Implementation)

This engineering pack is specification and fixture material. The application source code does not exist in this pack yet, so the paths below describe where executable tests should live when the application is scaffolded.

```text
apps/
  backend/
    tests/
      Unit/                 # policies, idempotency keys, state transition rules
      Feature/
        Webhooks/           # signature, validation, deduplication, outbox atomicity
        Conversations/      # ownership, stale versions, handoffs
        InternalApi/        # worker authentication and action commits
        Security/           # authorisation, output escaping, redaction
  worker/
    internal/
      policy/*_test.go      # table-driven route and precedence tests
      decisions/*_test.go   # Jev/Clef adapter contract tests
      generation/*_test.go # summary validation and deterministic fallback
      retrieval/*_test.go  # result filtering and evidence gates
      messaging/*_test.go  # retry, ACK/NACK, DLQ and worker lifecycle
      orchestration/*_test.go # duplicate delivery and concurrency tests
  evaluation/
    tests/                  # fixture schema, metrics and report tests

testdata/
  faq-fixture.json
  lead-routing-cases.jsonl
  lead-routing-case.schema.json
```

## Rules

- Keep provider calls behind interfaces and inject fakes in unit/integration tests.
- Never make the default test suite depend on OpenRouter availability, live model aliases or paid credits.
- Use a real local PostgreSQL and RabbitMQ for integration tests of transactions, constraints, outbox publishing and acknowledgements.
- Keep test IDs from `TESTING.md` in test names, descriptions or test metadata.
- Use isolated databases/tenants and deterministic synthetic identifiers.
- Use testcontainers or Docker Compose for infrastructure dependencies where practical; do not mock database locking/idempotency behaviour that must be proven against PostgreSQL.
- Mark live-model, load, chaos and destructive deployment tests as separate opt-in suites.
- Clean up temporary conversations, broker queues, generated reports and synthetic credentials after each run.
- Do not add real API keys or use production data in fixtures.

## Test command convention

As implementation begins, create a root `Makefile` (or equivalent task runner) exposing consistent targets such as:

```bash
make test-unit
make test-integration
make test-contract
make test-evaluation
make test-e2e
make test-security
make test-all
```

CI should invoke the same targets developers use locally. `make test-all` must exclude opt-in live-provider and destructive production deployment tests.
