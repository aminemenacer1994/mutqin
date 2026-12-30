#!/usr/bin/env bash
# Serve Mutqin on a dedicated port with BILLING_SANDBOX_CHECKOUT and sandbox Stripe keys.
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

export BILLING_SANDBOX_CHECKOUT=true
export APP_URL="${BILLING_SANDBOX_APP_URL:-http://127.0.0.1:8001}"
PORT="${BILLING_SANDBOX_PORT:-8001}"

secret="${STRIPE_SANDBOX_SECRET_KEY:-}"
if [[ ! "$secret" =~ ^sk_test_ ]]; then
  echo "Set STRIPE_SANDBOX_SECRET_KEY=sk_test_… in .env (Mutqin sandbox acct_1Tffi9KHwZ9fhmRp)." >&2
  echo "See docs/billing-sandbox-local-setup.md" >&2
  exit 1
fi

php artisan config:clear

echo "Billing sandbox checkout on ${APP_URL} (BILLING_SANDBOX_CHECKOUT=true)."
exec php artisan serve --host=127.0.0.1 --port="$PORT"