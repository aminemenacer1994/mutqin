# Billing launch readiness — Phase 7

Date: 30 December 2026, 02:20 UTC.  
Environment: local working tree + live/sandbox Stripe MCP reads.  
HEAD: `c86f3759`. Billing Phases 2–6 remain **uncommitted**.  
Policy pin: **Phase 3.5 matrix + catalogue `2` + HEAD `c86f3759` + granular capability map**.  
`mutqin-stripe-03a-plan-access-matrix.md` is absent. `AGENTS.md` is absent; shared rules were read from `docs/00-shared-rules.md`.  
Live Stripe stayed read-only. No deploy, production migration, live Checkout, charge, refund, or Stripe mutation.

**Verdict: NOT READY**

Ready would still not mean deployed. Approval after any material change must reference this revised release/diff, not an earlier checkpoint.

## Policy consumed

Standard individual rules remain Free / Premium / Premium Plus: AI **5/20/unlimited daily**, Find an Ayah **5/10/unlimited daily**, saved sessions **5/10/unlimited total**. Monthly and yearly access are identical. Quota upgrades replace limits without resetting usage. Advertised trial is seven-day Plus only.

Unresolved commercial decisions were not invented: lifetime tier and future £53.82 sales, lifetime refunds, inactive £5.99/£53.91 mappings, tax treatment, AI Recall Mode, session voice-assistant, and production stored tiers.

## Per-phase verification

| Phase | Result | Evidence |
| --- | --- | --- |
| 1 Audit | PASS local / BLOCKED production rows | Catalogue maps nine live IDs by exact ID. Live MCP re-check completed. Production DB and Cloud env not inspected. |
| 2 Catalogue + access | PASS local | `config/catalogue.php` version `2`. `AccessResolver` is the shared UI/API decision. Focused tests passed. |
| 3 Trials + lifecycle | PASS local fixtures | 7-day Plus trial, `cancel_at` with `cancel_at_period_end=false`, pause vs collection pause, grace default 0. Live trial fields remain null. |
| 3.5 Access matrix | PASS local | Independent Phase 6 fixture matches Free/Premium/Plus and monthly/yearly parity. Production UI still shows older CTAs. |
| 4 Checkout + webhooks | FAIL live delivery | Handlers, inbox, signature, and idempotency tests passed. Live endpoint still subscribed to four events only. All 21 subscribed billing events since 9 Dec 2026 have `pending_webhooks=1`. |
| 5 Pricing + UI | PASS local / FAIL production agreement | Local `/pricing` monthly £2.99 / £4.99; yearly £26.91 / £44.91; guest CTA is Choose plan. Production still titles “Free and Pro”, shows Lifetime, and guest “Start free trial”. |
| 6 Migration + regression | PASS local fixtures / BLOCKED production backfill | Phase 6 suite passed. Local dry-run: 84 users, 0 paid, 0 unmapped. Production rows uninspected. |
| 7 Launch readiness | NOT READY | Required live, production, sandbox E2E, and decision checks did not all pass. |

## Phase 7 checks

| Check | Result | Commit / env | Evidence |
| --- | --- | --- | --- |
| One catalogue/resolver | PASS local | working tree | `Catalogue` + `AccessResolver`; entitlements read the resolver. |
| Agreed matrix, reset, trial, grace, proration | PASS local policy / BLOCKED production confirmation | working tree | Daily reset 00:00 UTC. Grace `BILLING_PAYMENT_GRACE_DAYS` default 0. Upgrade `always_invoice`. Production Cloud env unread. |
| Teacher/student/parent isolation | PASS fixtures | PHPUnit | Role switch cannot grant personal paid access. Classroom AI uses teacher allowance. |
| PHPUnit billing/access suite | PASS | local SQLite, fake Stripe keys | **240 passed (1704 assertions)**. Mocked, not live Stripe. |
| JS / lint / build | PASS | local | `billing.test.mjs`, `phase6-capability-distinctions.test.mjs`, `landing-preview-pricing.test.mjs`, `lint:imports`, `npm run build`. |
| Sandbox E2E journey | BLOCKED | sandbox `acct_1Tffi9KHwZ9fhmRp` | Catalogue prices match. Plus trial `sub_1UsBmpKHwZ9fhmRpo2QKDUPz` still `trialing`. No sandbox webhook. Local `.env` is live-mode. Test-clock list/advance unavailable in MCP. |
| Failed payment / pause / lifetime refund journey | BLOCKED live / PASS fixtures | mixed | Fixture coverage exists. Live refunds listed: 0. No paid live lifetime Checkout found. |
| Ownership, duplicate Checkout, signed webhooks | PASS fixtures / FAIL live delivery | mixed | Unsigned POST to `/api/stripe/webhook` returns 400 on local, `mutqin.ai`, and `app.mutqin.ai`. Live delivery still pending. |
| UI/API/Stripe amount agreement | PASS local+Stripe / FAIL production UI revision | mixed | Live prices match £2.99/£26.91 and £4.99/£44.91. Local UI matches. Production UI is not this release. |
| Local backfill dry-run | PASS local / BLOCKED production | local MySQL `mutqin` | Dry-run only. Counts unchanged. Not a production dataset. |
| Live Stripe re-check | PASS read | `acct_1TffhwGnjnR8GCMX` live | Account, 3 products, 9 prices, 4 subscriptions, 22 Checkout sessions, portal, webhook. `has_more=false` except events. |
| Separate sandbox | PASS | sandbox authorized | Live IDs were not copied into the sandbox map. Historical sandbox prices remain unmapped. |
| Effective API version | PASS observed / BLOCKED endpoint pin | live events | Recent live events use `2026-05-27.dahlia`. Endpoint `api_version=null`. App sends no `Stripe-Version` header. MCP schema version is not the app version. |
| Tax | BLOCKED decision | live | `tax_behavior=unspecified`. Observed subscriptions automatic tax off. Tax registrations: none. Do not enable tax from this report. |
| Backup / restore evidence | BLOCKED | production | Laravel Cloud snapshots were not inspected. Local preflight cannot prove a production backup. |
| Release commit | FAIL | git | Billing work is uncommitted on `main` at `c86f3759`. |

## Live Stripe snapshot — 30 December 2026

Account Mutqin `acct_1TffhwGnjnR8GCMX`, `livemode=true`, charges enabled, default currency GBP.

Active prices unchanged: Premium `price_1UZsO6GnjnR8GCMXSV6BF8Ql` £2.99/month and `price_1UZslNGnjnR8GCMX8laCHfmS` £26.91/year; Plus `price_1UkS0BGnjnR8GCMXaOcWCS45` £4.99/month and `price_1UkS0CGnjnR8GCMXpTTT8jqy` £44.91/year; lifetime `price_1UZslOGnjnR8GCMXZhXOb4X6` £53.82 still active. Premium prices still carry legacy `pro_*` metadata. Duplicate product name “Mutqin Premium”: active `prod_VZDCH6E8lREKIy`, archived `prod_VZDCvopZl8MXmZ`.

Four active subscriptions: users 55 and 56 Premium monthly; users 59 and 60 Premium Plus monthly after paid upgrades from Premium. Three have future `cancel_at` with `cancel_at_period_end=false`. Trial fields null. Missing-payment-method behaviour `create_invoice`. Automatic tax off.

Checkout sessions: 22. Four paid Premium monthly subscriptions at £2.99. One paid £5 donation. No paid `pro_lifetime` session. Refunds: 0.

Webhook `we_1UY4mBGnjnR8GCMXLjIsdDpH` → `https://app.mutqin.ai/api/stripe/webhook`. Events remain Checkout completed and subscription created/updated/deleted. `api_version=null`.

Portal `bpc_1UkiKyGnjnR8GCMXA5OOpidJ`: plan updates disabled; one-month pause enabled; `trial_update_behavior=end_trial`; default return/privacy/terms URLs null.

No teacher prices.

### Webhook delivery

`GetEvents` with unsuccessful delivery returned 21 events, `has_more=false`: 4 Checkout completed, 4 subscription created, 13 subscription updated, all `pending_webhooks=1`, created 9 December 2026. Endpoint registration is not success. Production application rows were not inspected, so local grants for users 55/56/59/60 are unknown.

## Capability matrix — expected vs actual

Local actuals come from Phase 6 fixtures and `/pricing`. Production actuals are current live UI, not this uncommitted release.

| Capability | Expected F/P/Plus | Local actual | Production actual |
| --- | --- | --- | --- |
| AI checks daily | 5 / 20 / unlimited | matches fixtures | advertised on current pricing |
| Find an Ayah daily | 5 / 10 / unlimited | matches fixtures | advertised |
| Saved sessions | 5 / 10 / unlimited | matches fixtures | advertised |
| Essential reading/playback/complete hide | all | matches | not re-audited signed-in |
| Advanced hide / join / memory-word cues | Premium+Plus | matches fixtures | compare copy not fully re-checked signed-in |
| Advanced analytics / weak ayahs | Premium+Plus | matches fixtures | advertised |
| Offline reciter downloads | Plus only | matches fixtures | advertised |
| Monthly/yearly parity | identical access | PASS fixtures and local pricing | yearly amounts £26.91 / £44.91 visible |
| 7-day Plus trial | Plus only, eligible accounts | local guest CTA does not advertise trial | guest “Start free trial” still shown |
| Privacy export | NOT IMPLEMENTED | not advertised as paid | not claimed tested |

Missing unadvertised features: privacy export. Unclassified: AI Recall Mode, session voice-assistant. Neither is marked tested.

## Critical blockers

| ID | Blocker | Remediation | Owner |
| --- | --- | --- | --- |
| B1 | Live webhook deliveries pending for all 21 subscribed billing events | Inspect Stripe delivery logs and production app logs. Fix signature/secret/route/5xx cause. Replay only after the cause is fixed and a compatible handler is live. Then reconcile users 55/56/59/60. | Unassigned; monitoring docs name engineering |
| B2 | Live webhook missing invoice, async Checkout, pause/resume, trial ending, refund events | After inbox migration and handlers are deployed, add only the events listed below. Keep existing four events. | Unassigned |
| B3 | Production env, price mappings, webhook secret presence, workers, scheduler, and application subscription rows uninspected | Read Laravel Cloud env names/IDs only. Compare stored tiers for the four live subscriptions. | Unassigned |
| B4 | Billing release is uncommitted | Commit the reviewed working tree. Pin that SHA in the approval. | Unassigned |
| B5 | Lifetime £53.82 still active; tier, future sales, and refund revocation unresolved | Explicit commercial decision. Keep checkout flag off until then. Do not archive the price from this report. | Unassigned |
| B6 | Inactive £5.99/£53.91 mappings unresolved | Keep preserve-stored-tier behaviour. Do not guess Premium vs Plus. | Unassigned |
| B7 | Sandbox E2E incomplete | Isolated test-mode app, sandbox webhook to a non-production URL, synthetic accounts, test-clock advance. Do not point sandbox webhooks at production. | Unassigned |
| B8 | Portal return/privacy/terms URLs null; no `/terms` route exists | Set return URL to the existing billing return path. Set privacy to `https://mutqin.ai/privacy`. Terms URL needs a real terms page or an explicit decision to leave it unset. | Unassigned |
| B9 | Tax treatment undecided | Review intended VAT/tax settings. Do not enable automatic tax from this audit. | Unassigned |
| B10 | Production backup/restore evidence missing | Confirm Laravel Cloud MySQL snapshot and restore path before migrate. | Unassigned |
| B11 | Production `/health` is `degraded` | Confirm scheduler and queue worker heartbeats before relying on webhook drain and reconcile jobs. | Unassigned |

Non-blocking: duplicate Premium product name; legacy `pro_*` price metadata; `mutqin:stripe-provision-live` still keyed to Pro names and must not be used for this rollout; guest production trial CTA; unclassified AI Recall Mode and session voice-assistant.

## Remaining live-change diff

No live change was executed. Placeholders are not executable.

| Object | Env | Current | Proposed | Reason | Prerequisite | Customer impact | Verify | Rollback |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| `we_1UY4mBGnjnR8GCMXLjIsdDpH` | live | 4 events; `api_version=null`; URL `https://app.mutqin.ai/api/stripe/webhook` | Keep URL and API version. Add `checkout.session.async_payment_succeeded`, `checkout.session.async_payment_failed`, `customer.subscription.paused`, `customer.subscription.resumed`, `customer.subscription.trial_will_end`, `invoice.paid`, `invoice.payment_failed`, `invoice.payment_action_required`, `charge.refunded`. Keep the existing four events. | Handlers exist; live endpoint does not receive invoice/pause/trial/refund events | B1 fixed; inbox migration deployed; compatible handlers live | Failed payments and pauses can update access without waiting for hourly reconcile | Sandbox endpoint first; then live delivery success and inbox rows | Restore previous enabled_events list. Do not change `api_version`. |
| `bpc_1UkiKyGnjnR8GCMXA5OOpidJ` | live | return/privacy/terms null; plan updates off; pause on | Set `default_return_url` to the app billing return already used by portal sessions. Set privacy to `https://mutqin.ai/privacy`. Leave plan updates disabled. Terms: **unresolved** | Portal defaults are empty if a session omits return URL | Confirm production `APP_URL` / marketing host | Customers leaving portal land on Mutqin, not a blank default | Create a sandbox portal session, then a live non-billing portal open | Restore null URLs |
| Catalogue / prices | live | Existing IDs and amounts | No price create, archive, or reprice | Prefer existing prices | none | none | Recheck IDs/amounts | none |
| App env mappings | production | **uninspected** | Confirm `STRIPE_PRICE_PREMIUM_*`, `STRIPE_PRICE_PREMIUM_PLUS_*`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_SECRET_KEY`, `BILLING_LIFETIME_ENABLED=false`, `MUTQIN_UNRESTRICTED_SUBSCRIPTION=false`. Secret names only. | Checkout and webhook verification | Cloud env read | Wrong IDs would sell or grant the wrong plan | Compare IDs to this report; do not print secrets | Restore previous env names/values from Cloud history |
| Tax / Trial Offers / portal plan changes | live | tax unspecified; Trial Offers unused; plan updates off | No change | Unresolved / previously decided off | commercial/tax decision | enabling tax or portal plan changes would alter charges and trials | n/a | n/a |

Do not run `mutqin:stripe-provision-live` for this rollout. It looks up Pro product names and can write secrets.

Sandbox validation required before each live change: same event list and portal fields on `acct_1Tffi9KHwZ9fhmRp`, delivered to a non-production URL, with mapped sandbox price IDs only.

## Deployment runbook

Status: prepared, **not executed**. Commands below exist in this repository. Laravel Cloud dashboard clicks are labelled unverified.

Pinned policy: Phase 3.5 + catalogue `2` + granular map. Release SHA: **not available until B4**. Rollback target: current production, which does not contain this working tree.

1. Resolve B1–B11. Record the new release SHA, Cloud snapshot ID, and current production SHA.
2. On Laravel Cloud, confirm env names: `STRIPE_SECRET_KEY`, `STRIPE_WEBHOOK_SECRET`, `STRIPE_PRICE_PREMIUM_MONTHLY`, `STRIPE_PRICE_PREMIUM_YEARLY`, `STRIPE_PRICE_PREMIUM_PLUS_MONTHLY`, `STRIPE_PRICE_PREMIUM_PLUS_YEARLY`, `BILLING_LIFETIME_ENABLED`, `MUTQIN_UNRESTRICTED_SUBSCRIPTION`. Confirm HTTPS `https://mutqin.ai` and `https://app.mutqin.ai/api/stripe/webhook`. Confirm scheduler and queue worker. Do not print secret values.
3. Compatible order:
   - Build assets: `npm ci && npm run build` (also in `scripts/deploy/production-release.sh`).
   - `php artisan mutqin:deploy-preflight`
   - `php artisan migrate --force`  
     Pending billing migrations: `2026_12_29_234000_create_billing_records_and_access_grants`, `2026_12_29_235900_add_subscription_lifecycle_columns`, `2026_12_30_010600_expand_stripe_webhook_event_inbox`.
   - `php artisan mutqin:billing-backfill --dry-run`  
     Local expected counts are not production counts. Production dry-run must show unmapped IDs, paid/lifetime counts, and unchanged assessments/sessions/usage.
   - Apply backfill only after dry-run review: `php artisan mutqin:billing-backfill`
   - `php artisan queue:restart`
   - Confirm scheduler runs `mutqin:stripe-webhook-drain` every minute and `mutqin:stripe-reconcile` hourly.
   - Refresh config/cache as the host requires: `php artisan config:cache` after env confirmation. Unverified on Cloud.
4. Apply reviewed Stripe event/portal changes only after the new handlers are live. Preserve current subscriber access. Do not migrate customers or reset trials.
5. Non-charging smoke: `/pricing` amounts and matrix, guest trial CTA absent unless eligible, unsigned webhook 400, `/health`, read-only `php artisan mutqin:stripe-reconcile --dry-run`. Any real-money charge needs separate authorisation.
6. Monitor immediately, 24–72 hours, and through the next renewal: webhook pending/fail count, inbox lag, job backlog, billing/access mismatches, quota errors. Stop rollout if any paid user is Free, any Free user receives Plus payloads, prices diverge, or webhook pending stays above 0 after the delivery fix. Numeric lag/error budgets are **not in policy** and need an owner decision.

Post-deploy snapshot: re-read the exact Free/Premium/Plus matrix from `GET /api/entitlements` for synthetic Free, Premium, Plus, trial, cancelled-at-period-end, and teacher-role accounts. Stop if any row disagrees.

## Rollback

**Code:** redeploy the previous production SHA. Keep the new webhook inbox table if events have already been stored. After rollback, run reconcile against current Stripe state. Do not replay live events until handlers match.

**Schema/backfill:** production `migrate:rollback` is prohibited. The three billing migrations are additive. Access can fall back to user columns if grant tables are unused. Do not restore an old database over later payments. If a restore is required, restore a snapshot to a new cluster, reconcile Stripe, then cut over.

**Stripe config:** restore the previous webhook event list and portal URLs. Do not change API version. Intervening invoices and cancellations stay in Stripe; recover them with `mutqin:stripe-reconcile` and webhook drain, not by deleting transactions.

## What was verified / unverified

Verified: local catalogue/resolver/matrix tests; lint/build; local pricing desktop/mobile monthly amounts; live and sandbox Stripe inventories; live price IDs and amounts; live webhook event list and pending deliveries; portal configuration; unsigned webhook rejection; local backfill dry-run.

Unverified: production Cloud env; production application billing rows; production webhook logs; Laravel Cloud backups; sandbox webhook delivery; test-clock renewal; signed-in production Plan & billing; tax compliance.

No live changes were performed.

## Phase 8 follow-up — 30 December 2026, 02:10 UTC

Phase 8 read-only preflight is recorded in `docs/billing-live-rollout.md`. Verdict remains **NOT READY**. Live Stripe objects and the 21 pending billing webhook deliveries were re-read and unchanged. Production health is still `degraded`. No release SHA was approved. No deploy or live Stripe mutation was performed. Phase 8 status: **BLOCKED/PARTIALLY APPLIED**.
