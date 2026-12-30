# Billing lifecycle QA reference

Policy pin: Phase 3.5 matrix + catalogue `2`. Map prices by exact ID only. Stored Premium Plus tier is `pro`.

## Amounts and price IDs

| Plan key | Amount | Sandbox price | Live price |
| --- | --- | --- | --- |
| `premium_monthly` | £2.99 | `price_1UsBibKHwZ9fhmRp6VtMLyKK` | `price_1UZsO6GnjnR8GCMXSV6BF8Ql` |
| `premium_yearly` | £26.91 | `price_1UsBibKHwZ9fhmRpfRtd6Fbw` | `price_1UZslNGnjnR8GCMX8laCHfmS` |
| `premium_plus_monthly` | £4.99 | `price_1UsBicKHwZ9fhmRpNuEKvimW` | `price_1UkS0BGnjnR8GCMXaOcWCS45` |
| `premium_plus_yearly` | £44.91 | `price_1UsBicKHwZ9fhmRpZMO8yN9a` | `price_1UkS0CGnjnR8GCMXpTTT8jqy` |

Yearly is 25% off. Lifetime checkout stays off while `BILLING_LIFETIME_ENABLED=false`. Automatic tax is off for this rollout.

## Access after confirmed pay

Monthly and yearly of the same tier share quotas.

| Plan | Stored tier | AI / day | Find an Ayah / day | Saved sessions | Offline audio |
| --- | --- | --- | --- | --- | --- |
| Premium | `premium` | 20 | 10 | 10 | no |
| Premium Plus | `pro` | unlimited | unlimited | unlimited | yes |

Independent expected values: `tests/Fixtures/Billing/Phase9ExpectedAccess.php`.

## Routes

| Step | Route |
| --- | --- |
| Pricing | `GET /pricing` |
| Preview | `GET /billing/checkout-preview?plan=` |
| Start Checkout | `POST /checkout` or `POST /billing/checkout` |
| Return | `GET /billing/success?session_id=` |
| Confirm | `GET /api/billing/checkout-status?session_id=` |
| Summary | `GET /api/billing/summary` |
| Entitlements | `GET /api/entitlements` |
| Invoices | `GET /api/billing/invoices` |
| Plan change | `GET/POST /billing/plan-change` |
| Portal | `POST /billing/portal` → return `/progress?tab=profile&section=subscription` |
| Refund preview / confirm | `GET /billing/refund`, `POST /billing/refund` |
| Webhook | `POST /api/stripe/webhook` (bad/missing signature with secret → 400; missing secret outside testing → 503) |

Checkout lock: 20 seconds per user. Idempotency key: `mutqin-checkout-{user}-{plan}-{trial\|paid}-{UTC YmdHi}`.

## Case matrix

Execute write cells in sandbox only. Live-readonly inspects public pricing and unsigned webhook rejection.

| Action | Premium monthly/yearly | Premium Plus monthly/yearly |
| --- | --- | --- |
| Pay | Session `complete` + `paid`; sub `active`; invoice paid; app tier `premium` | Same, except first eligible Checkout is a trial. Paid Plus requires trial already used. App tier `pro` |
| Trial start | Must not offer a trial | Eligible Free user: `trialing`, 7 days, £0.00 due now, `payment_method_collection=always`. `premium_plus_trial_used_at` set on confirmed trial, not Checkout start |
| Trial cancel | n/a | Portal cancel during trial. Trial stays consumed. Access follows resulting Stripe status |
| Cancel at period end | Portal. Sub stays usable until `cancel_at` / period end. App keeps paid access until that clock | Same, Plus access until the clock |
| Resume | Portal clears scheduled cancel. Paid access continues | Same |
| Pause | If Portal exposes pause: `status=paused` grants no paid access. `pause_collection` alone does not end an active paid period | Same |
| Upgrade | Premium → Plus or month → year: in-app preview, `always_invoice` + `pending_if_incomplete`. New tier waits for payment | Plus month → year is an upgrade. Already yearly Plus: n/a |
| Downgrade | Year → month: schedule at period end, `proration_behavior=none`. Access unchanged until switch | Plus → Premium: same. Existing saves kept; new saves follow the lower capacity |
| Failed renewal | Invoice failed → `past_due`. Default `BILLING_PAYMENT_GRACE_DAYS=0`. Retries must not restart grace | Same |
| Self-serve refund | `GET/POST /billing/refund` within 14 days. Full latest invoice refunded, subscription cancelled, access ends immediately. History kept | Same |
| Dashboard full refund | `charge.refunded` with charge fully refunded revokes paid access | Same |
| Dashboard partial refund | Logs `billing.webhook.refund_recorded`. Paid access stays | Same |
| Lifetime refund | Self-serve not offered. Webhook keeps grant and marks reconcile | n/a |
| Abandoned / declined | No paid access. Cancel URL `/pricing?plan=` | Same |
| Duplicate Checkout | At most one open subscription. Second submit hits lock, idempotency, or already-subscribed redirect | Same |

## Stripe test cards (sandbox only)

| Card | Use |
| --- | --- |
| `4242424242424242` | Successful payment |
| `4000000000000002` | Declined payment |
| `4000000000000341` | Attach succeeds, later charge fails |

Use any future expiry and any CVC. Never use these on live mode.

## Known gaps to record, not “fix” during QA

- Live webhook historically subscribed to Checkout completed and subscription created/updated/deleted only. Invoice, pause, trial, and refund delivery may be `BLOCKED`.
- Sandbox webhook endpoint may be absent. Success-page retrieve can still sync; webhook cases stay `NOT EXERCISED` or `BLOCKED`.
- Test Clock advance may be unavailable. Period-end downgrade apply and renewal stay `NOT EXERCISED`.
- Lifetime refund revocation is unresolved. Self-serve lifetime refund is not offered.
- Tax treatment is undecided. Do not enable Stripe Tax from a QA run.
- Trial eligibility also fails if `subscription_trial_started_at`, `subscription_trial_ends_at`, or `stripe_subscription_id` is already set, or the user is a super-admin.
