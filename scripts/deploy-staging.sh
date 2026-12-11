#!/usr/bin/env bash
# Deploy immutable staging images and verify the workflow (STORY-028).
# - refuses `latest`, requires an explicit SHA/digest tag
# - migrates with backward-compatible migrations before starting new code
# - waits for readiness, runs the synthetic smoke test
# - on failure preserves the previous manifest and invokes rollback
# - --dry-run prints the plan without touching Docker or secrets
set -Eeuo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

IMAGE_TAG="${IMAGE_TAG:-}"
REGISTRY="${REGISTRY:-ghcr.io/azhany/leadflow}"
BASE_URL="${STAGING_BASE_URL:-http://127.0.0.1:8000}"
SECRETS_DIR="${SECRETS_DIR:-/run/leadflow-secrets}"
MANIFEST_DIR="$ROOT/artifacts/deployments"
PREVIOUS_FILE="$MANIFEST_DIR/previous.env"
DRY_RUN=false
NO_ROLLBACK=false
SKIP_SMOKE=false

usage() {
  cat <<'EOF'
Usage: scripts/deploy-staging.sh --image-tag SHA [options]

Options:
  --image-tag SHA     Immutable image tag (commit SHA or digest). Required.
  --registry REF      Registry/repository prefix (default ghcr.io/azhany/leadflow).
  --base-url URL      Host readiness URL (default http://127.0.0.1:8000).
  --secrets-dir DIR   Read-only staging secret directory.
  --dry-run           Print the deployment plan; do not call Docker.
  --no-rollback       Do not auto-rollback after a failed smoke test.
  --skip-smoke        Skip smoke (not for promoted staging releases).
  -h, --help          Show this help.
EOF
}

while [ $# -gt 0 ]; do
  case "$1" in
    --image-tag) IMAGE_TAG="${2:-}"; shift 2 ;;
    --registry) REGISTRY="${2:-}"; shift 2 ;;
    --base-url) BASE_URL="${2:-}"; shift 2 ;;
    --secrets-dir) SECRETS_DIR="${2:-}"; shift 2 ;;
    --dry-run) DRY_RUN=true; shift ;;
    --no-rollback) NO_ROLLBACK=true; shift ;;
    --skip-smoke) SKIP_SMOKE=true; shift ;;
    -h|--help) usage; exit 0 ;;
    *) echo "unknown argument: $1" >&2; usage >&2; exit 2 ;;
  esac
done

if [ -z "$IMAGE_TAG" ]; then
  echo "error: --image-tag is required (never deploy 'latest')" >&2
  exit 2
fi
if [ "$IMAGE_TAG" = "latest" ]; then
  echo "error: refusing to deploy mutable 'latest'" >&2
  exit 2
fi
if ! printf '%s' "$IMAGE_TAG" | grep -Eq '^[A-Za-z0-9][A-Za-z0-9._:-]{6,127}$'; then
  echo "error: image tag must look like a commit SHA or digest (got '$IMAGE_TAG')" >&2
  exit 2
fi
if [ "$DRY_RUN" != true ] && [ "${DEPLOY_ENV:-}" != "staging" ]; then
  echo "error: DEPLOY_ENV must be 'staging' for a real deployment" >&2
  exit 2
fi
if [ "$DRY_RUN" != true ] && [ ! -d "$SECRETS_DIR" ]; then
  echo "error: secret directory not found: $SECRETS_DIR" >&2
  exit 2
fi

export REGISTRY IMAGE_TAG SECRETS_DIR
COMPOSE=(docker compose --profile app -p leadflow-staging -f compose.yaml -f compose.staging.yaml)

echo "deploy: tag=$IMAGE_TAG registry=$REGISTRY env=${DEPLOY_ENV:-dry-run}"

if [ "$DRY_RUN" = true ]; then
  echo "plan: ${COMPOSE[*]} pull backend publisher worker frontend"
  echo "plan: scripts/migrate-staging.sh"
  echo "plan: ${COMPOSE[*]} up -d --remove-orphans"
  echo "plan: wait for $BASE_URL/health/ready"
  echo "plan: ${COMPOSE[*]} exec -T backend php artisan leadflow:smoke --url=http://backend:8000"
  echo "dry-run complete; no changes applied"
  exit 0
fi

mkdir -p "$MANIFEST_DIR"

# Preserve the currently deployed tag before changing anything. The file is
# non-secret metadata used by scripts/rollback.sh.
current_tag=""
if [ -f "$MANIFEST_DIR/current.env" ]; then
  # shellcheck disable=SC1090
  current_tag="$(grep -E '^IMAGE_TAG=' "$MANIFEST_DIR/current.env" | cut -d= -f2- || true)"
fi
if [ -n "$current_tag" ]; then
  {
    echo "# Previous known-good deployment ($(date -u +%FT%TZ))"
    echo "IMAGE_TAG=$current_tag"
    echo "REGISTRY=$REGISTRY"
  } > "$PREVIOUS_FILE"
  chmod 600 "$PREVIOUS_FILE"
fi

rollback_on_failure() {
  if [ "$NO_ROLLBACK" = true ] || [ ! -f "$PREVIOUS_FILE" ]; then
    return 0
  fi
  echo "deploy: failure detected; attempting rollback to previous known-good tag" >&2
  if ! scripts/rollback.sh --previous-file "$PREVIOUS_FILE" --base-url "$BASE_URL"; then
    echo "deploy: rollback also failed; manual intervention required" >&2
  fi
}
trap 'status=$?; if [ $status -ne 0 ]; then rollback_on_failure; fi' EXIT

"${COMPOSE[@]}" pull backend publisher worker frontend
DEPLOY_ENV=staging SECRETS_DIR="$SECRETS_DIR" scripts/migrate-staging.sh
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
  echo "deploy: readiness check failed" >&2
  exit 1
fi

if [ "$SKIP_SMOKE" != true ]; then
  "${COMPOSE[@]}" exec -T backend php artisan leadflow:smoke --url=http://backend:8000
fi

{
  echo "# Active staging deployment ($(date -u +%FT%TZ))"
  echo "IMAGE_TAG=$IMAGE_TAG"
  echo "REGISTRY=$REGISTRY"
  echo "SMOKE=$([ "$SKIP_SMOKE" = true ] && echo skipped || echo passed)"
} > "$MANIFEST_DIR/current.env"
chmod 600 "$MANIFEST_DIR/current.env"

trap - EXIT
echo "deploy: staging is healthy on tag $IMAGE_TAG"
