# Security and Secrets Management

## 1. Security objectives

Protect provider credentials, database and broker credentials, simulated webhook authenticity, internal service endpoints, conversation data, AI prompts and deployment permissions. The assessment uses synthetic data, but the implementation should demonstrate production-aware controls.

## 2. Secrets inventory and access matrix

| Secret | Consumer | Must not be available to |
|---|---|---|
| `OPENROUTER_API_KEY` | Go worker; evaluation job only when explicitly enabled | Browser, Vue build, Laravel frontend, public API responses |
| `APP_KEY` | Laravel | Go worker, frontend, CI logs |
| PostgreSQL app credentials | Laravel; narrowly scoped Go only if a separate operational DB is later added (not in baseline) | Browser, public webhook caller |
| RabbitMQ publisher credentials | Laravel publisher | Frontend, unrelated containers |
| RabbitMQ consumer credentials | Go worker | Frontend, database container |
| Internal service credential | Go → Laravel internal API | Browser and public webhook caller |
| Webhook signing secret | Laravel webhook receiver / simulator signer | Go worker unless required for verification, browser |
| Infisical machine identity | Specific runtime or CI workload | Developer browser bundles and unrelated services |
| Deployment identity | GitHub Actions deployment job | Runtime application containers |

Use distinct values by environment (`development`, `staging`, `production`). Use different credentials for services and rotate/revoke any credential suspected of exposure.

## 3. Recommended secret-management flow

### Central management

Use Infisical as the central source of truth for project/environment secrets. Create narrowly scoped machine identities for:

- Local development (developer-controlled, not shared).
- GitHub Actions staging deployment (repository/environment bound through OIDC where configured).
- Staging runtime (read-only access to staging runtime secrets).
- Production runtime (separate, least-privilege identity; not required for the assessment demo if no production environment exists).

The machine identity receives only required project/environment/path access. Prefer short-lived workload tokens over long-lived user/service credentials. Keep Infisical authentication/bootstrap credentials separate from application provider keys.

### Runtime injection

For a single-host Docker Compose deployment, use an Infisical-supported agent/CLI or a deployment bootstrap process to render required values into protected host files (prefer tmpfs for ephemeral material where practical), then mount individual files read-only into only the containers that need them. Verify the current Infisical Agent/CLI configuration against its current documentation/skill before implementation.

Docker Compose file-backed secrets are bind-mounted files. They improve per-service access separation, but are not an encrypted vault or a substitute for host hardening. Protect the backing directory (root-owned, restrictive mode, not in repo or shared volume), control host access and back up the secret manager's recovery material appropriately.

### GitHub Actions

Prefer GitHub OIDC to authenticate the workflow to Infisical when supported by the selected machine identity configuration. Restrict the trust policy to the exact repository, branch/ref and workflow/environment claims. If OIDC is unavailable, use a narrowly scoped repository/environment secret as a fallback and rotate it. Protect production deployment jobs with GitHub Environments and reviewers. Pin third-party actions to full commit SHAs or use an audited action lockfile.

## 4. Required controls

- `.env` and all local secret files are ignored by Git; commit `.env.example` only.
- No secret in Dockerfile, `ARG`, `ENV`, frontend variables, build context or image layer.
- Do not print secret file content or entire process environments.
- Do not attach secret values to agent prompts, debugging traces or generated docs.
- Use TLS for external provider connections and secure internal traffic according to deployment topology.
- Restrict internal API and RabbitMQ/PostgreSQL network reachability to private Docker networks.
- Use per-service credentials and least-privilege DB roles.
- Validate webhook signature/HMAC, timestamp and replay window.
- Rate-limit webhooks and internal endpoints; cap body size and content types.
- Use CSP and output escaping in the Vue admin UI; treat message text as untrusted.
- Scan source for leaked secrets (e.g. Gitleaks) on PRs and default branch.
- Scan dependencies and container images; maintain SBOM/provenance if time permits.
- Redact PII from logs; use synthetic fixture data only in the assessment.
- Store only necessary conversation content and document an appropriate retention policy.

## 5. OpenRouter data handling

Use synthetic data for the case study. Pin the model and, where possible, provider routing preferences for repeatable experiments. Review the current model/provider data retention and training policy before transmitting any non-synthetic customer data. Do not assume one OpenRouter key or a low price implies uniform provider retention terms across all routed models/providers.

## 6. AI-specific threat model

| Threat | Control |
|---|---|
| Prompt injection in customer text | Treat message as untrusted data; model gets no direct mutation tools; deterministic policy validates output |
| Retrieval prompt injection | FAQ records are approved content, but still delimit as quoted evidence; retrieval cannot change instructions or policy |
| Hallucinated pricing/coverage | Return exact approved answer; unsupported/ambiguous -> sales |
| Model returns unexpected enum | Strict schema validation; fail closed |
| Provider outage | Durable human handoff; deterministic summary fallback |
| Leaked provider key | Secret manager, file injection, no frontend/logs, scanning and rotation runbook |
| Cross-customer context leak | Scope retrieval by business and conversation; test isolation; no shared unfiltered memory |
| Replay attack | Signed webhook + timestamp window + unique provider event ID |
| Forged internal action | Service authentication, private network, expected version, idempotency key and authorization |
| Excessive inference spend | Per-message token/context budget, model allowlist, rate limits, budget alerts and bounded retries |

## 7. Rotation and incident runbook

1. Revoke the exposed credential at its provider immediately.
2. Generate a replacement scoped to the same environment and least privilege.
3. Update the secret manager; redeploy/reload only dependent services.
4. Verify health and a synthetic provider smoke test.
5. Search logs/repository/artifacts for exposure paths without printing the secret.
6. Review provider usage and audit logs for unexpected activity.
7. Remove the compromised secret from history/artifacts where possible; do not assume Git history deletion invalidates the key.
8. Record incident timeline and corrective action.

## 8. Infisical provisioning convention (leadflow)

- Project `leadflow` with environments `dev`, `staging`, `prod`; secret paths per service: `/apps/backend`, `/apps/worker`, `/apps/frontend` (empty by contract), `/ci/staging`.
- Machine identities: `leadflow-dev` (developer-controlled, local only), `leadflow-ci-staging` (GitHub OIDC, restricted to repository `azhany/leadflow`, ref `main`, GitHub Environment `staging`), `leadflow-staging-runtime` (read-only on `/apps/*` in staging). Production identities are separate and are not provisioned until a production decision is made.
- Secret names match `.env.example` exactly (`APP_KEY`, `DB_PASSWORD`, `OPENROUTER_API_KEY`, `INTERNAL_SERVICE_TOKEN`, `SIMULATED_WEBHOOK_SECRET`, `RABBITMQ_PUBLISHER_PASSWORD`, `RABBITMQ_CONSUMER_PASSWORD`). Only scope/value differs per environment.
- Injection: Infisical Agent (or CLI) renders required values to host files under a root-owned `0700` directory (tmpfs where practical). `compose.yaml` mounts individual files read-only into only the services that need them, exactly as already wired for local `runtime-secrets/` (gitignored). No service receives the whole directory.
- CI: `pr.yml` requires zero secrets by design. `deploy-staging.yml` (STORY-028) authenticates to Infisical via GitHub OIDC; no Infisical token is stored in GitHub. If OIDC is unavailable in the chosen setup, use a narrowly scoped Environment secret and rotate it at least every 90 days.
- RabbitMQ: staging/prod provision separate publisher (Laravel) and consumer (worker) users with vhost-scoped permissions. Local dev intentionally uses the admin account (see DECISION_LOG `DEC-BL-005`).
- Rehearsal: rotate `INTERNAL_SERVICE_TOKEN` in staging quarterly by following §7 with a synthetic smoke test afterwards; record the run in `artifacts/test-reports/`.

## 9. Verifying the injection path locally

```sh
scripts/gen-local-secrets.sh   # throws away nothing; generates local-only material
docker compose up -d
docker compose exec worker sh -c 'test -f /run/secrets/openrouter_api_key && test -f /run/secrets/internal_service_token && echo worker-secrets-ok'
docker compose exec backend sh -c 'test -f /run/secrets/db_app_password && echo backend-secrets-ok'
```

No service is granted a secret it does not consume; the frontend receives none by construction.

## 10. Security acceptance criteria

- [ ] No real secrets in Git history or tracked files.
- [ ] Gitleaks or equivalent passes.
- [ ] Browser bundle contains no provider or database credentials.
- [ ] Each container sees only its explicitly granted secrets.
- [ ] Internal endpoints reject unauthenticated callers.
- [ ] Webhook signature and replay validation have tests.
- [ ] Customer text cannot trigger direct tool/action execution.
- [ ] Logs and traces redact PII and credentials.
- [ ] Staging and production credentials are separate.
- [ ] Rotation procedure is documented and can be rehearsed with synthetic credentials.

## 11. Implemented Sprint 5 controls (2026-12-12)

- **Webhook:** HMAC-SHA256 over timestamp+raw body, configurable replay window (`WEBHOOK_REPLAY_WINDOW_SECONDS`, default 300s), JSON content-type enforcement, 64 KiB body cap, named rate limiter (`WEBHOOK_RATE_LIMIT`, default 120/min). Rejections store redacted `audit_events` metadata (reason, content type, opaque trace ID) and never the body/signature.
- **Internal API:** constant-time bearer token plus least-privilege `X-Service-Id` allowlist (`INTERNAL_ALLOWED_SERVICE_IDS`). Missing/unlisted identity or bad token is rejected and audited; no conversation/FAQ data is returned. Worker sends `X-Service-Id: leadflow-worker` and a trace header.
- **Sales inbox:** Laravel session authentication with CSRF token from `GET /sales/api/session`; `EnsureSalesUser` returns 401/403 and audits without content. Claim/close use optimistic version checks; stale/conflicting actions return 409 and are audited. Demo sales credentials are synthetic and must be overridden in staging.
- **Prompt injection:** deterministic policy tests (PHP/Go/Python fixtures) prove injection/discount and secret-exfiltration text routes to handoff, never to an FAQ auto-reply or tool action. The model has no mutation tools; Laravel revalidates all proposals.
- **Logging/trace redaction:** Laravel JSON formatter and Go slog handler redact credentials, customer references, message bodies and secret-shaped substrings. Query strings/bodies are not logged.
- **Browser surface:** Vue text interpolation only (no `v-html`), CSP meta + nginx headers, no `VITE_*` server credentials, same-origin proxy; `/metrics` is not exposed through the frontend proxy.
- **CI gates:** Gitleaks (config in `.gitleaks.toml`), `composer audit`, `npm audit --omit=dev`, `govulncheck`, and Trivy image scans for backend/worker/frontend are blocking PR jobs. Actions are pinned to commit SHAs.
- **Image hygiene:** multi-stage builds, non-root runtime users, no secrets in `ARG`/`ENV`/layers, `.dockerignore` excludes local env/secret directories.
- **Staging isolation:** staging uses a separate compose overlay, `DEPLOY_ENV=staging` guard, environment-gated workflow, and per-service file secrets from `SECRETS_DIR`; no production secret path is referenced by the staging workflow.
- **Secret-file ownership:** the backend/worker images run as non-root UID/GID 1000 so the host-generated `runtime-secrets/` files (mode `0600`) remain readable without loosening permissions. On a host whose deployment UID differs, provision the secret files owned by the container UID (or rebuild with a matching `USER`) rather than making them world-readable.

Remaining accepted risk: Docker Compose file secrets are bind mounts, not an encrypted vault; host directory permissions and the external secret manager remain the security boundary.
