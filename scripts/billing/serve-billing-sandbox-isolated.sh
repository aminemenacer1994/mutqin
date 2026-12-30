#!/usr/bin/env bash
# Isolated sandbox Checkout server: SQLite DB, test keys, port 8002.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

if [[ ! -f .env ]]; then
  echo "Missing .env in $ROOT" >&2
  exit 1
fi

set -a
# shellcheck disable=SC1091
source .env
set +a

ISO_DIR="$ROOT/storage/app/billing-qa/e2e-isolated"
mkdir -p "$ISO_DIR"
DB_FILE="$ISO_DIR/database.sqlite"
touch "$DB_FILE"

export BILLING_SANDBOX_CHECKOUT=true
export APP_URL="http://127.0.0.1:8002"
export APP_ENV=local
export DB_CONNECTION=sqlite
export DB_DATABASE="$DB_FILE"
export QUEUE_CONNECTION=sync
export SESSION_DRIVER=file
export CACHE_STORE=file
export MAIL_MAILER=array
export AUTH_REQUIRE_EMAIL_VERIFICATION=false
export MUTQIN_UNRESTRICTED_SUBSCRIPTION=false
export BILLING_LIFETIME_ENABLED=false
export SANCTUM_STATEFUL_DOMAINS="localhost,localhost:8000,localhost:8001,localhost:8002,127.0.0.1,127.0.0.1:8000,127.0.0.1:8001,127.0.0.1:8002,::1"

secret="${STRIPE_SANDBOX_SECRET_KEY:-}"
if [[ ! "$secret" =~ ^sk_test_ ]]; then
  echo "Set STRIPE_SANDBOX_SECRET_KEY=sk_test_… in .env" >&2
  exit 1
fi

php artisan config:clear >/dev/null
echo "Isolated billing sandbox on ${APP_URL} db=${DB_FILE}"
exec php artisan serve --host=127.0.0.1 --port=8002
