#!/usr/bin/env bash
# Resend failed/pending webhook deliveries for the pinned live endpoint.
#
# Stripe does not expose a single "list all failed deliveries" API; use Dashboard
# to copy event ids, then:
#   MUTQIN_STRIPE_RESEND_EVENT_IDS=evt_abc,evt_def \\
#     bash scripts/billing/stripe-resend-pending-webhook-deliveries.sh --apply
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

WEBHOOK_ENDPOINT_ID="${MUTQIN_STRIPE_LIVE_WEBHOOK_ID:-we_1UY4mBGnjnR8GCMXLjIsdDpH}"
INSTRUCTIONS_ONLY=0
APPLY=0

for arg in "$@"; do
  case "$arg" in
    --instructions-only) INSTRUCTIONS_ONLY=1 ;;
    --apply) APPLY=1 ;;
  esac
done

print_manual_steps() {
  cat <<EOF
==> Replay pending checkout / subscription webhooks
    Dashboard: Developers → Webhooks → ${WEBHOOK_ENDPOINT_ID}
    URL must be https://app.mutqin.ai/api/stripe/webhook
    Enabled events: see config/billing_rollout.php (13 types)

    Per delivery: open event → Resend
    Or CLI (live mode): stripe events resend evt_XXXXX

    Bulk from this repo (paste ids from Dashboard):
      MUTQIN_STRIPE_RESEND_EVENT_IDS=evt_1,evt_2 \\
        bash scripts/billing/stripe-resend-pending-webhook-deliveries.sh --apply

    App catch-up after successful delivery:
      php artisan mutqin:stripe-webhook-drain
      php artisan mutqin:stripe-reconcile
EOF
}

if [[ "$INSTRUCTIONS_ONLY" == "1" ]]; then
  print_manual_steps
  exit 0
fi

if [[ "$APPLY" != "1" ]]; then
  print_manual_steps
  echo "Re-run with --apply and MUTQIN_STRIPE_RESEND_EVENT_IDS=evt_…"
  exit 0
fi

ids_raw="${MUTQIN_STRIPE_RESEND_EVENT_IDS:-}"
if [[ -z "$ids_raw" ]]; then
  echo "Set MUTQIN_STRIPE_RESEND_EVENT_IDS to comma-separated evt_… ids from Stripe Dashboard." >&2
  print_manual_steps
  exit 1
fi

secret="$(php -r "echo trim(getenv('STRIPE_SECRET_KEY') ?: '');")"
if [[ "$secret" != sk_live_* ]]; then
  echo "STRIPE_SECRET_KEY must be sk_live_… on this shell." >&2
  exit 1
fi

IFS=',' read -r -a ids <<< "${ids_raw// /}"
for event_id in "${ids[@]}"; do
  [[ -z "$event_id" ]] && continue
  echo "Resend ${event_id} → ${WEBHOOK_ENDPOINT_ID}"
  curl -fsS -X POST "https://api.stripe.com/v1/events/${event_id}/resend" \
    -u "${secret}:" \
    -d "webhook_endpoint=${WEBHOOK_ENDPOINT_ID}" >/dev/null
done

echo "==> Resend complete — confirm 2xx in Stripe Dashboard → Webhooks → deliveries"
php artisan mutqin:stripe-webhook-drain --limit=50