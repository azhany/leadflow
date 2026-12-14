#!/usr/bin/env bash
set -Eeuo pipefail

cd "$(dirname "$0")/.."
if [[ -n "${LEADFLOW_CHAT_SMOKE_URL:-}" ]]; then
  cd apps/frontend
  exec ./node_modules/.bin/playwright test
fi

chat_test_dir="$(mktemp -d)"
trap 'rm -rf "$chat_test_dir"' EXIT
export APP_ENV=testing APP_DEBUG=false APP_URL=http://127.0.0.1:5173
APP_KEY="$(php -r 'echo "base64:".base64_encode(random_bytes(32));')"
export APP_KEY DB_CONNECTION=sqlite DB_DATABASE="$chat_test_dir/chat.sqlite" DB_URL=
export SESSION_DRIVER=database CACHE_STORE=database SIMULATED_CHANNEL_AVAILABLE=true SESSION_SECURE_COOKIE=false
export DEMO_SALES_EMAIL=browser-test@leadflow.test DEMO_SALES_PASSWORD=local-browser-fixture-only
export DEMO_ADMIN_EMAIL=browser-admin@leadflow.test DEMO_ADMIN_PASSWORD=local-browser-admin-fixture-only
touch "$DB_DATABASE"
(
  cd apps/backend
  php artisan migrate --force
  php artisan faq:import
  php artisan db:seed --class=SalesUserSeeder --force
  php tests/browser-chat-pipeline.php - setup-admin
)
cd apps/frontend
./node_modules/.bin/playwright test
