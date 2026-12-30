#!/usr/bin/env bash
# Forward Stripe test-mode webhooks to the billing sandbox local server.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$ROOT"

if [[ ! -f .env ]]; then
  echo "Missing .env" >&2
  exit 1
fi

set -a
# shellcheck disable=SC1091
source .env
set +a

PORT="${BILLING_SANDBOX_PORT:-8001}"
FORWARD="127.0.0.1:${PORT}/api/stripe/webhook"
secret="${STRIPE_SANDBOX_SECRET_KEY:-}"

if [[ ! "$secret" =~ ^sk_test_ ]]; then
  echo "Set STRIPE_SANDBOX_SECRET_KEY in .env first." >&2
  exit 1
fi

EVENTS="checkout.session.completed,checkout.session.async_payment_succeeded,checkout.session.async_payment_failed,customer.subscription.created,customer.subscription.updated,customer.subscription.deleted,customer.subscription.paused,customer.subscription.resumed,customer.subscription.trial_will_end,invoice.paid,invoice.payment_failed,invoice.payment_action_required,charge.refunded"

echo "Forwarding sandbox webhooks to http://${FORWARD}"
echo "Paste the printed whsec_ value into STRIPE_SANDBOX_WEBHOOK_SECRET, then restart serve-billing-sandbox.sh."

exec stripe listen \
  --api-key "$secret" \
  --events "$EVENTS" \
  --forward-to "$FORWARD"