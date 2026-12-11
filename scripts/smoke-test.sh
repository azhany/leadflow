#!/usr/bin/env bash
# Post-deployment synthetic smoke test (STORY-028 / E2E-010).
# Runs inside the backend container so it can verify committed state without
# exposing internal service credentials to the host. Synthetic records are
# cleaned up by the command unless --keep is passed.
set -Eeuo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

BASE_URL="${SMOKE_BASE_URL:-http://127.0.0.1:8000}"
DRY_RUN=false
MODE=auto
PROJECT=leadflow
KEEP=false

while [ $# -gt 0 ]; do
  case "$1" in
    --url) BASE_URL="${2:-}"; shift 2 ;;
    --mode) MODE="${2:-}"; shift 2 ;;
    --project) PROJECT="${2:-}"; shift 2 ;;
    --keep) KEEP=true; shift ;;
    --dry-run) DRY_RUN=true; shift ;;
    -h|--help)
      echo "Usage: scripts/smoke-test.sh [--url URL] [--mode auto|staging|local|host] [--project NAME] [--keep] [--dry-run]"
      exit 0
      ;;
    *) echo "unknown argument: $1" >&2; exit 2 ;;
  esac
done

if [ "$DRY_RUN" = true ]; then
  echo "plan: wait for $BASE_URL/health/ready"
  echo "plan: docker compose exec -T backend php artisan leadflow:smoke --url=http://backend:8000"
  exit 0
fi

mkdir -p artifacts/deployments
log="artifacts/deployments/smoke-$(date -u +%Y%m%dT%H%M%SZ).log"

ready=false
for _ in $(seq 1 30); do
  if curl -fsS --max-time 3 "$BASE_URL/health/ready" >/dev/null 2>&1; then
    ready=true
    break
  fi
  sleep 2
done
if [ "$ready" != true ]; then
  echo "smoke: readiness failed at $BASE_URL" | tee "$log" >&2
  exit 1
fi

args=(--url=http://backend:8000)
if [ "$KEEP" = true ]; then
  args+=(--keep)
fi

status=0
if [ "$MODE" = "host" ]; then
  (cd apps/backend && php artisan leadflow:smoke "${args[@]}") 2>&1 | tee "$log" || status=$?
elif [ "$MODE" = "local" ] || { [ "$MODE" = "auto" ] && [ -z "${IMAGE_TAG:-}" ]; }; then
  docker compose -p "${PROJECT:-leadflow}" -f compose.yaml \
    exec -T backend php artisan leadflow:smoke "${args[@]}" 2>&1 | tee "$log" || status=$?
else
  docker compose --profile app -p "${PROJECT:-leadflow-staging}" -f compose.yaml -f compose.staging.yaml \
    exec -T backend php artisan leadflow:smoke "${args[@]}" 2>&1 | tee "$log" || status=$?
fi

if [ "$status" -ne 0 ]; then
  echo "smoke: FAILED (log: $log)" >&2
  exit "$status"
fi

echo "smoke: PASSED (log: $log)"
