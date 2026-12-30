#!/usr/bin/env bash
# Billing-aware production release: assets, migrate, billing backfill dry-run, queue restart.
# Does not mutate Stripe — run mutqin:stripe-billing-rollout separately after B1 is fixed.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

export MUTQIN_DEPLOY_STAGE="${MUTQIN_DEPLOY_STAGE:-production}"

echo "==> Standard production release (migrate, queues)"
bash scripts/deploy/production-release.sh

echo "==> Billing backfill dry-run (production counts — review before apply)"
php artisan mutqin:billing-backfill --dry-run

if [[ "${MUTQIN_BILLING_BACKFILL_APPLY:-0}" == "1" ]]; then
  echo "==> Applying billing backfill (MUTQIN_BILLING_BACKFILL_APPLY=1)"
  php artisan mutqin:billing-backfill
else
  echo "Skip backfill apply. Export counts above, then: MUTQIN_BILLING_BACKFILL_APPLY=1 bash scripts/billing/controlled-rollout.sh"
fi

echo "==> Post-deploy (run manually after deploy + healthy workers)"
echo "    php artisan mutqin:stripe-webhook-diagnose --probe-url=https://app.mutqin.ai/api/stripe/webhook"
echo "    php artisan mutqin:stripe-billing-rollout --target=live --apply"
echo "    php artisan mutqin:stripe-reconcile --dry-run"