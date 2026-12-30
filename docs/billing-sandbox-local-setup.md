# Billing sandbox local setup

Run **hosted** Premium / Premium Plus Checkout on Mutqin sandbox `acct_1Tffi9KHwZ9fhmRp` without swapping live keys out of `.env`.

## 1. Add sandbox keys to `.env`

In Stripe Dashboard, open **Mutqin sandbox** (test mode) → Developers → API keys.

```dotenv
BILLING_SANDBOX_CHECKOUT=true
STRIPE_SANDBOX_SECRET_KEY=sk_test_...
STRIPE_SANDBOX_PUBLISHABLE_KEY=pk_test_...
# Optional; stripe-listen script prints whsec_ for local forwarding:
# STRIPE_SANDBOX_WEBHOOK_SECRET=whsec_...
STRIPE_SANDBOX_PORTAL_CONFIGURATION_ID=bpc_1TfgS9KHwZ9fhmRp9fWet6qF
```

Keep `STRIPE_SECRET_KEY=sk_live_…` for the rest of the app. When `BILLING_SANDBOX_CHECKOUT=true`, billing uses the sandbox keys above and catalogue **test** price IDs (`price_1UsBi…`).

## 2. Start the sandbox app (port 8001)

Terminal A:

```bash
bash scripts/billing/serve-billing-sandbox.sh
```

## 3. Forward webhooks (recommended)

Terminal B:

```bash
bash scripts/billing/stripe-listen-billing-sandbox.sh
```

Copy the printed `whsec_…` into `STRIPE_SANDBOX_WEBHOOK_SECRET`, restart Terminal A, and run `php artisan config:clear`.

`stripe listen` needs the Stripe CLI logged in **or** `--api-key` from `STRIPE_SANDBOX_SECRET_KEY` (the script passes it).

## 4. Run the lifecycle checklist

Follow `docs/billing-lifecycle-qa-checklist.md` against `http://127.0.0.1:8001`.

```bash
php artisan billing:qa \
  --mode=sandbox \
  --account=acct_1Tffi9KHwZ9fhmRp \
  --host=localhost \
  --run-id=lifecycle-sandbox-$(date +%Y%m%d) \
  --price-premium-monthly=price_1UsBibKHwZ9fhmRp6VtMLyKK \
  --price-premium-yearly=price_1UsBibKHwZ9fhmRpfRtd6Fbw \
  --price-premium-plus-monthly=price_1UsBicKHwZ9fhmRpNuEKvimW \
  --price-premium-plus-yearly=price_1UsBicKHwZ9fhmRpZMO8yN9a
```

Use **fresh verified users** for Checkout. Do not use `plan.premium@` / `plan.plus@` (`cus_demo_*`).

Test card: `4242 4242 4242 4242`.

## 5. Turn off sandbox checkout

```dotenv
BILLING_SANDBOX_CHECKOUT=false
```

Or unset the variable. Billing returns to live keys from `STRIPE_SECRET_KEY`.