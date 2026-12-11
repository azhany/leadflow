# Evidence index — Sprint 5/6

Timestamp: 2026-12-12 (local verification; staging/live runs are labelled separately)

## Automated checks (all run locally on this branch)

| Check | Command | Result |
|---|---|---|
| Backend tests | `cd apps/backend && php artisan test` | **114 passed** (458 assertions) |
| Backend lint/static | `cd apps/backend && composer lint:check` | Pint passed; PHPStan clean (no errors) |
| Worker fmt/vet | `cd apps/worker && gofmt -l . && go vet ./...` | clean / no output |
| Worker race tests | `cd apps/worker && go test -race ./...` | all packages pass |
| Frontend lint | `cd apps/frontend && npm run lint` | pass |
| Frontend type-check | `npm run type-check` | pass |
| Frontend build | `npm run build` | pass (Vite 8, 35 modules) |
| Contracts | `python contracts/validate_contracts.py` | all fixtures validated as expected |
| Dataset | `python evaluation/scripts/validate_dataset.py` | 60 lines, valid |
| Routing evaluation | `python evaluation/scripts/evaluate_routing.py --stdout-only --golden-parity` | golden ROUTE-001..024 all match; fixture-mode metrics recorded |
| Retrieval evaluation | `python evaluation/scripts/evaluate_retrieval.py --stdout-only` | full_text R@1=0.7368, R@3=1.0, R@5=1.0, MRR=0.8596 |
| Python tests | `.venv/bin/python -m pytest evaluation/tests -q` | 19 passed |
| Secret scan | Gitleaks (`detect --config .gitleaks.toml`) | 9 commits scanned, no leaks |
| Dependency scan | `composer audit`, `npm audit --omit=dev`, `govulncheck` | no vulnerabilities found |
| Container scan | Trivy HIGH/CRITICAL `--ignore-unfixed` on backend/worker/frontend | exit 0 after base-image `apk upgrade`; no blocking findings |
| Compose config | `docker compose config`; staging overlay with pinned tags | valid |
| Script syntax | `bash -n scripts/*.sh` | pass |
| Deploy dry-run | `scripts/deploy-staging.sh --image-tag <sha> --dry-run` | plan printed; no Docker/secret access |
| Rollback dry-run | `scripts/rollback.sh --tag <sha> --dry-run` | plan printed |
| Local stack smoke | `scripts/smoke-test.sh --mode local` | **PASSED** (FAQ reply, booking handoff, duplicate replay, sales-owned silence; cleanup) |

## Evidence files

- `artifacts/deployments/smoke-20261211T071031Z.log` — final local synthetic smoke run.
- `artifacts/test-reports/evaluation/` — committed routing/retrieval reports with dataset SHA and `source=fixture:deterministic-baseline-port`.
- `docs/demo/DEMO.md` — repeatable five-minute walkthrough and limitations.
- `docs/OBSERVABILITY.md` — trace propagation, metrics catalogue, alerts, runbook.

## Honest status

- Local Docker stack (Postgres, RabbitMQ, backend, publisher, worker, frontend): **verified**; inbox login/list/claim/close exercised against `http://127.0.0.1:5173`.
- Staging host/registry/Infisical identity: **not configured** in this environment. The deploy workflow is environment-gated and has a manual dry-run mode; no live staging URL is claimed.
- Live OpenRouter calls: **not run**; fixture/deterministic mode is the default. `DECISION_PROVIDER=fake_failure` provides a deterministic failure path for E2E-006 without network calls.
- Blue/green rehearsal: **not performed** (STORY-029 carried over); a guarded switch helper and the image-only rollback path are documented.
- Rollback drill: script and dry-run verified; an actual staging rollback rehearsal is **pending** target provisioning.
