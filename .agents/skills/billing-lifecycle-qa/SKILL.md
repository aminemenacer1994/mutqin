---
name: billing-lifecycle-qa
description: >-
  Runs Mutqin Premium and Premium Plus billing lifecycle QA: pay, confirm,
  entitlements, invoices, cancel, resume, pause, upgrade, downgrade, trial,
  failed payment, and refund. Use when asked to test checkout, subscriptions,
  payment plans, cancel, refund, portal, or whether a learner can successfully
  pay for Premium or Premium Plus.
---

# Billing lifecycle QA

Follow this skill whenever the task is to prove a learner can pay, cancel, refund, or otherwise change a Premium or Premium Plus plan.

Read [reference.md](reference.md) for the case matrix, price IDs, and expected Stripe/app outcomes. The human-readable run sheet is `docs/billing-lifecycle-qa-checklist.md`. Local hosted Checkout setup: `docs/billing-sandbox-local-setup.md`. Capability expected values stay in `tests/Fixtures/Billing/Phase9ExpectedAccess.php`. Mode guards stay in `docs/billing-qa-agent.md`.

## Hard stops

- Charge only in Stripe **sandbox** `acct_1Tffi9KHwZ9fhmRp` with `sk_test_` keys. If the process is `sk_live_` or the host is production, mark payment cases `BLOCKED` and stop.
- Live account `acct_1TffhwGnjnR8GCMX` is read-only unless `storage/app/billing-qa/canary-approval.json` names operator accounts, exact actions, cost ceiling, duration, and cleanup.
- Never print secrets, webhook secrets, or full card numbers. Never copy live price IDs into the sandbox map.
- `plan.premium@` / `plan.plus@` use fake `cus_demo_*` IDs. They cannot prove Checkout, Portal, or webhooks.
- Preview-sandbox entitlements are not billing. Returning from `/billing/success` is not payment confirmation.
- Do not retry a Checkout or charge whose outcome is unknown. Reconcile first.
- Self-serve refund is `GET/POST /billing/refund`: latest paid subscription invoice inside `BILLING_REFUND_WINDOW_DAYS` (default 14). It refunds that invoice, cancels the subscription, and revokes paid access immediately. Lifetime is not offered.
- A **full** `charge.refunded` webhook on a subscription also revokes paid access. A **partial** refund logs and keeps access. Lifetime refunds stay unresolved and keep the grant.
- If `storage/app/billing-qa/KILL` exists, stop. Engage the kill switch after any unexpected live charge: `php artisan billing:qa --engage-kill-switch`.

## Result labels

Every case is `PASS`, `FAIL`, `BLOCKED`, `NOT EXERCISED`, or `NOT IMPLEMENTED`.

- Any `FAIL` → run verdict `FAIL`.
- Else any required `BLOCKED`, `NOT EXERCISED`, or `NOT IMPLEMENTED` → `INCOMPLETE`.
- Never report “all passed” while a required case is open.

Evidence goes under `storage/app/billing-qa/<run-id>/` as redacted JSON plus a Markdown report. Keep mocked, sandbox, and live evidence separate.

## Agent split

The parent agent owns sequencing, stop conditions, and the final verdict. Launch these workers in parallel only after gates pass. Share Stripe object IDs, never secrets.

| Worker | Owns | Must not |
| --- | --- | --- |
| Gates | Mode, host, key prefix, `billing:qa`, kill switch, webhook 400 | Charge or print secrets |
| Checkout | Pricing, preview, pay, trial start, checkout-entry A/B | Treat success URL as paid; use demo Stripe IDs |
| Lifecycle | Portal cancel, resume, pause, trial cancel | Change plans in the Portal |
| Plan-change | In-app upgrade/downgrade preview and confirm | Grant the new tier before the invoice is paid |
| Money | Failed renewal, self-serve refund, Dashboard refund, invoice list | Treat partial and full refunds as the same; offer lifetime self-serve refund |
| Access | `/api/entitlements`, `/api/billing/summary`, quota spot-checks | Count preview-sandbox as a paid grant |
| Live | `live-readonly` inspect; canary only with approval | Live cards or unapproved writes |

Use the project browser skill for hosted Checkout and Portal. Use Stripe MCP or CLI reads for object state. Use HTTP/API checks for entitlements.

## Checkout-entry A/B

There is no product experiment framework. A/B here means two real entry paths that must produce the same plan key, price, trial flag, and post-confirm entitlements:

- **Path A:** `/pricing` CTA → `/billing/checkout-preview?plan=<key>` → `POST /checkout` or `POST /billing/checkout`.
- **Path B:** signed-in Free user hits a gated feature, then the upgrade CTA into the same preview.

Mismatch is `FAIL`. A Premium subscriber choosing Plus must land on `/billing/plan-change`, not a second Checkout.

## Execution order

1. Gates: isolated sandbox app, test keys, mapped sandbox prices, webhook secret present, unsigned webhook `400` (missing secret outside testing is `503`), `billing:qa --mode=sandbox`.
2. Pricing UI: Premium £2.99 / £26.91, Plus £4.99 / £44.91, lifetime hidden, guest CTA is Choose plan.
3. Negative checkout: guest, unverified email, abandoned Checkout, declined card `4000000000000002`, duplicate submit.
4. Pay all four SKUs on fresh verified users with `4242424242424242`. Plus paid cases need trial already consumed. Confirm with `GET /api/billing/checkout-status?session_id=` until `checkout_confirmed` and `confirmed`.
5. Access + invoices for each paid SKU. Plus is stored as `pro`.
6. Checkout-entry A/B for each SKU.
7. Plus 7-day trial once per account; second trial refused; trial cancel in Portal.
8. Portal cancel at period end, then resume, on all four SKUs. Accept `cancel_at_period_end=true` **or** `cancel_at` equal to period end.
9. Upgrade Premium → Plus and monthly → yearly. Downgrade Plus → Premium and yearly → monthly. Preview before confirm.
10. Pause if the sandbox Portal exposes it. `status=paused` grants no paid access.
11. Failed renewal if a Test Clock or failing card can be applied; otherwise `BLOCKED` / `NOT EXERCISED`.
12. Self-serve refund on Premium and Plus inside the window: access ends immediately. Then Dashboard full refund on a fresh paid user (webhook revokes) and partial refund (access stays). Lifetime self-serve refund must be refused.
13. Optional `live-readonly`. Live-canary only with approval.
14. Cancel leftover **sandbox** objects created by this run. Write the per-case table and verdict.

## Confirmation rule

After Stripe return:

1. `GET /billing/success?session_id=cs_…` may show “Confirming your plan…”.
2. Poll `GET /api/billing/checkout-status?session_id=` until `checkout_confirmed` is true **and** `confirmed` is true. `checkout_confirmed` means the Session is complete and `paid` or `no_payment_required`. `confirmed` means `hasPaidAccess()`, which includes an active Plus trial.
3. `GET /api/entitlements` and `GET /api/billing/summary` must match the purchased plan.
4. Retrieve the Stripe Checkout Session, Subscription, and Invoice.

Success-page arrival while entitlements are still Free is `FAIL`.

## Report template

```markdown
# Billing lifecycle QA — <run-id>
Mode: sandbox | live-readonly | live-canary
Verdict: PASS | FAIL | INCOMPLETE

| Case | Plan | Path | Status | Evidence |
| --- | --- | --- | --- | --- |
| Pay | premium_monthly | A | PASS | cs_… sub_… |

Blocked / not exercised:
- …

Refund policy observed: self-serve and full webhook refunds end paid access; partial refunds keep access; lifetime stays unresolved
```
