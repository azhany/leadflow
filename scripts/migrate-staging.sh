#!/usr/bin/env bash
# Run backward-compatible staging migrations before promoting new code.
# Expand/contract only; destructive changes need a separate reviewed plan.
set -Eeuo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

DRY_RUN=false
while [ $# -gt 0 ]; do
  case "$1" in
    --dry-run) DRY_RUN=true; shift ;;
    -h|--help) echo "Usage: scripts/migrate-staging.sh [--dry-run]"; exit 0 ;;
    *) echo "unknown argument: $1" >&2; exit 2 ;;
  esac
done

if [ "$DRY_RUN" != true ] && [ "${DEPLOY_ENV:-}" != "staging" ]; then
  echo "error: DEPLOY_ENV must be 'staging' for migrations" >&2
  exit 2
fi

COMPOSE=(docker compose --profile app -p leadflow-staging -f compose.yaml -f compose.staging.yaml)

if [ "$DRY_RUN" = true ]; then
  echo "plan: ${COMPOSE[*]} run --rm --no-deps backend php artisan migrate --force"
  exit 0
fi

"${COMPOSE[@]}" run --rm --no-deps backend php artisan migrate --force --isolated
echo "migrate: forward-compatible migrations complete"
