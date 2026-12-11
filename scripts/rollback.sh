#!/usr/bin/env bash
# Restore the previous immutable staging image tag and verify health/smoke.
# Never reverses a destructive migration: schema changes must be
# backward-compatible (expand/contract), so rollback is image-only.
set -Eeuo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

PREVIOUS_FILE="$ROOT/artifacts/deployments/previous.env"
BASE_URL="${STAGING_BASE_URL:-http://127.0.0.1:8000}"
SECRETS_DIR="${SECRETS_DIR:-/run/leadflow-secrets}"
DRY_RUN=false
SKIP_SMOKE=false
TAG=""

while [ $# -gt 0 ]; do
  case "$1" in
    --previous-file) PREVIOUS_FILE="${2:-}"; shift 2 ;;
    --tag) TAG="${2:-}"; shift 2 ;;
    --base-url) BASE_URL="${2:-}"; shift 2 ;;
    --secrets-dir) SECRETS_DIR="${2:-}"; shift 2 ;;
    --skip-smoke) SKIP_SMOKE=true; shift ;;
    --dry-run) DRY_RUN=true; shift ;;
    -h|--help) echo "Usage: scripts/rollback.sh [--previous-file FILE | --tag TAG] [--base-url URL] [--dry-run]"; exit 0 ;;
    *) echo "unknown argument: $1" >&2; exit 2 ;;
  esac
done

if [ -n "$TAG" ]; then
  IMAGE_TAG="$TAG"
  REGISTRY=""
elif [ -f "$PREVIOUS_FILE" ]; then
  # shellcheck disable=SC1090
  IMAGE_TAG="$(grep -E '^IMAGE_TAG=' "$PREVIOUS_FILE" | cut -d= -f2- || true)"
  REGISTRY="$(grep -E '^REGISTRY=' "$PREVIOUS_FILE" | cut -d= -f2- || true)"
else
  echo "error: no previous deployment manifest at $PREVIOUS_FILE (or pass --tag for a dry run)" >&2
  exit 2
fi
REGISTRY="${REGISTRY:-ghcr.io/azhany/leadflow}"

if [ -z "$IMAGE_TAG" ] || [ "$IMAGE_TAG" = "latest" ]; then
  echo "error: previous manifest does not contain a valid immutable tag" >&2
  exit 2
fi
if [ "$DRY_RUN" != true ] && [ "${DEPLOY_ENV:-}" != "staging" ]; then
  echo "error: DEPLOY_ENV must be 'staging' for rollback" >&2
  exit 2
fi

export REGISTRY IMAGE_TAG SECRETS_DIR
COMPOSE=(docker compose --profile app -p leadflow-staging -f compose.yaml -f compose.staging.yaml)

if [ "$DRY_RUN" = true ]; then
  echo "plan: switch IMAGE_TAG to $IMAGE_TAG"
  echo "plan: ${COMPOSE[*]} pull backend publisher worker frontend"
  echo "plan: ${COMPOSE[*]} up -d --remove-orphans"
  echo "plan: wait for $BASE_URL/health/ready and run smoke"
  exit 0
fi

echo "rollback: restoring tag $IMAGE_TAG"
"${COMPOSE[@]}" pull backend publisher worker frontend
"${COMPOSE[@]}" up -d --remove-orphans

ready=false
for _ in $(seq 1 45); do
  if curl -fsS --max-time 3 "$BASE_URL/health/ready" >/dev/null 2>&1; then
    ready=true
    break
  fi
  sleep 2
done
if [ "$ready" != true ]; then
  echo "rollback: readiness failed after restoring $IMAGE_TAG" >&2
  exit 1
fi

if [ "$SKIP_SMOKE" != true ]; then
  SMOKE_BASE_URL="$BASE_URL" scripts/smoke-test.sh
fi

mkdir -p artifacts/deployments
{
  echo "# Active staging deployment after rollback ($(date -u +%FT%TZ))"
  echo "IMAGE_TAG=$IMAGE_TAG"
  echo "REGISTRY=$REGISTRY"
  echo "SMOKE=$([ "$SKIP_SMOKE" = true ] && echo skipped || echo passed)"
} > artifacts/deployments/current.env
chmod 600 artifacts/deployments/current.env

echo "rollback: healthy on tag $IMAGE_TAG"
