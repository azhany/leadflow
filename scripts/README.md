# scripts — operational automation

Shell entrypoints used by CI, deployments and local development. All scripts use `set -Eeuo pipefail`, validate arguments, never print secrets, and exit non-zero on failure.

- `ci.sh` — run the same checks as CI locally (lint, tests, schema validation)
- `deploy-staging.sh` — deploy pinned images to staging, run migrations and readiness checks
- `smoke-test.sh` — post-deployment synthetic smoke test (FAQ reply, booking handoff, duplicate replay)
- `rollback.sh` — restore the previous immutable image digest and verify health

CI YAML orchestrates; scripts hold the logic so they are reusable locally.
