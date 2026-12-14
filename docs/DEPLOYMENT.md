# CI/CD and Deployment Plan

## 1. Required assessment path

The supplied brief requires automated checks on pull requests, deployment to a test environment after checks pass on `main`, a post-deployment smoke test and rollback description. A pipeline-managed local test environment is acceptable. Blue/green production deployment is an additional engineering demonstration, not a mandatory requirement.

## 2. Environments

| Environment | Purpose | Credentials/data |
|---|---|---|
| Local | Developer implementation and offline tests | Local throwaway secrets; synthetic data |
| CI | Unit/integration/evaluation checks | Stub AI providers by default; no production keys |
| Staging | Live workflow and demo | Separate staging API key and synthetic data |
| Production-like blue/green (optional) | Demonstrate traffic switching and rollback | Separate credentials; synthetic data only |

## 3. PR pipeline

Suggested stages:

1. Checkout and dependency cache.
2. Formatting and static analysis (PHP formatter/analyser, `gofmt`, `go vet`, Go tests, Python lint/type checks).
3. Laravel unit/feature tests using PostgreSQL service container.
4. Go unit tests and race-sensitive package tests.
5. Contract/integration tests with RabbitMQ and fake AI providers.
6. Python evaluation sanity test against a small offline fixture set.
7. Migration checks and schema validation.
8. Secret scan (Gitleaks), dependency scan and container build/scan.
9. Build immutable images tagged with commit SHA; publish to registry only from trusted branch workflow.

Do not call free/cheap external model APIs on every PR. Live-provider tests belong in a separate manual or scheduled evaluation job using synthetic data and strict rate/cost limits.

## 4. `main` staging deployment

1. Build or promote immutable images tagged by commit SHA; do not deploy `latest`.
2. Authenticate to the host/secret manager using short-lived identity where possible.
3. Retrieve staging-only secrets from Infisical (or use tightly scoped GitHub Environment secrets as a fallback).
4. Pull images and verify signatures/digests where available.
5. Run backward-compatible database migrations.
6. Start/update Laravel, Go worker, RabbitMQ and other required services.
7. Wait for readiness checks.
8. Run smoke tests against the deployed environment.
9. Publish deployment status and retain prior image digests for rollback.

## 5. Shell scripts and workflow YAML

Use workflow YAML for orchestration, concurrency, permissions, approvals, artifact passing and job dependencies. Put reusable and reviewable operations in scripts under `scripts/`.

Implemented scripts:

- `scripts/deploy-staging.sh` — validates an immutable SHA/digest tag, refuses `latest`, runs expand-only migrations, pulls pinned images, waits for readiness, runs smoke, preserves the previous manifest and auto-rolls back on failure. `--dry-run` prints the plan.
- `scripts/migrate-staging.sh` — `php artisan migrate --force --isolated` in the backend container; forward-compatible only.
- `scripts/smoke-test.sh` — readiness + `php artisan leadflow:smoke` inside the backend container; writes `artifacts/deployments/smoke-*.log`.
- `scripts/rollback.sh` — restores the previous image tag from `artifacts/deployments/previous.env`, waits for readiness, runs smoke; never reverses destructive migrations.
- `scripts/blue-green-switch.sh` — optional slot/upstream switch helper (see §7); no zero-downtime claim without rehearsal.
- `scripts/ci.sh` — local equivalent of the static/test checks (when present).

Every script uses `set -Eeuo pipefail`, validates arguments, uses a `DEPLOY_ENV=staging` guard, avoids printing secrets, and is safe to rerun. Deployment images are built by `.github/workflows/deploy-staging.yml` with GitHub Actions provenance and SBOM labels.

### Staging workflow

`deploy-staging.yml` runs after the `CI` workflow succeeds on `main` (or by manual `workflow_dispatch`). It:

1. resolves the commit SHA as the immutable image tag;
2. builds/pushes `leadflow-backend`, `leadflow-worker`, `leadflow-frontend` to GHCR;
3. only runs the deploy job when `vars.STAGING_ENABLED == 'true'`, protected by the `staging` GitHub Environment;
4. authenticates over SSH, checks out the same SHA on the host, and runs `scripts/deploy-staging.sh --image-tag <sha>`;
5. uploads the smoke log as an artifact.

Until a registry and staging host are provided, use the manual dry-run: `IMAGE_TAG=<sha> scripts/deploy-staging.sh --dry-run`. No live staging URL is claimed.

## 6. Smoke test

The post-deployment smoke test should:

1. Call readiness endpoint.
2. Submit a synthetic routine FAQ enquiry with unique test event ID.
3. Poll/read the conversation until an approved FAQ reply is recorded or timeout.
4. Submit a booking follow-up and verify sales ownership and handoff context.
5. Replay the same event ID and verify no duplicate outbound message/handoff.
6. Optionally inject a fake provider failure using a test-only provider mode and verify handoff.
7. Verify no automatic reply after sales ownership.

Smoke tests must clean up their own synthetic records or use a dedicated test tenant/business fixture.

## 7. Blue/green production-style extension

For a single-host demonstration, two application slots can be represented by separate Compose project/service sets (blue and green) behind Caddy/Nginx. Deploy the new immutable image into the inactive slot, run readiness/smoke tests, then change the proxy upstream. Keep the old slot available during the observation window. A failed smoke test must leave traffic on the old slot.

The repository ships `deploy/nginx/leadflow-upstream.conf` and `scripts/blue-green-switch.sh --target blue|green` to render the active upstream and optionally reload a proxy container. This is a switch helper, not a completed blue/green rehearsal: no zero-downtime claim is made until both slots, proxy switching and the observation window are exercised in a real environment. The mandatory assessment path is the staging deployment + smoke + rollback above.

Blue/green is only safe when:

- Database migrations are backward-compatible across both app versions.
- Queue event schemas are versioned and old/new workers can safely coexist or are drained in a controlled order.
- Both slots use the same authoritative database without conflicting schema assumptions.
- Background side effects are idempotent and not executed twice merely because both slots are alive.
- Secrets/configuration are compatible with both versions during the switch.

## 8. Expand/contract migrations

Do not remove or rename a column in the same release that stops using it if the old slot/worker may still run.

1. Expand: add new nullable column/table/index.
2. Deploy code that can read old and new structures.
3. Backfill data.
4. Switch writes/reads to new structure.
5. Observe and verify.
6. Contract: remove old schema in a later release after old app/worker versions are gone.

## 9. Rollback

- Restore the previous immutable app/worker image digest and prior proxy target.
- Do not blindly reverse a destructive database migration; prefer forward-compatible schema and a corrective migration.
- Preserve failed deployment logs and trace IDs.
- Verify Laravel readiness, worker consumption, queue age and synthetic FAQ/handoff smoke tests.
- If the queue contains events with a new incompatible payload, pause consumers and use a version-aware compatibility handler; never discard messages silently.

Implemented rollback:

1. `deploy-staging.sh` records the previous tag in `artifacts/deployments/previous.env` before changing anything.
2. `scripts/rollback.sh --previous-file artifacts/deployments/previous.env` restores that tag and pins it in `current.env`.
3. The script waits for `/health/ready` and runs `leadflow:smoke`; failure exits non-zero and leaves logs for investigation.
4. Run it first with `--dry-run` to validate the plan, then for real on staging.

## 10. GitHub Actions security

- Use least-privilege `permissions` per job.
- Pin third-party actions to full commit SHAs or maintain a verified workflow dependency lockfile.
- Use GitHub Environments for staging/production separation and approvals as supported by the repository plan.
- Prefer OIDC to the secret manager rather than long-lived cloud/secret-manager credentials.
- Never expose deployment secrets to untrusted fork pull requests.
- Prevent simultaneous deployments to the same environment with workflow concurrency groups.
- Keep logs free of secret values and use immutable image references.

## 11. Rollback drill acceptance

A rollback is not complete because a script exists. Rehearse it at least once in the demo environment: deploy a known-good version, deploy a deliberately failing candidate, demonstrate that traffic remains on or returns to the known-good version, then run the smoke test and capture the evidence.

Evidence belongs in `artifacts/deployments/` (smoke log + current/previous tags) and `docs/demo/EVIDENCE.md`. In this environment, the staging host is not provisioned, so the rehearsal is explicitly recorded as **pending**, not claimed as passed.


## Staged browser smoke

The staging workflow can also run the customer chat browser test after the existing deployment smoke. Configure `STAGING_CHAT_SMOKE_URL` with the HTTPS Vue frontend URL reachable by the runner, `STAGING_SMOKE_SALES_EMAIL` with the synthetic sales account, and `STAGING_SMOKE_SALES_PASSWORD` as a staging environment secret. The run checks the bot answer, booking handoff, sales reply and the customer timeline after reload. It creates synthetic conversations and leaves approved FAQ contents unchanged. The browser fixture uses the seeded Saturday hours question and expects the canonical fixture wording.

On operator-controlled hosts the same test can run through `scripts/test-customer-chat.sh` with `LEADFLOW_CHAT_SMOKE_URL`, `DEMO_SALES_EMAIL` and `DEMO_SALES_PASSWORD` already set in the environment. Keep test data synthetic. [Sprint 08 review](sprints/SPRINT-08.md)
