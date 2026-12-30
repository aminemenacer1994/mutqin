#!/usr/bin/env bash
# Billing production rollout: release → backfill → optional live Stripe sync → verify.
#
# Typical Laravel Cloud (code already deployed, assets built in CI):
#   MUTQIN_DEPLOY_STAGE=production MUTQIN_SKIP_ASSET_BUILD=1 \\
#     bash scripts/billing/controlled-rollout.sh
#
# Full release from a build host (includes npm run build):
#   MUTQIN_DEPLOY_STAGE=production bash scripts/billing/controlled-rollout.sh
#
# Apply billing backfill after reviewing dry-run counts:
#   MUTQIN_BILLING_BACKFILL_APPLY=1 bash scripts/billing/controlled-rollout.sh
#
# Live Stripe webhook event list + Customer Portal URLs (requires sk_live_ on shell):
#   MUTQIN_STRIPE_LIVE_SYNC=1 MUTQIN_STRIPE_RESEND_EVENT_IDS=evt_…,evt_… \\
#     bash scripts/billing/controlled-rollout.sh
#
# Optional gates before migrate:
#   MUTQIN_RELEASE_GATES=1 bash scripts/billing/controlled-rollout.sh
#
# See docs/billing-controlled-rollout-approval.md
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

export MUTQIN_DEPLOY_STAGE="${MUTQIN_DEPLOY_STAGE:-production}"

if [[ "${MUTQIN_RELEASE_GATES:-0}" == "1" ]]; then
  echo "==> Release readiness gates"
  bash scripts/deploy/release-readiness.sh
fi

echo "==> Standard production release (preflight, migrate, queue:restart)"
bash scripts/deploy/production-release.sh

echo "==> Billing backfill dry-run (review counts before apply)"
php artisan mutqin:billing-backfill --dry-run

if [[ "${MUTQIN_BILLING_BACKFILL_APPLY:-0}" == "1" ]]; then
  if [[ "${MUTQIN_BACKUP_CONFIRMED:-0}" != "1" ]]; then
    echo "Set MUTQIN_BACKUP_CONFIRMED=1 after a fresh Laravel Cloud MySQL snapshot before backfill apply." >&2
    exit 1
  fi
  echo "==> Applying billing backfill (MUTQIN_BILLING_BACKFILL_APPLY=1)"
  php artisan mutqin:billing-backfill
else
  echo "Skip backfill apply. After snapshot: MUTQIN_BACKUP_CONFIRMED=1 MUTQIN_BILLING_BACKFILL_APPLY=1 bash scripts/billing/controlled-rollout.sh"
fi

echo "==> Inbox drain (process any queued webhook rows on this host)"
php artisan mutqin:stripe-webhook-drain --limit="${MUTQIN_WEBHOOK_DRAIN_LIMIT:-50}"

if [[ "${MUTQIN_STRIPE_LIVE_SYNC:-0}" == "1" ]]; then
  secret="$(php -r "echo trim(getenv('STRIPE_SECRET_KEY') ?: '');")"
  if [[ "$secret" != sk_live_* ]]; then
    echo "MUTQIN_STRIPE_LIVE_SYNC=1 requires STRIPE_SECRET_KEY=sk_live_… in this shell." >&2
    exit 1
  fi
  echo "==> Stripe live rollout dry-run"
  php artisan mutqin:stripe-billing-rollout --target=live
  echo "==> Stripe live rollout apply (webhook events + portal return/privacy URLs)"
  php artisan mutqin:stripe-billing-rollout --target=live --apply
  if [[ -n "${MUTQIN_STRIPE_RESEND_EVENT_IDS:-}" ]]; then
    bash scripts/billing/stripe-resend-pending-webhook-deliveries.sh --apply
  else
    bash scripts/billing/stripe-resend-pending-webhook-deliveries.sh --instructions-only
  fi
else
  echo "==> Stripe live sync skipped (set MUTQIN_STRIPE_LIVE_SYNC=1 when ready)"
  bash scripts/billing/stripe-resend-pending-webhook-deliveries.sh --instructions-only
fi

echo "==> Subscription reconcile dry-run"
php artisan mutqin:stripe-reconcile --dry-run

if [[ "${MUTQIN_RUN_HEALTH_PROBE:-1}" == "1" ]]; then
  bash scripts/billing/billing-post-deploy-verify.sh
else
  echo "==> Full verify skipped (MUTQIN_RUN_HEALTH_PROBE=0)"
  php artisan mutqin:stripe-webhook-diagnose --probe-url="${MUTQIN_WEBHOOK_PROBE_URL:-https://app.mutqin.ai/api/stripe/webhook}"
fi

echo ""
echo "Laravel Cloud env checklist (secret names only):"
echo "  SHOW_DEMO_ACCOUNTS=false  APP_DEBUG=false  MUTQIN_UNRESTRICTED_SUBSCRIPTION=false"
echo "  BILLING_LIFETIME_ENABLED=false  BILLING_SANDBOX_CHECKOUT=false"
echo "  MUTQIN_ADMIN_EMAILS=<ops mailboxes>  STRIPE_WEBHOOK_SECRET=whsec_… (live endpoint)"
echo "  Scheduler + queue worker enabled in Cloud dashboard"

echo "==> Controlled billing rollout finished"