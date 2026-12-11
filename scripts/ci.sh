#!/usr/bin/env bash
# Local equivalent of the CI quality gates (best-effort; some jobs need Docker).
set -Eeuo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

make ci

echo "ci: local checks complete"
