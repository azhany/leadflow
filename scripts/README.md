# scripts — operational automation

Shell entrypoints used by CI, deployments and local development. All scripts use `set -Eeuo pipefail`, validate arguments, never print secrets, and exit non-zero on failure.

- `ci.sh` — local equivalent of the static/tests gates (wraps `make ci` and the frontend build).
- `gen-local-secrets.sh` — generate throwaway local secret files (gitignored).
- `postgres-init-dev.sh` — create the local Postgres app role from file secrets.
- `reset-dev-schema.sql` — destructive local reset helper used by `make reset-db`.
- `deploy-staging.sh` — deploy a pinned immutable SHA/digest to staging, run expand-only migrations, wait for readiness, run smoke, preserve the previous manifest and auto-rollback on failure. `--dry-run` prints the plan.
- `migrate-staging.sh` — run `php artisan migrate --force --isolated` in the staged backend; none of the reviewed migrations are destructive.
- `smoke-test.sh` — readiness + synthetic `leadflow:smoke` (FAQ reply, booking handoff, duplicate replay, sales-owned silence); writes `artifacts/deployments/smoke-*.log`.
- `rollback.sh` — restore the previous image tag/host from `artifacts/deployments/previous.env`, verify readiness and smoke. Image-only; migrations are expand/contract.
- `blue-green-switch.sh` — optional guarded slot/upstream switch helper (STORY-029, dry-run supported; no zero-downtime claim without rehearsal).

Environment guards: `DEPLOY_ENV=staging` is required for real deploy/migrate/rollback operations; mutable `latest` tags are rejected. Secret values are read from read-only mounted files and never echoed.
