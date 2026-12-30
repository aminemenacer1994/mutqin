# Billing lifecycle QA checklist

Agent run sheet for proving a learner can pay, cancel, refund, and otherwise change **Premium** and **Premium Plus**. The executable skill is `.agents/skills/billing-lifecycle-qa/SKILL.md`. Mode guards and the Phase 9 runner remain in `docs/billing-qa-agent.md`.

Statuses: `PASS` / `FAIL` / `BLOCKED` / `NOT EXERCISED` / `NOT IMPLEMENTED`.  
Verdict: `FAIL` if any case failed; otherwise `INCOMPLETE` if any required case is still open; otherwise `PASS`. Never claim all passed while a required case is blocked or unexercised.

This checklist was merged from two independent drafts: a lifecycle-first runbook and a plan-by-action matrix. The run order below is the lifecycle draft. The expected outcomes are the matrix draft, corrected against the current billing code.

## 0. Before any payment

- [ ] Isolated app, database, queues, and mail. Host is `localhost` or `127.0.0.1`.
- [ ] Stripe secret prefix is `sk_test_`. If it is `sk_live_`, stop. Mark sandbox Checkout `BLOCKED`.
- [ ] Sandbox account is `acct_1Tffi9KHwZ9fhmRp`. Mapped prices are the sandbox IDs in `.agents/skills/billing-lifecycle-qa/reference.md`. Live IDs are not used.
- [ ] `php artisan billing:qa --mode=sandbox --account=acct_1Tffi9KHwZ9fhmRp --host=localhost --run-id=<run-id>` plus the four sandbox price flags from `docs/billing-qa-agent.md`.
- [ ] `STRIPE_WEBHOOK_SECRET` is set. Unsigned or badly signed `POST /api/stripe/webhook` returns 400. A missing secret outside `testing` returns 503.
- [ ] `storage/app/billing-qa/KILL` is absent.
- [ ] Fresh verified users exist for each SKU. Do not use `plan.premium@` / `plan.plus@` as Checkout proof.
- [ ] Evidence directory `storage/app/billing-qa/<run-id>/` is ready. Secrets and card numbers stay out of logs.

Live `mutqin.ai` / `app.mutqin.ai` may be inspected only with `--mode=live-readonly`. Live charges need `live-canary` approval.

**Local sandbox Checkout** (sections 3–9): use `docs/billing-sandbox-local-setup.md` — `BILLING_SANDBOX_CHECKOUT=true` and `STRIPE_SANDBOX_SECRET_KEY`, then `scripts/billing/serve-billing-sandbox.sh` on port **8001**.

## 1. Pricing

- [ ] `/pricing` shows Free, Premium, Premium Plus.
- [ ] Monthly £2.99 / £4.99. Yearly £26.91 / £44.91. Allowances do not change with cadence.
- [ ] Lifetime is hidden while `BILLING_LIFETIME_ENABLED=false`.
- [ ] Guest CTA is Choose plan. A 7-day Plus trial appears only for a signed-in eligible Free account.
- [ ] Guest `GET /billing/checkout-preview?plan=premium_yearly` redirects to login.

## 2. Checkout negatives

Use a fresh verified Free user unless the case says otherwise. Card `4242424242424242` unless the case names another card.

- [ ] Guest `POST /checkout` with `plan=premium_monthly` redirects to login and remembers the plan. No Stripe Session.
- [ ] Signed-in unverified email is sent to the verification notice. No Checkout URL.
- [ ] Start Checkout, then cancel on Stripe. Return is `/pricing?plan=…`. User stays Free.
- [ ] Pay with `4000000000000002`. Payment fails. User stays Free.
- [ ] Double-submit Checkout. At most one open subscription. Lock is 20 seconds; idempotency key is per user, plan, trial/paid, and UTC minute.

## 3. Pay all four SKUs

Plus paid cases need `premium_plus_trial_used_at` already set. Otherwise the first Plus Checkout is a trial and belongs in section 5.

For each of `premium_monthly`, `premium_yearly`, `premium_plus_monthly`, `premium_plus_yearly`:

- [ ] Path A: `/pricing` → preview → Checkout → pay.
- [ ] `/billing/success` is allowed to say the plan is confirming.
- [ ] Poll `GET /api/billing/checkout-status?session_id=` until `checkout_confirmed` and `confirmed` are both true. `confirmed` follows `hasPaidAccess()`, including a Plus trial.
- [ ] Stripe Session is `complete` and `paid`. Subscription is `active`. Invoice is paid for the catalogue amount. Price ID matches the sandbox map.
- [ ] Premium stores `subscription_tier=premium`. Plus stores `pro`.
- [ ] `GET /api/entitlements` matches the access table in the skill reference. Monthly and yearly of the same tier match.
- [ ] `GET /api/billing/invoices` lists the paid invoice.

Repeat Path B for each SKU: signed-in Free user hits a gated feature, follows the upgrade CTA, and must reach the same preview amount, plan key, and post-confirm entitlements. A mismatch is `FAIL`.

## 4. Plan & billing

- [ ] Profile Plan & billing shows purchased plan, interval, renewal, and Manage billing.
- [ ] `POST /billing/portal` opens the Stripe Customer Portal and returns to `/progress?tab=profile&section=subscription`.
- [ ] Portal does not offer plan switching.

## 5. Premium Plus trial

- [ ] Eligible Free user, Path A or B, Plus monthly or yearly: preview shows 7 days and £0.00 due now.
- [ ] Checkout collects a payment method. Subscription is `trialing`. Plus access is on. Trial marker is written after the confirmed trial, not when Checkout starts.
- [ ] Premium Checkout never sends trial days.
- [ ] Same account cannot start a second Plus trial.
- [ ] Cancel during trial in the Portal. Trial stays consumed. Access follows the resulting Stripe status.
- [ ] Trial-end conversion needs a Test Clock. If clocks cannot be advanced, mark `NOT EXERCISED`.

## 6. Cancel and resume

Do this for all four SKUs: Premium monthly, Premium yearly, Premium Plus monthly, Premium Plus yearly. Use a fresh paid user per SKU so a later refund case still has an intact charge.

- [ ] Portal cancel. Stripe stays usable until period end. Accept either `cancel_at_period_end=true` or `cancel_at` equal to the period end with `cancel_at_period_end=false`.
- [ ] App labels cancellation scheduled and keeps paid access until that clock.
- [ ] Immediate loss of paid access while the period remains is `FAIL`.
- [ ] Portal resume / don’t cancel. Scheduled cancel clears. Paid access continues.
- [ ] After the period actually ends, access becomes Free. If the clock cannot be advanced, mark period-end expiry `NOT EXERCISED`.

## 7. Upgrade and downgrade

Plan changes are in-app only: `GET /billing/plan-change` preview, then confirm.

- [ ] Premium monthly → Plus monthly: preview shows amount due now and effective date. Stripe upgrade uses `always_invoice` and `pending_if_incomplete`. Plus access starts only after the invoice is paid. Unpaid upgrade keeps Premium.
- [ ] Premium yearly → Plus yearly: same payment-before-access rule.
- [ ] Plus monthly → Plus yearly: treated as an upgrade.
- [ ] Plus → Premium, or yearly → monthly: Subscription Schedule at period end. Current access stays until the switch. `subscription_scheduled_plan` is set.
- [ ] After a Plus → Premium downgrade applies, existing saved sessions remain; new saves follow the Premium capacity of 10.
- [ ] A subscriber choosing another paid plan is sent to plan-change, not a second Checkout.

## 8. Pause and failed payment

- [ ] If the sandbox Portal exposes pause, pause the subscription. `status=paused` grants no paid access. Collection pause (`pause_collection`) is stored separately and does not by itself end an active paid period. If pause is missing from the Portal config, mark `NOT EXERCISED` or `BLOCKED`.
- [ ] Failed renewal: attach a failing card or advance a Test Clock. Invoice payment fails. Default grace is `BILLING_PAYMENT_GRACE_DAYS=0`. Later retries must not restart grace. If invoice webhooks or clocks are unavailable, mark `BLOCKED` or `NOT EXERCISED`.

## 9. Refund

Sandbox only. Self-serve refund is in the learner account. There is no separate admin refund screen.

- [ ] Guest `GET /billing/refund` redirects to login.
- [ ] Free account sees refund unavailable and `POST /billing/refund` returns 422.
- [ ] After a paid Premium monthly Checkout, Plan & billing offers Request a refund. Preview shows plan, amount, paid date, and that access ends immediately.
- [ ] Confirm self-serve refund on Premium monthly, Premium yearly, Plus monthly, and Plus yearly, each on its own paid user inside the 14-day window (`BILLING_REFUND_WINDOW_DAYS`, default 14). Stripe refund succeeds, subscription is cancelled, app tier becomes Free, `hasPaidAccess()` is false, saved sessions and history remain.
- [ ] Self-serve refund after the window is closed is refused (`window_closed`).
- [ ] A second self-serve refund after success is refused (`already_refunded`).
- [ ] Plus trial with £0.00 paid is not self-serve refundable (`no_payment`).
- [ ] Lifetime account is not offered a self-serve refund.
- [ ] Dashboard/API **partial** refund of a Premium charge logs `billing.webhook.refund_recorded` and keeps paid access.
- [ ] Dashboard/API **full** refund of a Premium Plus charge delivers `charge.refunded` and revokes paid access.
- [ ] If `charge.refunded` is not delivered, record webhook delivery as `BLOCKED` and still record Stripe refund state. Self-serve refund can still pass because the app revokes access in the request.
- [ ] Lifetime refund revocation remains unresolved. Do not revoke a lifetime grant from this run.

## 10. Live inspect (optional)

- [ ] `php artisan billing:qa --mode=live-readonly --account=acct_1TffhwGnjnR8GCMX --host=mutqin.ai --run-id=<run-id>` plus live price flags.
- [ ] Public `/pricing` and `/health`. Unsigned webhook 400 when the production secret is configured.
- [ ] Guard blocks Checkout creation.
- [ ] Do not sign in to mutate, open live Checkout, refund, or pause.
- [ ] Live-canary stays `BLOCKED` without `storage/app/billing-qa/canary-approval.json`.

## 11. Cleanup and report

- [ ] Cancel leftover sandbox subscriptions created by this run. Do not touch live objects or demo `cus_demo_*` customers.
- [ ] Write the per-case table, blocked list, and verdict under `storage/app/billing-qa/<run-id>/`.
- [ ] Tax stays off. Do not enable Stripe Tax from this QA run. If US or EU charging is in scope later, tax needs a separate registration review.

## Agent split

| Worker | Work |
| --- | --- |
| Gates | Section 0 |
| Checkout | Sections 1–3 and 5 trial start |
| Lifecycle | Sections 4, 5 trial cancel, 6, 8 pause |
| Plan-change | Section 7 |
| Money | Sections 8 failed payment and 9 refunds |
| Access | Entitlement and invoice asserts after every paid or lifecycle change |
| Live | Section 10 |

The parent agent sequences the run, refuses live charges, and writes the verdict.
