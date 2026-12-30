#!/usr/bin/env bash
# Post-deploy billing checks: preflight, public /health, webhook probe, drain, reconcile dry-run.
# Does not mutate Stripe Dashboard (use controlled-rollout.sh with MUTQIN_STRIPE_LIVE_SYNC=1).
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

WEBHOOK_PROBE_URL="${MUTQIN_WEBHOOK_PROBE_URL:-https://app.mutqin.ai/api/stripe/webhook}"
MARKETING_HEALTH_URL="${MUTQIN_MARKETING_HEALTH_URL:-https://mutqin.ai/health}"
APP_HEALTH_URL="${MUTQIN_APP_HEALTH_URL:-https://app.mutqin.ai/health}"

echo "==> Deploy preflight (production config shape)"
if ! php artisan mutqin:deploy-preflight --json; then
  echo "Preflight failed — fix Laravel Cloud env before continuing." >&2
  exit 1
fi

echo "==> Public health probes (no secrets)"
for url in "$MARKETING_HEALTH_URL" "$APP_HEALTH_URL"; do
  if ! body="$(curl -fsS --max-time 20 "$url" 2>/dev/null)"; then
    echo "FAIL  GET $url (unreachable or non-2xx)" >&2
    exit 1
  fi
  echo "OK    GET $url → $body"
  if echo "$body" | grep -q '"status":"degraded"'; then
    echo "WARN  $url is degraded — confirm Laravel Cloud scheduler + queue worker (or webhook drain heartbeats)." >&2
  fi
done

echo "==> Webhook route probe (unsigned POST → expect HTTP 400)"
php artisan mutqin:stripe-webhook-diagnose --probe-url="$WEBHOOK_PROBE_URL"

echo "==> Drain webhook inbox"
php artisan mutqin:stripe-webhook-drain --limit="${MUTQIN_WEBHOOK_DRAIN_LIMIT:-50}"

echo "==> Subscription reconcile dry-run"
php artisan mutqin:stripe-reconcile --dry-run

echo "==> Post-deploy verify complete"