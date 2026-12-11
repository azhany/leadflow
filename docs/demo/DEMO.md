# Five-minute demonstration and evidence pack

**Mode:** synthetic data only. All provider output shown in the default demo comes from deterministic fixtures or the local worker. Never present fixture-mode numbers as live model measurements.

## 1. Reset and start from a clean state

```sh
# from the repository root
scripts/gen-local-secrets.sh        # throwaway local secrets; safe to re-run
docker compose down -v              # destructive: reset local Postgres/RabbitMQ volumes
docker compose up -d postgres rabbitmq
docker compose --profile app up -d --build

# run migrations and seed the synthetic FAQ + demo handoff + sales user
docker compose exec -T backend php artisan migrate --force
docker compose exec -T backend php artisan faq:import
docker compose exec -T backend php artisan db:seed --force
```

Open the inbox at <http://127.0.0.1:5173>. The seeded sales user is `sales@leadflow.test`; the local demo password is the value of `DEMO_SALES_PASSWORD` (documented placeholder in `.env.example`, never a real credential).

If Docker is unavailable, use the host-run fallback:

```sh
cd apps/backend
php artisan migrate:fresh --seed
php artisan serve --host=127.0.0.1 --port=8000
```

The frontend alone cannot replace the API; for an offline UI fallback run `npm run dev` in `apps/frontend` with the backend running, or use the pre-seeded handoff from `DemoDataSeeder`.

## 2. Scripted five-minute flow

### 0:00 — Architecture in one breath

Show the diagram in `docs/ARCHITECTURE.md`: Laravel is the system of record, Go is the execution runtime, RabbitMQ is at-least-once, the transactional outbox makes delivery durable, and the model proposes while deterministic code commits. Point out the ownership/version guard and the fail-closed handoff rule.

### 1:00 — Routine FAQ reply (E2E-001)

```sh
docker compose exec -T backend php artisan leads:simulate "Are you open on Saturdays?"
```

Show:

- webhook ACK returns quickly;
- outbox row is published, worker consumes, Laravel commits;
- `outbound_messages.body` exactly equals the approved FAQ answer;
- `agent_decisions` records policy/metadata (no chain-of-thought);
- `/metrics` shows accepted event and reply path.

### 2:00 — Booking follow-up → sales handoff (E2E-002, ROUTE-010)

```sh
docker compose exec -T backend php artisan leads:simulate "Can I book a deep clean this Saturday?" --customer=+60-12-0000001
```

Open the inbox, show the handoff list (reason `BOOKING REQUEST`, status open), then the detail view: chronological transcript, summary separate from transcript, suggested next action, ownership badge `SALES`, and version. Claim it. Show the audit entry and version increment.

### 3:00 — Duplicate replay (E2E-005)

Replay the same signed event (reuse the curl/CLI command or send the same payload twice). Show the `202 duplicate`/no-second-effect behaviour and the duplicate counter.

### 4:00 — AI/provider failure fallback (E2E-006/007)

Restart the worker in the deterministic failure mode (no provider call):

```sh
DECISION_PROVIDER=fake_failure docker compose --profile app up -d --force-recreate worker
docker compose exec -T backend php artisan leads:simulate "Can you quote a group rate for 20 houses?" --customer=+60-12-0000002
```

Show `AI_PROVIDER_FAILURE` handoff, deterministic summary, original history preserved, and automated replies paused. Restore `DECISION_PROVIDER=deterministic` afterwards.

### 5:00 — Sales-owned silence (OWN-002/OWN-012)

While the conversation is `SALES_OWNED`, send another routine FAQ question for the same customer. Show that the inbound message and history are stored, but no new automated reply or automatic handoff is created. Close the handoff when finished.

## 3. CI/CD and rollback evidence

- PR checks: `.github/workflows/pr.yml` (`backend`, `worker`, `frontend`, contracts/datasets, secrets/dependency scan, container scan, merge gate).
- Staging: `.github/workflows/deploy-staging.yml` builds immutable SHA-tagged images, runs expand-only migrations, waits for readiness and runs `leadflow:smoke`; deploy is gated by the `staging` GitHub Environment and `STAGING_ENABLED`.
- Deploy locally in plan mode: `IMAGE_TAG=<sha> scripts/deploy-staging.sh --dry-run`.
- Rollback: `scripts/rollback.sh --previous-file artifacts/deployments/previous.env --dry-run`, then run without `--dry-run` on staging. It restores the previous image tag, waits for readiness and runs the smoke test. It never reverses a destructive migration.
- Optional blue/green: `scripts/blue-green-switch.sh --target green --dry-run`. This is a switch helper, not a rehearsal claim; see `docs/DEPLOYMENT.md` §7.

## 4. Evaluation evidence

Open `artifacts/test-reports/evaluation/`:

- routing JSON/Markdown: dataset version + SHA-256, source (`fixture:deterministic-baseline-port`), route accuracy, per-class P/R/F1, macro-F1, confusion matrix, handoff recall and false auto-reply rate;
- retrieval JSON/Markdown: Recall@1/3/5, MRR for the full-text baseline; hybrid/vector sections stay empty/disabled unless those modes are explicitly enabled;
- the reports are fixture-mode results unless the file name/metadata says `live:openrouter-decisions`. Live runs are opt-in, rate-limited and synthetic-only.

## 5. Known limitations (state these honestly)

1. The default demo uses deterministic policy/fixtures; live OpenRouter Decisions/Chat calls are opt-in and require a real key. No live quality number is claimed here.
2. pgvector/embeddings (STORY-021) are deferred (`DEC-BL-010`); full-text is the guaranteed baseline. `mode=hybrid` degrades to full text with diagnostics.
3. Blue/green (STORY-029) has a switch helper and a documented single-host rollback path, but no zero-downtime or post-switch observation rehearsal has been performed in this environment.
4. Staging deployment is gated on registry/host credentials; the workflow ships with a dry-run plan until those are provided.
5. Docker Compose file secrets are mounts, not an encrypted vault; staging/production must provision values through Infisical/secret manager and protect the host directory.
6. The demo UI is intentionally small: no CRM, calendar, customer login or FAQ editor.
7. The synthetic corpus is small; do not infer production accuracy from fixture metrics. Expand and re-evaluate before live use.
8. `ROUTE-036` is a documented false auto-reply in the expanded dataset; `ROUTE-041/043` are documented reason-level calibration gaps (`testdata/README.md`). They are not silently relabelled.
