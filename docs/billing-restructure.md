# Billing restructure checkpoint

Shared record for the billing restructure. Later phases should read only the sections they need.

**Phase 1 status:** repository audit recorded. Live Stripe MCP re-check completed on 30 December 2026. Sandbox IDs listed the same day.

**Phase 2 status:** canonical catalogue, billing facts, grants, resolver, and access enforcement implemented. Focused checks passed. Live MCP re-check completed. Sandbox IDs listed. A later sandbox catalogue rebuild mapped new test price IDs.

**Phase 3 status:** trials and subscription lifecycle implemented. Focused checks passed. Trial consumption is now confirmed-trial, not Checkout start. Sandbox IDs listed.

**Phase 3.5 status:** individual plan access matrix enforced. Focused checks passed.

**Phase 4 status:** checkout, webhook inbox, and reconciliation implemented. Fixture checks passed. Sandbox catalogue rebuilt with new price IDs. Sandbox Checkout, paid Premium, and Plus trial exercised. Stop for the user before Phase 5.

**Phase 5 status:** pricing cards, feature locks, and Plan & billing UI implemented from catalogue version `2` and the Phase 3.5 matrix. Focused checks passed. Stop for the user before Phase 6.

**Phase 6 status:** migration dry-run, granular regression fixtures, and handoff recorded. Focused checks passed. Live Stripe stayed read-only. Stop for the user before Phase 7.

**Phase 7 status:** launch readiness recorded in `docs/billing-launch-readiness.md`. Verdict **NOT READY**. Live Stripe stayed read-only. No deployment.

**Phase 8 status:** rollout tooling and approval recorded (`docs/billing-controlled-rollout-approval.md`, `mutqin:stripe-billing-rollout`, `scripts/billing/controlled-rollout.sh`). Release SHA `9234c510`. Live Stripe writes remain **blocked until deploy + B1** (webhook secret). Sandbox portal URLs applied on `acct_1Tffi9KHwZ9fhmRp`.

**Phase 9 status:** QA runner in `docs/billing-qa-agent.md`. Mocked sandbox PHPUnit passed. Live-readonly still **INCOMPLETE** until production deploy and sandbox webhook E2E.

Date: 30 December 2026.

## How to read this file

- Stripe facts below come from the dated live snapshot supplied with Phase 1, plus the 30 December 2026 live and sandbox MCP reads.
- Live Stripe stayed read-only. Sandbox catalogue objects were created later so Checkout could use current Premium / Premium Plus amounts. Live IDs were not copied into the sandbox.
- Local `.env` is live-mode (`sk_live_` / `pk_live_`). Those keys were not used to query Stripe. MCP OAuth was used instead.
- `AGENTS.md` is absent. Shared rules were read from `docs/00-shared-rules.md`.
- Installed billing stack is a custom Laravel HTTP client, not Laravel Cashier.

## Phase status

| Phase | Status |
| --- | --- |
| 1 Audit | Recorded; live MCP re-check completed; sandbox IDs listed |
| 2 Catalogue + access | Implemented; focused checks passed; live IDs re-verified; sandbox IDs listed |
| 3 Trials + lifecycle | Implemented; trial consumption resolved to confirmed trial; sandbox IDs listed |
| 3.5 Access matrix | Implemented; focused checks passed |
| 4 Checkout + webhooks | Implemented; fixture checks passed; sandbox catalogue rebuilt and Checkout paid |
| 5 Pricing + locks + billing UI | Implemented; focused checks passed |
| 6 Migration + regression + handoff | Implemented; focused checks passed; live re-check completed |
| 7 Launch readiness | Recorded; **NOT READY**; live re-check completed; no deploy |
| 8 Live rollout | **BLOCKED/PARTIALLY APPLIED**; read-only preflight; no live writes |
| 9 Exact access QA | Runner implemented; mocked sandbox passed; live-readonly mismatch; **INCOMPLETE** |

## Audit limitations

- Live Stripe MCP re-check on 30 December 2026 listed account, products, prices, subscriptions, Checkout sessions, portal, and webhook. No live mutations.
- The 29 December 2026 snapshot is copied below as supplied and matched the live re-check for products, prices, subscriptions, portal, and webhook.
- Payment history, webhook deliveries, account retry/tax settings, and application DB grants were not inspected.
- Mutqin sandbox `acct_1Tffi9KHwZ9fhmRp` is authorized. Historical sandbox prices were listed first and left unmapped. A later rebuild created new Premium / Premium Plus products and prices, which were mapped by exact ID.
- Effective webhook API version is unknown. Endpoint `api_version=null` in the snapshot is not the app version. The app sends no `Stripe-Version` header.
- Production Laravel Cloud env was not inspected. Local `.env` price IDs were used only to resolve `config/billing.php`.

## Installed Stripe integration

| Item | Evidence |
| --- | --- |
| SDK | None. `composer.json` has neither `laravel/cashier` nor `stripe/stripe-php`. |
| Client | `app/Services/Billing/StripeApi.php` and `BillingController::stripeRequest()` call `https://api.stripe.com/v1` with the secret key. |
| Request API version | Not pinned. No `Stripe-Version` header. Effective version is the account default until proven otherwise. |
| Webhook URL | `POST /api/stripe/webhook` |
| Signature | HMAC SHA-256, 300s tolerance. Secret required outside `testing`. |
| Webhook API version | Unknown. Snapshot endpoint `api_version=null`. |

Do not upgrade API/billing mode or adopt Trial Offers in later phases unless explicitly decided.

## Live Stripe snapshot — 29 December 2026

Copied from the Phase 1 brief. Read-only MCP audit of Mutqin (`acct_1TffhwGnjnR8GCMX`). Six list queries completed with `has_more=false`: 3 products, 5 active prices, 4 inactive prices, 4 subscriptions, 1 portal configuration, 1 webhook endpoint. No live changes made.

This session did **not** repeat that MCP audit.

### Active prices

| Stripe / metadata label | GBP | Interval | Live price ID |
| --- | --- | --- | --- |
| premium_plus_yearly | £44.91 | year | `price_1UkS0CGnjnR8GCMXpTTT8jqy` |
| premium_plus_monthly | £4.99 | month | `price_1UkS0BGnjnR8GCMXaOcWCS45` |
| pro_lifetime | £53.82 | one-time | `price_1UZslOGnjnR8GCMXZhXOb4X6` |
| pro_yearly | £26.91 | year | `price_1UZslNGnjnR8GCMX8laCHfmS` |
| Mutqin Pro monthly | £2.99 | month | `price_1UZsO6GnjnR8GCMXSV6BF8Ql` |

Premium product: `prod_VZDCH6E8lREKIy`. Premium Plus: `prod_Vm00vPSdUyL84g`. Archived product also named “Mutqin Premium”: `prod_VZDCvopZl8MXmZ`.

Current Premium prices keep legacy `pro_*` names/metadata. Observed subscription metadata says `premium_monthly`. Both tiers’ subscription descriptions still say “Pro”. Map IDs explicitly. Never map display names.

### Inactive legacy prices

| Metadata label | GBP | Interval | Live price ID |
| --- | --- | --- | --- |
| premium_yearly | £17.99 | year | `price_1UY4m3GnjnR8GCMXVLwuQOx4` |
| premium_monthly | £9.99 | month | `price_1UY4m2GnjnR8GCMXwdZmzBoU` |
| pro_yearly | £53.91 | year | `price_1UY4m1GnjnR8GCMXeNk1veNH` |
| pro_monthly | £5.99 | month | `price_1UY4m0GnjnR8GCMXlzedCo7N` |

### Snapshot findings that later phases must handle

- Lifetime `pro_lifetime` £53.82 is still active. Subscription inventory cannot prove lifetime purchases.
- Four subscriptions, all active: 2 Premium monthly, 2 Premium Plus monthly. Three have future `cancel_at` matching item period ends while `cancel_at_period_end=false`.
- Recurring price trial days and observed subscription trial fields were null. That does not prove the app never offers Checkout trials.
- Missing-payment-method trial behaviour observed as `create_invoice`.
- Sole webhook: `https://app.mutqin.ai/api/stripe/webhook`, events `checkout.session.completed` and subscription created/updated/deleted only.
- Portal `bpc_1UkiKyGnjnR8GCMXA5OOpidJ`: invoices, payment-method/customer updates, period-end cancel, one-month pause. Plan updates disabled. Default return/privacy/terms URLs null.
- No teacher-tier products/prices. Free need not have a Stripe product.
- Prices `tax_behavior=unspecified`. Observed subscriptions have automatic tax disabled.

## Repository price mapping (local `.env`, 29 December 2026)

Catalog amounts in `config/plans.php`: Premium £2.99 / £26.91 / lifetime £53.82; Premium Plus £4.99 / £44.91 / lifetime £89.82. Yearly is 25% off. Lifetime checkout flag `BILLING_LIFETIME_ENABLED=false`. Annual enabled.

Resolved with current local env (legacy-specific env vars unset):

| Live price ID | Intended plan | Resolved `planKeyForPrice()` | Resolved tier |
| --- | --- | --- | --- |
| `price_1UZsO6GnjnR8GCMXSV6BF8Ql` (£2.99 Premium month) | `premium_monthly` | `legacy_premium_monthly` | **pro** |
| `price_1UZslNGnjnR8GCMX8laCHfmS` (£26.91 Premium year) | `premium_yearly` | `legacy_premium_yearly` | **pro** |
| `price_1UkS0BGnjnR8GCMXaOcWCS45` | `premium_plus_monthly` | `premium_plus_monthly` | pro |
| `price_1UkS0CGnjnR8GCMXpTTT8jqy` | `premium_plus_yearly` | `premium_plus_yearly` | pro |
| `price_1UZslOGnjnR8GCMXZhXOb4X6` (£53.82 lifetime) | unresolved | `premium_lifetime` | premium |
| `price_1UY4m2GnjnR8GCMXwdZmzBoU` (£9.99 legacy Premium month) | `legacy_premium_monthly` (tier pro by config comment) | **UNMAPPED** | — |
| `price_1UY4m3GnjnR8GCMXVLwuQOx4` (£17.99 legacy Premium year) | `legacy_premium_yearly` | **UNMAPPED** | — |
| `price_1UY4m0GnjnR8GCMXlzedCo7N` (£5.99 legacy Pro month) | unresolved | `premium_monthly` | premium |
| `price_1UY4m1GnjnR8GCMXeNk1veNH` (£53.91 legacy Pro year) | unresolved | `premium_yearly` | premium |

Cause: `legacy_premium_*`.`price_id` falls back to `STRIPE_PRICE_PREMIUM_*`. `planKeyForPrice()` returns the first matching plan key. Sync prefers price ID over subscription metadata.

Local env also sets `STRIPE_PRICE_PRO_MONTHLY` / `YEARLY` / `LIFETIME` to the current Premium monthly, Premium yearly, and lifetime IDs.

**Do not treat this as a production DB finding.** Application rows were not inspected. If production env matches local fallbacks, new Premium checkouts can be stored as Premium Plus. Confirm env + live rows before changing access.

## Catalog feature matrix

Source of truth for intended allowances: `config/plans.php`. Runtime meters also read `config/billing.php` `limits`. Daily meters reset at 00:00 UTC. Saved sessions are capacity, not daily.

`null` means unlimited. Stored tier `pro` means Premium Plus.

| Feature | Free | Premium | Premium Plus | Reset | Trial | Evidence |
| --- | --- | --- | --- | --- | --- | --- |
| AI checks | 5/day | 20/day | unlimited | daily UTC | Plus trial = Plus | catalog; `UserAiReciteUsageService`; token + assessment consume |
| Find an Ayah | 5/day | 10/day | unlimited | daily UTC | Plus trial = Plus | `POST /api/billing/find-ayah` |
| Saved sessions | 5 | 10 | unlimited | capacity | Plus trial = Plus | `POST /api/state` |
| Translation / transliteration | yes | yes | yes | — | — | catalog; foundation tests |
| Word-by-word | no | yes | yes | — | follows paid tier | Quran proxy strips word glosses |
| Memorisation level | essential | advanced | advanced | — | follows paid tier | catalog; UI techniques |
| Analytics | basic | advanced | advanced | — | follows paid tier | `GET /api/analytics/advanced` |
| Weak-ayah insights (progress) | locked | advanced analytics | advanced | — | follows Premium+ | `IndividualProgressService` |
| Weak-spots history API | no | **no (`plan:pro`)** | yes | — | Plus | `GET /api/memorisation/weak-spots` |
| Offline audio download | no | no | yes | 7-day playback grace after Plus ends | Plus trial | `plan:pro` download route |
| Achievements | all | all | all | — | — | catalog; earn/present services (not a plan differentiator) |
| Reports basic PDF | yes | yes | yes | — | — | `IndividualReportService` |
| Reports advanced PDF / CSV / complete progress | no | yes | yes | — | follows Premium+ | export API |
| Reports all achievements | no | no | yes | — | Plus trial | content filter |
| Hifz plan write | no | yes | yes | — | follows Premium+ | `PUT/DELETE /api/hifz-plan` `plan:premium` |
| Adaptive assessment | no | yes | yes | — | follows Premium+ | `plan:premium` |
| Practice-plan retest | no | no | yes | — | Plus | `plan:pro` |
| Teacher-assigned AI | n/a | n/a | n/a | daily on teacher | n/a | teacher/institution allowance, default 20/day |

Complimentary, referral Pro, admin grants, super-admin, preview sandbox, and teacher beta are separate from Stripe rows. Teacher/institution audiences inherit the member’s individual plan unless `plans.audiences.*.plan` is set. No teacher student-count Stripe tiers. Parent access is relationship-based; the child’s plan applies to the child.

### Current enforcement bypass

`config/mutqin.php` hardcodes `'unrestricted_subscription' => true`. Comment: all authenticated learners receive the full feature set. `phpunit.xml` sets `MUTQIN_UNRESTRICTED_SUBSCRIPTION=false`, but config ignores env. `.env` also has that env var false. While the flag is true, `plan:` middleware, meters, and `EntitlementService` overrides grant Plus-level access.

This is current tree behaviour, not a Phase 1 code change. Restoring paid gates is a later decision. Do not invent a launch date.

## Trials, grace, cancel, proration, portal, tax

| Topic | Verified repository rule | Unresolved |
| --- | --- | --- |
| Trial eligibility | Premium Plus only, 7 days, once per account. Super-admin excluded. Prior trial markers or existing `stripe_subscription_id` exclude. | Snapshot saw no Stripe trial fields on current prices/subs. |
| Trial start | Checkout sets `subscription_data[trial_period_days]` and `payment_method_collection=always`. Stripe creates the trial subscription only after Checkout completes. | Resolved 30 December 2026: consume `premium_plus_trial_used_at` on confirmed trial, not Checkout start. |
| Trial end | Access follows stored `trialing` + period/trial timestamps. Missing payment method is not assumed to cancel. | Confirm Dashboard/Checkout end behaviour against `create_invoice`. |
| Payment grace | `BILLING_PAYMENT_GRACE_DAYS` default 0. `past_due` keeps access through period end + grace. | Local env leaves grace unset. |
| Cancel | App stores only `cancel_at_period_end`. `cancel_at` / item period ends are unread. `canceled` + `cancel_at_period_end` keeps access until stored period end. | Live subs use `cancel_at` with `cancel_at_period_end=false`. |
| Period dates | Sync reads subscription-level `current_period_*`. | Basil+ moved those fields to items. Effective API version unknown. |
| Pause | `paused` does not grant paid access. Portal snapshot allows one-month pause. | Access during pause needs an explicit rule and tests. |
| Upgrade | Immediate Stripe proration, `always_invoice`, `pending_if_incomplete`. New tier waits for payment. | Portal cannot change plans. In-app checkout route is the upgrade path. |
| Downgrade | Subscription schedule at period end; local scheduled plan fields. | Relies on subscription-level period end. |
| Lifetime | One-time Checkout `mode=payment`. Status `lifetime`. Later subscription webhooks do not revoke. No refund handler. Checkout off unless flag enabled. | Whether the live £53.82 offer stays purchasable; which tier historical buyers hold. |
| Tax | App sets no automatic tax. | Account tax settings unverified. Do not enable tax automatically. |
| Teacher/beta | Beta host can block checkout and grant complimentary feature paths. Beta AI daily default 5. | Do not invent paid teacher prices. |

## Implementation paths

| Path | Role |
| --- | --- |
| `config/plans.php` | Feature catalog, trials, audiences |
| `config/billing.php` | Checkout plans, price IDs, meters, lifetime/annual flags |
| `config/mutqin.php` | `unrestricted_subscription`, teacher beta, assigned AI |
| `app/Http/Controllers/BillingController.php` | Checkout, portal, webhook |
| `app/Services/Billing/StripeSubscriptionSync.php` | Price → plan/tier, lifetime grant |
| `app/Support/Billing/SubscriptionAccess.php` | Paid access |
| `app/Services/Billing/EntitlementService.php` | Catalog decisions |
| `app/Services/Billing/SubscriptionEntitlement.php` | Meters, teacher AI, beta overlay |
| `app/Services/Billing/SubscriptionPlanChange.php` | Upgrade/downgrade |
| `routes/web/app.php`, `routes/api.php` | Checkout, portal, webhook, gated APIs |

## Tests

PHPUnit uses in-memory SQLite and fake Stripe keys. Tests load local `.env` price IDs unless a test overrides config.

**Current tree** (`unrestricted_subscription=true`): focused billing/entitlement filter **22 failed, 86 passed**. Failures match the bypass: free users receive Premium/Plus gates and unlimited meters.

**Diagnostic only:** same filter with the flag temporarily forced false, then restored to `true`. **2 failed, 106 passed.**

Remaining failures with gates on:

1. `BillingWebhookTest::test_webhook_deduplicates_replayed_events` expects `premium_monthly` metadata to store tier `pro`. Sync stores `premium`.
2. `SubscriptionBillingTest::test_pricing_and_billing_pages_include_the_public_plans` expects profile copy `View plans`. Current profile views do not contain that string.

No sandbox integration tests. No live Stripe calls.

## Decisions recorded (no new commercial rules)

- Keep Free / Premium / Premium Plus as the personal catalog. Stored `pro` remains Premium Plus.
- Map entitlements by explicit price ID. Display names and Stripe descriptions are not policy.
- Preserve valid paid, complimentary, lifetime, teacher-linked, and beta access until a later phase inspects rows.
- Lifetime stays a one-time grant, not a subscription. Do not silently remove the live lifetime price.
- Teacher student-count limits stay operational caps, not Stripe tiers.
- Do not enable Stripe Tax, Trial Offers, or portal plan changes from this audit.
- Block only unresolved **new** purchase paths. Lifetime checkout is already off via flag.

## Unresolved decisions

1. Live and sandbox Stripe MCP are connected. Sandbox IDs are listed. Canonical mapping of those sandbox prices, and any sandbox catalogue rebuild, remain unresolved.
2. Confirm production env price IDs and whether current Premium subscribers are stored as `premium` or `pro`.
3. Correct mapping for current Premium IDs vs `legacy_premium_*` fallback, without changing contractual access.
4. Explicit mappings for inactive £9.99/£17.99 and £5.99/£53.91 prices.
5. Lifetime: keep purchasable or not; reconcile successful payments/refunds with app grants; decide Premium vs Plus for `pro_lifetime`.
6. Whether paid gates should remain bypassed by hardcoded `unrestricted_subscription=true`.
7. Weak-ayah history: catalog/UI say Premium; API requires Plus.
8. README says Free includes Focus, Blur, Talqin, and that AI checks need a paid plan. Catalog gives Free 5 AI checks; UI allows Focus/Talqin on Free and gates Blur as Premium.
9. Cancellation: honour `cancel_at` and item period ends; add fixtures for the live shape.
10. Pause semantics while portal pause is enabled.
11. Webhook events to add, with handlers/tests: invoice paid/failed/action-required, async Checkout, trial ending, pause/resume. Handler already understands invoice paid/failed and async lifetime success, but the live endpoint is not subscribed to them. `mutqin:stripe-provision-live` also omits invoice events.
12. Effective Stripe API version for requests and the webhook endpoint.
13. Portal return/privacy/terms URLs; local `STRIPE_PORTAL_CONFIGURATION_ID` is unset, so sessions use the account default configuration.
14. Tax registrations/obligations.
15. Trial consumption resolved on 30 December 2026: confirmed Stripe trial, not Checkout start. Existing consumed markers are not reset.

## Proposed live Stripe changes (not executed)

None executed. Later phases may propose, after MCP re-check:

- Add missing webhook events only with matching handlers/tests.
- Set portal return URL / policy links if still null.
- Do not archive or deactivate `pro_lifetime` until the lifetime decision is made.
- Do not enable automatic tax from this audit.

## Changed paths this phase

- `docs/billing-restructure.md` (this checkpoint)

No application code, price, or live Stripe object was changed.

## Blockers

- Stripe MCP not available in this session.
- No sandbox connection.
- Effective webhook/request API version unknown.
- Production env and application subscription rows not inspected.
- Lifetime purchase/refund reconciliation not done.

## Phase 2 — catalogue, grants, resolver, enforcement

Date: 29 December 2026. Custom Laravel Stripe client reused. No Cashier. No live Stripe mutations. Live keys were not used.

### Decisions (no new commercial rules)

- Canonical plans: `free`, `premium`, `premium_plus`. Stored tier `pro` remains Premium Plus.
- Catalogue version `1` maps the nine Phase 1 live price IDs by exact ID. Test/sandbox map is empty. Live IDs were not copied into a sandbox.
- Current Premium `price_1UZsO6…` / `price_1UZslN…` → Premium. Premium Plus monthly/yearly → Premium Plus.
- Inactive £9.99 / £17.99 (`legacy_premium_*`) keep the existing repository contract: Premium Plus.
- Lifetime `price_1UZslO…` and inactive £5.99 / £53.91 stay **unresolved tier**. Resolver preserves stored paid/lifetime rights. No guessed Premium vs Plus.
- Lifetime remains a one-time grant with no artificial expiry. Checkout stays flag-gated. Live lifetime price was not archived.
- Trial is a billing state with clock `subscription_trial`. Purchased plan is not relabelled as trial.
- Overlapping grants take the highest plan in the same scope. Quotas are not added. Complimentary/trial/beta do not rewrite Stripe billing facts.
- Same-price webhook sync keeps a higher stored tier so unresolved or previously mis-mapped rows are not silently downgraded.
- `cancel_at` equal to the item/subscription period end is stored as period-end cancellation, matching the live snapshot shape.
- `MUTQIN_UNRESTRICTED_SUBSCRIPTION` is now read from env (default false). Tests force gates on. Production Cloud env was not inspected.
- Teacher/beta complimentary access stays a scoped grant. No paid teacher prices were invented.
- Pause semantics, tax, Trial Offers, and portal plan changes were not changed.

### Price map used

| Live price ID | Canonical plan | Notes |
| --- | --- | --- |
| `price_1UZsO6GnjnR8GCMXSV6BF8Ql` | premium | current monthly |
| `price_1UZslNGnjnR8GCMX8laCHfmS` | premium | current yearly |
| `price_1UkS0BGnjnR8GCMXaOcWCS45` | premium_plus | current monthly |
| `price_1UkS0CGnjnR8GCMXpTTT8jqy` | premium_plus | current yearly |
| `price_1UZslOGnjnR8GCMXZhXOb4X6` | unresolved | lifetime; preserve stored grant |
| `price_1UY4m2GnjnR8GCMXwdZmzBoU` | premium_plus | inactive £9.99; existing Plus contract |
| `price_1UY4m3GnjnR8GCMXVLwuQOx4` | premium_plus | inactive £17.99; existing Plus contract |
| `price_1UY4m0GnjnR8GCMXlzedCo7N` | unresolved | inactive £5.99; preserve stored tier |
| `price_1UY4m1GnjnR8GCMXeNk1veNH` | unresolved | inactive £53.91; preserve stored tier |

### Implementation paths

| Path | Role |
| --- | --- |
| `config/catalogue.php` | Versioned plans and exact price IDs |
| `app/Support/Billing/Catalogue.php` | ID lookup; never names/amounts |
| `billing_records` / `access_grants` | Billing facts vs scoped grants |
| `app/Services/Billing/BillingProjector.php` | Projects user columns into facts/grants |
| `app/Services/Billing/AccessResolver.php` | One decision for UI and API |
| `EntitlementService`, `SubscriptionAccess`, `/api/entitlements` | Read the resolver |
| `UsageService` / Find an Ayah | Atomic consume; durable idempotency |

Personal and classroom scopes stay isolated. Assigned classroom AI uses the teacher allowance, not personal Premium Plus. Platform switching does not grant personal Plus.

### Tests

Focused PHPUnit (in-memory SQLite, fake Stripe keys):

- `CataloguePriceMappingTest`, `AccessResolverPhase2Test`, `SubscriptionAccessTest`, `SubscriptionFoundationTest`
- `BillingWebhookTest`, `SubscriptionBillingTest`, `SubscriptionTierEnforcementTest`, `CoreFeatureEnforcementTest`
- `SavedSessionSyncQuotaTest`, `BillingCheckoutTest`, `BillingLifecyclePhase4Test`, `HifzPlanTest`
- `IndividualProgressTest`, `IndividualAccountSeparationTest`, `Mutqin20AuditFixesTest`, `Phase6SubscriptionAdministrationTest`
- `SubscriptionLifecycleStateTest`, `UserAiReciteLifetimeLimitTest`, `BillingInvoicesApiTest`

Result: **156 passed**. Earlier combined focused run was 144 passed; extra lifecycle files then 12 passed. After the missing-table fallback, the core subset was re-run: **69 passed**.

Browser: `/pricing` rendered Free / Premium / Premium Plus. `/profile?legacy=1` redirected guests to login. Signed-in profile **View plans** is covered by feature tests. Local live DB was not migrated in this session.

Stripe MCP and sandbox were blocked at that phase close. Live MCP was re-checked on 30 December 2026. Sandbox remains blocked.

### Changed paths this phase

- `config/catalogue.php`, `config/billing.php`, `config/mutqin.php`
- `app/Support/Billing/Catalogue.php`, `app/Support/Billing/SubscriptionAccess.php`
- `app/Services/Billing/AccessResolver.php`, `BillingProjector.php`, `EntitlementService.php`, `StripeSubscriptionSync.php`, `SubscriptionEntitlement.php`, `UsageService.php`
- `app/Models/BillingRecord.php`, `AccessGrant.php`, `FeatureUsageIdempotency.php`, `User.php`
- `database/migrations/2026_12_29_234000_create_billing_records_and_access_grants.php`
- `app/Http/Controllers/Api/Billing/EntitlementController.php`
- `app/Jobs/ProcessAcousticTajweedAssessmentJob.php`
- `resources/views/partials/individual-account-body.blade.php`
- `tests/Unit/CataloguePriceMappingTest.php`, `tests/Feature/AccessResolverPhase2Test.php`, `tests/Feature/BillingWebhookTest.php`, `tests/TestCase.php`
- `docs/billing-restructure.md`

### Blockers carried forward

- Stripe MCP was unavailable in that phase; live objects were re-listed on 30 December 2026.
- No sandbox connection; live IDs must not be copied into test mode.
- Production env, application subscription rows, and lifetime purchase/refund reconciliation still uninspected.
- Lifetime tier and inactive £5.99/£53.91 mappings remain unresolved.
- Weak-spots history API still requires Plus while catalog/UI say Premium.
- Pause access rule still unresolved.
- Migration must be applied before persisted grant tables are used; resolver falls back to user columns if tables are absent.

## Phase 3 — trials and subscription lifecycle

Date: 29 December 2026. Custom Laravel Stripe client reused. No Cashier. No live Stripe mutations. Live keys were not used. Local `.env` remains live-mode.

### Decisions (no new commercial rules)

- Access follows the Phase 3 state table. Complimentary, lifetime, and beta grants survive an ended, unpaid, or paused Stripe subscription. Data is retained.
- Cancellation uses `cancel_at`, `cancel_at_period_end`, and item period dates. `canceled_at` alone does not end access. The live shape `cancel_at` = item period end with `cancel_at_period_end=false` keeps access until that clock and is labelled cancellation scheduled.
- Trial remains Premium Plus, 7 days, once per account. Eligibility is server-side. Refresh, role change, repeat checkout, and plan change do not reset `premium_plus_trial_used_at`. Super-admin is excluded. Consumption is on confirmed Stripe trial timestamps, not Checkout start.
- Trial end with a missing payment method follows the observed `create_invoice` behaviour: the resulting subscription/invoice status decides access. Automatic cancellation is not assumed. Checkout still sets `payment_method_collection=always`.
- Failed renewal uses `BILLING_PAYMENT_GRACE_DAYS` (default 0). The first `past_due` write stores `subscription_grace_ends_at`. Later retries do not move that expiry.
- Subscription pause (`status=paused`) grants no paid access. Collection pause (`pause_collection`) is stored separately and does not by itself end an active paid period.
- Unknown price/status is flagged `needs_reconcile`. Established stored tier is kept. No highest-tier fallback.
- Plan changes require an in-app preview of amount, effective date, and proration, then confirmation. Portal plan updates stay disabled. Upgrades still use `always_invoice` + `pending_if_incomplete` and grant the new tier only after payment. Downgrades stay at period end. An open remote subscription blocks a second Checkout.
- Beta expiry stays a beta clock. It is not converted into a paid subscription.
- Redirects and incomplete sessions still grant nothing.

### Lifecycle interfaces for Phase 4

| Interface | Role |
| --- | --- |
| `SubscriptionAccess` | Paid-access clocks, cancel_at, grace, pause |
| `SubscriptionLifecycle::payload()` | UI/API state, policy state, access end |
| `AccessResolver` `lifecycle` / `trial` | Same decision for entitlements |
| `TrialEligibility` | Server-side trial gate |
| `POST /api/stripe/webhook` | Existing events plus invoice action-required, pause/resume, trial_will_end if delivered |
| `GET/POST /billing/plan-change` | Preview then confirm |
| `billing_records` lifecycle columns | Facts for later webhook/ops work |

Live webhook subscription is still Checkout + subscription created/updated/deleted only. Handlers exist for invoice paid/failed/action-required; adding those events live is a later proposal.

### Copy requirements for Phase 5

- Show exact trial expiry and the subsequent charge or invoice outcome, including missing payment method.
- Show scheduled cancellation from `cancel_at` / item period end, not only `cancel_at_period_end`.
- Explain pause vs collection pause. Do not promise paid access during subscription pause.
- Plan-change preview: amount due now, proration, effective date, confirm. State that the portal cannot change plans.
- Downgrade: recordings, sessions, and student records stay; new saves and paid-only tools follow the lower plan.
- Pending/incomplete: payment action required; returning from Checkout is not confirmation.

### Tests

Focused PHPUnit (in-memory SQLite, fake Stripe keys): Phase 2 set plus `BillingLifecyclePhase3Test`.

Result: **169 passed**. Includes `cancel_at` with `cancel_at_period_end=false` and item dates, portal pause, collection pause, missing-payment-method trial end, grace not restarted, preview-before-confirm, duplicate Checkout block, and downgrade data retention.

Browser: `/pricing` still rendered Free / Premium / Premium Plus. Guest `/billing/plan-change` redirected to login. Signed-in preview against live Stripe was not run.

Stripe MCP and sandbox were blocked at that phase close. Live MCP was re-checked on 30 December 2026. Sandbox remains blocked.

### Changed paths this phase

- `database/migrations/2026_12_29_235900_add_subscription_lifecycle_columns.php`
- `app/Support/Billing/SubscriptionAccess.php`, `SubscriptionLifecycle.php`, `TrialEligibility.php`
- `app/Services/Billing/StripeSubscriptionSync.php`, `BillingProjector.php`, `AccessResolver.php`, `PlanChangePreview.php`, `SubscriptionPlanChange.php`, `StripeApi.php`, `AdminSubscriptionService.php`
- `app/Http/Controllers/BillingController.php`, `ProfileController.php`
- `app/Models/User.php`, `BillingRecord.php`
- `app/Providers/AppServiceProvider.php`
- `routes/web/app.php`
- `resources/views/billing/plan-change.blade.php`
- `lang/en/billing.php`
- `tests/Feature/BillingLifecyclePhase3Test.php`, `tests/Feature/BillingLifecyclePhase4Test.php`
- `docs/billing-restructure.md`

### Blockers carried forward

- Stripe MCP was unavailable in that phase. Live portal URLs were re-checked on 30 December 2026 and remain null. App portal sessions still send a return URL.
- No sandbox connection; live IDs must not be copied into test mode.
- Production env, application subscription rows, and lifetime purchase/refund reconciliation still uninspected.
- Lifetime tier and inactive £5.99/£53.91 mappings remain unresolved.
- Trial consumption was later resolved to confirmed trial. See the 30 December 2026 section.
- Weak-spots history API still requires Plus while catalog/UI say Premium.
- New lifecycle columns must be migrated before sync writes them. Local live DB was not migrated in this session.
- Live webhook is still missing invoice events. Proposed only; not executed.

### Proposed live Stripe changes (not executed)

- After MCP re-check: add invoice paid/failed/action-required, pause/resume, and trial_will_end only with the handlers already in tree.
- Set portal return/privacy/terms URLs if still null.
- Do not enable portal plan updates. Disabled `trial_update_behavior=end_trial` must be reviewed before any future enablement.

## Phase 3.5 — individual plan access matrix

Date: 30 December 2026. Custom Laravel Stripe client reused. No Cashier. No live Stripe mutations. Live keys were not used. Screenshot rules replace conflicting **standard-plan** values. Lifetime, complimentary, beta, classroom, and explicit customer exceptions stay outside this matrix.

### Final matrix

Monthly and yearly access is identical. Higher tiers inherit lower-tier features and replace, not add, quotas. `null` is unlimited and is distinct from `0`.

| Capability | Free | Premium | Premium Plus |
| --- | --- | --- | --- |
| Monthly price | £0 | £2.99 | £4.99 |
| Annual price | £0 | £26.91 billed yearly | £44.91 billed yearly |
| AI recitation checks | 5/day | 20/day | Unlimited |
| Essential memorisation tools | Yes | Yes | Yes |
| Advanced memorisation tools | No | Yes | Yes |
| Saved sessions (capacity) | 5 | 10 | Unlimited |
| Find an Ayah | 5/day | 10/day | Unlimited |
| Translation | Yes | Yes | Yes |
| Transliteration | Yes | Yes | Yes |
| Basic analytics | Yes | Yes | Yes |
| Advanced analytics | No | Yes | Yes |
| Identify weak ayahs | No | Yes | Yes |
| Offline audio downloads | No | No | Yes |
| Advertised trial | None | None | 7 days |

Verified live price IDs are unchanged from Phase 2. Catalogue version is `2`. Test/sandbox map remains empty. Live IDs were not copied into a sandbox.

### Granular feature → capability mapping

| Control / API / export | Capability |
| --- | --- |
| Focus mode, Talqin | `memorisation.essential` |
| Blur / progressive hiding, join ayahs, memory-word highlighting | `memorisation.advanced` |
| Verse translation / transliteration | `translation` / `transliteration` |
| Word-by-word glosses | `word_by_word` (Premium; separate from verse translation) |
| AI Recite token mint and scored assessment store | shared `ai_checks_per_day` |
| Failed AI attempt | releases the hold; does not consume |
| Find an Ayah text/voice | `ayah_searches_per_day` |
| Saved sessions | `saved_sessions` capacity |
| `GET /api/analytics` basic history | `analytics.basic` |
| `GET /api/analytics/advanced` metrics/charts | `analytics.advanced` |
| Progress weak-ayah insights, `GET /api/memorisation/weak-spots` | `weak_ayahs` (Premium; screenshot replaces the previous Plus API gate) |
| Offline ayah download | `offline_audio` |
| Basic analytics PDF | `reports.basic_pdf` (Free) |
| Advanced analytics PDF / CSV, complete progress | Premium reports |
| Achievements export / full achievement set | Premium Plus |
| Hifz planner writes, adaptive assessment | Premium |
| Practice-plan retest | Premium Plus |

### Resolved decisions

- Advanced tools stay as the current UI: Focus and Talqin essential; Blur, join ayahs, and memory-word highlights advanced.
- Translation does not include word-by-word. Word-by-word stays Premium.
- Screenshot analytics rows cover on-screen analytics. Existing export and achievement gates stay.
- Extra gates stay: Hifz planner and adaptive assessment Premium; practice-plan retest Plus.
- AI Recite and scored checks share one personal daily counter. Find an Ayah is separate. Assigned classroom AI uses the teacher allowance.
- Only completed scored checks count. Failed attempts release the reservation.
- Daily meters reset at 00:00 UTC.
- Saved-session quota is capacity. Downgrade retains existing sessions and blocks additional saves. Counters are not reset.
- Trial remains Premium Plus, 7 days, once per account. No Premium trial was added. Phase 3 payment-method and end behaviour is unchanged.
- Exhausted quota uses `quota_exhausted` / `capacity_exhausted`. Unavailable features use `feature_unavailable`.
- Free AI/search upsell may offer Premium or Premium Plus. Premium quota or offline restriction points to Plus. Free advanced tools, analytics, and weak ayahs point to Premium.
- Purchased plan, effective access, and grant expiry stay separate. Role switching cannot grant personal paid access.

### Tests

Focused PHPUnit with in-memory SQLite and fake Stripe keys: Phase 2/3 set plus `IndividualPlanAccessMatrixPhase35Test`.

Result: **228 passed**. Includes every matrix row/plan, monthly/yearly parity, AI 4/5/6 and 19/20/21, search and session 4/5/6 and 9/10/11 equivalents, unlimited, last-slot concurrency, UTC reset, failed-attempt release, downgrade without deletion, direct-route bypass, cross-role isolation, seven-day Plus trial with a controlled clock, and overlapping grants.

JS: `tests/js/billing.test.mjs` passed. `npm run lint:imports` passed. `npm run build` passed.

Browser: `/pricing` rendered the matrix. Monthly £2.99 / £4.99. Yearly £26.91 / £44.91 billed yearly. Daily allowances did not change with cadence. Premium Plus still advertises the 7-day trial.

Stripe MCP and trial consumption were unresolved at Phase 3.5 close. They were reopened on 30 December 2026; see below.

### Changed paths this phase

- `config/catalogue.php`, `config/plans.php`
- `app/Support/Billing/Catalogue.php`, `PlanCatalog.php`
- `app/Services/Billing/AccessResolver.php`, `EntitlementService.php`, `SubscriptionEntitlement.php`
- `app/Services/Learning/IndividualProgressService.php`
- `app/Http/Middleware/EnsureFeatureEntitlement.php`
- `app/Http/Controllers/Api/Billing/FeatureAllowanceController.php`, `ProfileController.php`
- `routes/api.php`, `routes/web/app.php`
- `resources/js/utils/billing.js`, `resources/js/views/Memorisation.js`, `Dashboard.vue`
- `resources/views/layouts/app.blade.php`, `partials/individual-account-body.blade.php`, `partials/seo-ssr-pricing.blade.php`
- `lang/en/billing.php`, `lang/en/profile.php`, `resources/js/locales/en.json`
- `tests/Feature/IndividualPlanAccessMatrixPhase35Test.php`, `tests/Unit/CataloguePriceMappingTest.php`, `tests/js/billing.test.mjs`
- `docs/billing-restructure.md`

### Blockers carried forward

- Sandbox IDs were listed on 30 December 2026. Canonical mapping is still unresolved; live IDs must not be copied into test mode.
- Production env, application subscription rows, and lifetime purchase/refund reconciliation still uninspected.
- Lifetime tier and inactive £5.99/£53.91 mappings remain unresolved.
- Pause access rule remains as Phase 3 recorded it.
- Local live DB was not migrated in this session.

Phase 4 must consume these mappings. Phase 5 must render them. Phases 6–9 must test them.

## MCP re-check and trial consumption — 30 December 2026

Live Stripe MCP is connected to Mutqin `acct_1TffhwGnjnR8GCMX`. Reads only. No live mutations. Local live secret keys were not used.

### Live re-check

| Object | Result |
| --- | --- |
| Account | Mutqin, live, `acct_1TffhwGnjnR8GCMX` |
| Products | 3, matching the 29 December snapshot |
| Prices | 9, matching the snapshot IDs, amounts, and active/inactive flags. Every recurring price still has `trial_period_days=null`. |
| Subscriptions | 4 active. All `trial_start` / `trial_end` null. |
| Checkout sessions | 22, `has_more=false`. 5 complete/paid. 17 expired/unpaid with `subscription=null`. |
| Portal | `bpc_1UkiKyGnjnR8GCMXA5OOpidJ`. Plan updates disabled. Default return/privacy/terms URLs still null. |
| Webhook | `we_1UY4mBGnjnR8GCMXLjIsdDpH` at `https://app.mutqin.ai/api/stripe/webhook`. Events still only Checkout completed and subscription created/updated/deleted. `api_version=null`. |

Live catalogue IDs are unchanged. Historical sandbox prices remain unmapped. New sandbox catalogue IDs are recorded in the Phase 4 follow-up below.

### Sandbox IDs

Listed after sandbox authorization on 30 December 2026. Account: Mutqin sandbox `acct_1Tffi9KHwZ9fhmRp`, `livemode=false`. Reads only. No sandbox mutations. Live IDs were not copied here.

#### Products

| Product ID | Name | Active |
| --- | --- | --- |
| `prod_Uf0kzghHptVPFH` | Mutqin Pro | yes |
| `prod_Uf0jIiBdwdXusZ` | Mutqin Premium | yes |
| `prod_Uf01dwzS1VKmOD` | myproduct | no |

#### Prices

All five prices are active. No inactive prices. Every recurring price has `trial_period_days=null`.

| Price ID | Product | Amount | Interval | Notes |
| --- | --- | --- | --- | --- |
| `price_1Tfgi9KHwZ9fhmRpJo4NOuH6` | `prod_Uf0jIiBdwdXusZ` | £2.99 | month | Historical Checkout metadata `premium_monthly` used this ID |
| `price_1TfgmNKHwZ9fhmRpoCjP7TFg` | `prod_Uf0jIiBdwdXusZ` | £17.99 | year | Historical Checkout metadata `premium_yearly` used this ID |
| `price_1TfgjCKHwZ9fhmRpBH7jVtk9` | `prod_Uf0kzghHptVPFH` | £5.99 | month | Historical Checkout metadata `pro_monthly` used this ID |
| `price_1TfglnKHwZ9fhmRpAoaX2bjr` | `prod_Uf0kzghHptVPFH` | £49.99 | year | No completed sandbox subscription observed |
| `price_1Tfg1pKHwZ9fhmRpb7rpdyoJ` | `prod_Uf01dwzS1VKmOD` | $15.00 | month | Stripe CLI leftover; not a Mutqin plan price |

These sandbox amounts and product names do **not** match the current live Premium / Premium Plus catalogue. There is no sandbox Premium Plus product, no £26.91 / £4.99 / £44.91 price, and no lifetime price. Mapping is by exact ID only, so these IDs are recorded and **not** written into `config/catalogue.php` `prices.test`.

#### Other sandbox objects

| Object | Result |
| --- | --- |
| Subscriptions | none |
| Checkout sessions | 12, all expired/unpaid, `subscription=null`. Several subscription sessions had `amount_total=0`. |
| Portal | `bpc_1TfgS9KHwZ9fhmRp9fWet6qF`. Plan updates disabled. Pause disabled. Default return/privacy/terms URLs null. |
| Webhooks | none |

### Trial consumption

Resolved: consume on **confirmed trial**, not Checkout start.

Evidence:

- Stripe Checkout creates a trial subscription only after the session completes. An expired session does no further processing and leaves `subscription=null`.
- Live expired Plus Checkout `cs_live_agAVOkDflJ7YTeNmeq7eajEVV2YqRtl1RXXvVSqQyYEmQG6dlkqz8jlaMH` showed the 7-day trial disclosure, `amount_total=0`, `status=expired`, `payment_status=unpaid`, and `subscription=null`.
- Current live subscriptions have no trial timestamps. Recurring prices do not start trials by themselves.

App change:

- Checkout still offers a 7-day Plus trial when eligible, and still sends `subscription_data[trial_period_days]`.
- Checkout start no longer writes `premium_plus_trial_used_at`.
- `StripeSubscriptionSync` still writes that marker when Stripe trial timestamps appear and the marker is null.
- Existing consumed markers are not reset.

Tests: `BillingCheckoutTest`, `BillingLifecyclePhase3Test`, and `BillingLifecyclePhase4Test` — **43 passed**. Abandoned Checkout no longer consumes eligibility. A confirmed `trialing` webhook does. Refresh, role change, and later Checkout still do not clear a consumed marker.

### Changed paths this pass

- `app/Http/Controllers/BillingController.php`
- `app/Support/Billing/TrialEligibility.php`
- `tests/Feature/BillingCheckoutTest.php`
- `tests/Feature/BillingLifecyclePhase3Test.php`
- `docs/billing-restructure.md`
- Stripe MCP config for this workspace and the Cursor user MCP file

### Remaining blockers

- Historical sandbox price IDs stay unmapped. Current sandbox checkout uses the rebuilt IDs recorded in Phase 4.
- Production env, application subscription rows, and lifetime purchase/refund reconciliation still uninspected.
- Lifetime tier and inactive £5.99/£53.91 mappings remain unresolved.
- Pause access rule remains as Phase 3 recorded it.

## Phase 4 — checkout, webhooks, reconciliation

Date: 30 December 2026. Custom Laravel Stripe client reused. Official `stripe/stripe-php` is used only for raw-body webhook signature verification. No Cashier. No live Stripe mutations. Live keys were not used.

### Policy consumed

- Phase 3.5 matrix, catalogue version `2`. HEAD at start: `c86f3759`. Working tree still holds uncommitted Phase 2–3.5 billing files.
- Checkout offers come from server-selected purchasable plan keys and configured price IDs. Client `price_id`, amount, tier, trial, and allowance overrides are rejected.
- Live price IDs remain the Phase 2 map. Historical sandbox prices were not mapped by name or amount.
- Unresolved: lifetime tier, lifetime refunds, inactive £5.99/£53.91, production rows, pause rule as Phase 3 recorded it.

### Implementation

- Authenticated Checkout/Portal keep billing-owner checks, trusted return URLs, and a per-user checkout lock.
- Webhooks verify the raw body with the official SDK, reject the wrong mode, persist a durable inbox row, then process through a retryable job. Duplicate event IDs are ignored.
- Subscription, invoice, pause/resume, trial-will-end, and async Checkout events retrieve current Stripe state when a secret key is configured. Invoice payloads accept both `subscription` and `parent.subscription_details.subscription`. Zero-value invoices still sync.
- Lifetime grants still require a paid Checkout session. Refunds are recorded for reconciliation and do not revoke lifetime access while that policy is unresolved.
- `mutqin:stripe-reconcile --dry-run` and `mutqin:stripe-webhook-drain` recover missed events and expire ended paid clocks without wiping complimentary/lifetime grants. Outages keep known access only while stored clocks still grant it.
- Entitlement cache versions bump on billing, usage, saved-session, and role changes. Checkout return shows **Confirming your plan…** with bounded retry.

### Tests

Focused PHPUnit with in-memory SQLite and fake Stripe keys: Phase 2/3/3.5 set plus `BillingCheckoutWebhookPhase4Test`.

Result: **175 passed**. Includes client override rejection, allowlisted Checkout price, inbox dedupe, stale snapshot vs retrieved state, Basil invoice parent subscription ID, async Checkout failure, unresolved lifetime refund, reconcile dry-run, and confirming-plan copy.

JS: `tests/js/billing.test.mjs` passed. `npm run lint:imports` passed.

Browser: `/pricing` rendered Free / Premium / Premium Plus. Monthly £2.99 / £4.99. Yearly £26.91 / £44.91. Daily allowances did not change with cadence. Guest `/billing/success` redirected to login.

Sandbox Checkout, renewal, and webhook delivery were **not** exercised at the first Phase 4 close. Live webhook events were re-listed and not changed.

### Follow-up: remaining Phase 4 sandbox work

Date: 30 December 2026. Local `.env` stayed live-mode. Live Stripe stayed read-only. Local billing migrations ran: `2026_12_29_234000_create_billing_records_and_access_grants`, `2026_12_29_235900_add_subscription_lifecycle_columns`, `2026_12_30_010600_expand_stripe_webhook_event_inbox`.

A new sandbox catalogue was created. Old sandbox prices were left unmapped.

| Plan | Interval | Amount | Sandbox price ID | Product |
| --- | --- | --- | --- | --- |
| Premium | month | £2.99 | `price_1UsBibKHwZ9fhmRp6VtMLyKK` | `prod_VtzhdZpAfkgsMw` |
| Premium | year | £26.91 | `price_1UsBibKHwZ9fhmRpfRtd6Fbw` | `prod_VtzhdZpAfkgsMw` |
| Premium Plus | month | £4.99 | `price_1UsBicKHwZ9fhmRpNuEKvimW` | `prod_VtzhGoOFdpMlId` |
| Premium Plus | year | £44.91 | `price_1UsBicKHwZ9fhmRpZMO8yN9a` | `prod_VtzhGoOFdpMlId` |

These IDs are in `config/catalogue.php` `prices.test` and `price_index`. Non-live Checkout selects them. Live Checkout still uses the Phase 2 live IDs. Test-mode allowlisting now requires a mapped `test` or `configured` price.

Sandbox results:

- Hosted Checkout `cs_test_a0B1j7frpbomRCorZTw8HbBwQHywWMyDfCH07Juh6zlwwYFWtZOqvuys4F` completed and paid £2.99. Subscription `sub_1UsBpYKHwZ9fhmRpt4ip9Thm`. Invoice `in_1UsBpXKHwZ9fhmRpHEPUMR6G` paid. Return went to local `/billing/success`, then login because the session was created outside the app.
- Direct Premium monthly subscription `sub_1UsBjNKHwZ9fhmRp5708F7qS` became `active` with invoice `in_1UsBjNKHwZ9fhmRpoCiNp2eI` paid.
- Plus monthly trial `sub_1UsBmpKHwZ9fhmRpo2QKDUPz` became `trialing` for 7 days. Trial invoice `in_1UsBmpKHwZ9fhmRpceHuR0Yc` paid at £0.00.
- Test clock `clock_1UsBlmKHwZ9fhmRpWA9zcDGj` holds Premium subscription `sub_1UsBlxKHwZ9fhmRpDCTk3aSe` with first invoice paid. The connected Stripe MCP operations do not include test-clock advance, so a simulated monthly renewal was not run.
- Sandbox webhook endpoints: none. Events such as `checkout.session.completed` and `invoice.paid` were created with `pending_webhooks=0`. No sandbox webhook was pointed at production. Local live keys were not switched to test mode.
- Observed sandbox event `api_version`: `2026-05-27.dahlia`.

Focused PHPUnit after the mapping change: **175 passed**. JS billing tests and import lint passed.

### Changed paths this phase

- `composer.json`, `composer.lock`
- `config/services.php`
- `app/Http/Controllers/BillingController.php`
- `app/Http/Controllers/Api/Learning/StateSyncController.php`
- `app/Services/Billing/StripeWebhookInbox.php`, `StripeWebhookProcessor.php`, `StripeReconciler.php`, `UsageService.php`
- `app/Support/Billing/StripeWebhookVerifier.php`
- `app/Jobs/ProcessStripeWebhookEventJob.php`
- `app/Models/StripeWebhookEvent.php`
- `app/Console/Commands/StripeReconcileCommand.php`, `StripeWebhookDrainCommand.php`, `StripeProvisionLiveCommand.php`
- `database/migrations/2026_12_30_010600_expand_stripe_webhook_event_inbox.php`
- `routes/console.php`
- `resources/views/billing/success.blade.php`
- `lang/en/billing.php`
- `tests/Feature/BillingCheckoutWebhookPhase4Test.php`
- `config/catalogue.php`, `config/billing.php`
- `tests/Unit/CataloguePriceMappingTest.php`
- `docs/billing-restructure.md`

### Proposed live Stripe changes (not executed)

Add these events to `we_1UY4mBGnjnR8GCMXLjIsdDpH` only after the inbox migration is deployed and handlers are live:

- `checkout.session.async_payment_succeeded`
- `checkout.session.async_payment_failed`
- `customer.subscription.paused`
- `customer.subscription.resumed`
- `customer.subscription.trial_will_end`
- `invoice.paid`
- `invoice.payment_failed`
- `invoice.payment_action_required`
- `charge.refunded`

Portal return/privacy/terms URLs remain null. Plan updates stay disabled. Do not enable tax or Trial Offers from this phase.

### Blockers carried forward

- Lifetime refund policy remains unresolved; refunds currently flag reconcile and keep the grant.
- Production env, application subscription rows, and live webhook API version remain uninspected.
- Live webhook is still missing the events listed above.
- Sandbox webhook delivery into the local app was not run. Local `.env` is live-mode, and no sandbox webhook endpoint exists.
- Simulated sandbox renewal still needs a test-clock advance.

## Phase 5 — pricing, feature locks and billing UI

Date: 30 December 2026. Custom Laravel Stripe client reused. No Cashier. No live Stripe mutations. Live keys were not used. No deployment.

### Policy consumed

- Revised Phase 3.5 capability map, catalogue version `2`. HEAD at start: `c86f3759`. Working tree still holds uncommitted Phase 2–4 billing files.
- UI/catalogue policy revision recorded for Phase 6 tests and the Phase 7 release gate: **Phase 3.5 matrix + catalogue `2` + HEAD `c86f3759`**.
- Prices, allowances, and savings come from `Catalogue::uiPayload()`. Frontend constants are not used as fallbacks.
- Monthly/yearly toggles change cadence only. Higher plans replace, rather than add, inherited quotas.
- Lifetime, complimentary, beta, classroom, and explicit customer grants stay outside this individual matrix. Teacher plans are not marketed from these cards.
- Unresolved commercial decisions stay separate: lifetime tier and the active £53.82 `pro_lifetime` offer, lifetime refunds, inactive £5.99/£53.91, pause rule as Phase 3 recorded it, production rows, live webhook events, portal return/privacy/terms URLs.

### Cross-phase snapshot check

`GET /api/entitlements` after Premium purchase, Premium Plus purchase, expiry, and a teacher role switch matched the Phase 3.5 matrix:

| Case | Endpoint | Result |
| --- | --- | --- |
| Premium purchase | `GET /api/entitlements` | `effective_plan=premium`, AI 20/day, analytics advanced, offline audio false |
| Premium Plus purchase | `GET /api/entitlements` | `effective_plan=premium_plus`, unlimited AI, offline audio true |
| Expiry | `GET /api/entitlements` | `effective_plan=free`, AI 5/day, analytics basic, offline audio false |
| Teacher role | `GET /api/entitlements` | personal `effective_plan=free`, offline audio false |

No frontend flag was used to paper over a backend mismatch.

### Component / capability mapping

| Surface | Source |
| --- | --- |
| Pricing cards, savings, compare disclosure | `window.mutqinBilling.catalogue` from `Catalogue::uiPayload()` |
| Card actions | `resolvePricingCta()` from purchased plan, interval, trial eligibility, and portal capability |
| Checkout confirmation | `GET /billing/checkout-preview` then `POST /checkout` |
| Plan change / cadence change | `GET /billing/plan-change` preview; portal plan updates remain disabled |
| Plan & billing | `GET /api/billing/summary` via `BillingSummaryPresenter` |
| Practice-tool locks | entitlement snapshot `features.memorisation`; loading is not Free |
| Find an Ayah / saved sessions | usage meters; saved sessions are capacity and do not reset daily |
| Progress / analytics / weak ayahs | `IndividualProgressService` withholds averages, charts, and weak-ayah ranking on Free |
| Upgrade dialog | reason codes and `upgrade_plans`; authenticated continue goes to checkout preview |

Phase 3.5 keys used in presentation: `memorisation.essential` / `memorisation.advanced`, `analytics.basic` / `analytics.advanced`, `weak_ayahs`, `offline_audio`, `ai_checks_per_day`, `ayah_searches_per_day`, `saved_sessions`, `translation`, `transliteration`, `word_by_word`.

Word-by-word stays Premium, separate from verse translation. Find an Ayah voice search uses `ayah_searches_per_day`. Session voice-assistant scope is not in the Phase 3.5 matrix and is left unresolved rather than guessed.

### Implementation

- Pricing renders Free / Premium / Premium Plus from the catalogue. Yearly is the default cadence. Annual price is primary and billed yearly. Optional monthly equivalents £2.24 / £3.74 are explanatory. Savings are calculated from catalogue pence (25%).
- Cards stay concise: Premium “Everything in Free” plus differences; Plus “Everything in Premium” plus unlimited allowances and offline downloads. Compare features lists the exact capability categories. Plus is not described as better analytics or tools than Premium.
- Guest pricing does not advertise a trial CTA. A 7-day Premium Plus trial is offered only when the account is authenticated, backend-eligible, and the trial flow is operational. Premium has no advertised trial.
- Before Checkout or a plan/cadence change, the app shows interval, later charge, payment-method requirement, amount due, and effective date from server preview. Returning from Stripe is not treated as payment confirmation.
- Profile → Plan & billing shows purchased plan, effective temporary access/source, status, price/interval, renewal or access-end, usage, and one primary action. Beta is labelled “Private beta access” only when the grant source is beta. Lifetime has no invented renewal.
- Free advanced tools/analytics use “Included in Premium” / “View Premium”. Offline audio on Free/Premium uses “Included in Premium Plus”. Exhausted daily quotas show remaining/limit and reset time. Saved-session capacity shows “5 of 5 saved sessions” and a manage-existing action.
- After downgrade, basic results and history stay; advanced views lock without deleting records. Assessment history is not capped at 5/10.

### Stripe portal re-check (read-only)

Live default portal `bpc_1UkiKyGnjnR8GCMXA5OOpidJ` on 30 December 2026 still matches the 29 December audit: invoices, customer updates, and payment-method updates enabled; cancellation at period end; one-month pause; `subscription_update.enabled=false`; `trial_update_behavior=end_trial`; `default_return_url`, privacy, and terms URLs null. Plan switches use the in-app change route. Portal features were not enabled. Live objects were not changed. App portal sessions still send a return URL.

### Tests

Focused PHPUnit with in-memory SQLite and fake Stripe keys: `BillingUiPhase5Test`, `IndividualProgressTest`, `IndividualAccountSeparationTest`, `BillingCheckoutTest`, `BillingLifecyclePhase3Test`, `IndividualPlanAccessMatrixPhase35Test`, `BillingCheckoutWebhookPhase4Test`, `BillingLifecyclePhase4Test`, `SeoPagesTest`, `CataloguePriceMappingTest`.

Results: **146 passed (980 assertions)**. Individual `/profile` now redirects into the workspace Plan & billing section; the noindex check follows that destination.

JS: `tests/js/billing.test.mjs` passed. `tests/js/landing-preview-pricing.test.mjs` passed. `tests/js/individual-profile-browser.cjs` passed (120 viewport/theme/direction/section cases). `npm run lint:imports` passed. `npm run build` passed.

Browser: `/pricing` defaulted to yearly. Premium £26.91 billed yearly (£2.24/month equivalent). Premium Plus £44.91 billed yearly (£3.74/month equivalent). Monthly toggle showed £2.99 / £4.99 and did not change allowances. Guest cards used Choose plan, not a trial CTA. Compare features opened as a stacked disclosure. At 390px there was no comparison table and no horizontal overflow. Guest `/billing/checkout-preview?plan=premium_yearly` redirected to login.

Signed-in Plan & billing, checkout confirmation, and live payment were not exercised in this browser pass. Local `.env` remains live-mode. Sandbox mutations were not run from Phase 5.

### Changed paths this phase

- `app/Support/Billing/Catalogue.php`
- `app/Services/Billing/BillingSummaryPresenter.php`, `PlanChangePreview.php`
- `app/Services/Learning/IndividualProgressService.php`
- `app/Http/Controllers/BillingController.php`, `ProfileController.php`
- `app/Http/Controllers/Api/Billing/BillingSummaryController.php`
- `app/Support/Seo/SeoCatalog.php`
- `routes/api.php`, `routes/web/app.php`
- `resources/js/views/PricingPage.vue`, `Memorisation.vue`, `Memorisation.js`
- `resources/js/utils/catalogueDisplay.js`, `subscriptionCta.js`
- `resources/js/components/account/ProfilePlanPicker.vue`
- `resources/js/components/billing/FeatureAllowance.vue`
- `resources/js/components/dashboard/ProgressWorkspace.vue`, `IndividualMobileProgress.vue`
- `resources/js/components/teacher/LearnerSettingsSection.vue`
- `resources/js/scripts/api/learning.js`
- `resources/js/styles/pricing-page.css`
- `resources/views/layouts/app.blade.php`, `billing/checkout-preview.blade.php`, `billing/plan-change.blade.php`, `partials/seo-ssr-pricing.blade.php`, `partials/individual-account-body.blade.php`
- `lang/en/billing.php`, `lang/en/profile.php`, `resources/js/locales/en.json`
- `tests/Feature/BillingUiPhase5Test.php`, `IndividualProgressTest.php`, `IndividualAccountSeparationTest.php`, `SeoPagesTest.php`
- `tests/js/billing.test.mjs`, `landing-preview-pricing.test.mjs`, `individual-profile-browser.cjs`
- `docs/billing-restructure.md`

### Blockers carried forward

- Lifetime tier and the separate £53.82 lifetime offer remain unresolved. Lifetime checkout stays flag-gated.
- Pause access rule remains as Phase 3 recorded it.
- Portal return/privacy/terms URLs remain null.
- Live webhook is still missing invoice, pause/resume, trial-will-end, and refund events.
- Production env and application subscription rows remain uninspected.
- Session voice-assistant entitlement is not in the Phase 3.5 matrix.
- Signed-in checkout confirmation and Plan & billing against live Stripe were not browser-exercised. Local keys are live-mode.

Phase 6 tests and Phase 9 regression tests should use the same matrix: Phase 3.5 + catalogue `2` + HEAD `c86f3759`.

## Phase 6 — migration, regression + handoff

Date: 30 December 2026. Custom Laravel Stripe client reused. No Cashier. No live Stripe mutations. Live keys were not used. No deployment.

### Policy consumed

- `mutqin-stripe-03a-plan-access-matrix.md` is absent. The granular map was established from the Phase 3.5 matrix, catalogue version `2`, HEAD `c86f3759`, and the Phase 5 compare copy. No second policy was invented.
- Policy revision for Phase 7: **Phase 3.5 matrix + catalogue `2` + HEAD `c86f3759` + granular capability map**.
- Independent expected fixture: `tests/Fixtures/Billing/Phase6ExpectedAccess.php`. Tests do not read expected allow/deny values from the catalogue.
- Unresolved commercial decisions stay separate: lifetime tier and the active £53.82 `pro_lifetime` offer, lifetime refunds, inactive £5.99/£53.91, pause rule as Phase 3 recorded it, production rows, live webhook events, portal return/privacy/terms URLs, tax, AI Recall Mode, session voice-assistant.

### Granular map

| Group | Capabilities |
| --- | --- |
| All plans | Mushaf reading/navigation; ordinary playback and ayah/range repeat; complete hide/reveal; Focus/Talqin; translation/transliteration; own results, correction highlights, own recording playback; basic counters; complete paginated assessment history; basic PDF |
| Premium and Plus | Progressive/partial hiding; word reveal/masking; memory-word cues; join-ayah practice; advanced analytics and attempt comparisons; weak-ayah analysis; analytics PDF/CSV/complete progress; word-by-word; Hifz writes; adaptive assessment |
| Plus only | Offline reciter downloads; unlimited AI / Find an Ayah / saved sessions; full achievements export; practice-plan retest |
| Not implemented | Privacy/account-data export API |
| Unclassified | AI Recall Mode; session voice-assistant |

Complete hide is not progressive hiding. Correction highlights are not memory-word cues. Ordinary playback is not join practice. Assessment history is not saved-session capacity. Own recording playback is not Plus offline reciter download. Privacy export is not a paid analytics export.

### Implementation

- Expanded `config/catalogue.php` `feature_map` and `PlanCatalog` aliases for the granular keys. Access matrix values are unchanged.
- Gated `GET /api/memorisation/comparisons/*` with `feature:analytics.advanced`.
- Added dry-run/apply `mutqin:billing-backfill`. Apply projects user columns into `billing_records` / personal `access_grants`. It does not delete assessments, saved sessions, usage, lifetime clocks, or classroom grants, and it does not convert lifetime into a subscription.
- Existing Phase 2–4 migrations remain reversible. Phase 6 added no new schema.

### Local backfill dry-run

Local DB is not production. Dry-run only; apply was not run against local live-mode data.

| Count | Before | After dry-run |
| --- | --- | --- |
| users | 84 | 84 |
| billing_records | 0 | 0 |
| access_grants | 0 | 0 |
| lifetime / paid | 0 / 0 | 0 / 0 |
| assessments | 698 | 698 |
| sync_states | 24 | 24 |
| usage_counters | 0 | 0 |
| unmapped / conflicts | 0 / 0 | 0 / 0 |

Fixture apply preserved assessments, saved-session rows, usage, lifetime status, and classroom grants.

### Live Stripe re-check (read-only, 30 December 2026)

Account `acct_1TffhwGnjnR8GCMX`. Nine prices unchanged. Duplicate product name “Mutqin Premium” remains (`prod_VZDCH6E8lREKIy` active, `prod_VZDCvopZl8MXmZ` archived). Current Premium prices still carry legacy `pro_*` metadata. Four active subscriptions: 2 Premium monthly, 2 Premium Plus monthly. Three have `cancel_at` with `cancel_at_period_end=false`. Trial fields remain null. Portal plan updates disabled; pause enabled; return/privacy/terms URLs null. Webhook still Checkout completed + subscription created/updated/deleted; `api_version=null`. No teacher prices. `tax_behavior=unspecified`. Refunds listed: 0. Checkout sessions: 22. The only paid `mode=payment` session was a donation, not `pro_lifetime`. Lifetime purchases still cannot be proven from subscriptions.

Sandbox `acct_1Tffi9KHwZ9fhmRp`: mapped catalogue prices unchanged. Historical sandbox prices remain unmapped. No sandbox webhook. Plus trial `sub_1UsBmpKHwZ9fhmRpo2QKDUPz` still `trialing`. Live IDs were not copied into the sandbox.

### Tests

Independent fixture PHPUnit: `BillingMigrationRegressionPhase6Test` **19 passed (348 assertions)**. Broader billing/access suite **242 passed (1784 assertions)**. Includes every granular capability × plan × monthly/yearly, quota 4/5/6 and 9/10/11, unlimited, UTC reset, upgrade preserving usage, downgrade keeping history and excess saves, seven-day Plus trial clocks, lifetime/legacy/classroom exceptions, backfill dry-run/apply, ownership, and comparison 403 on Free.

JS: `tests/js/billing.test.mjs` passed. `tests/js/phase6-capability-distinctions.test.mjs` passed. `npm run lint:imports` passed. `npm run build` passed.

Browser: `/pricing` yearly then monthly. Monthly £2.99 / £4.99. Allowances did not change with cadence. Compare copy still lists complete hide separately from progressive hiding, and own playback separately from Plus offline downloads. Signed-in comparison and Plan & billing were not browser-exercised.

Mocks/fixtures: PHPUnit uses SQLite and fake Stripe keys. Sandbox Checkout was not re-run in this phase. Test-clock advance remains blocked on MCP.

### Migration / rollback

```
php artisan migrate
php artisan mutqin:billing-backfill --dry-run
php artisan mutqin:billing-backfill
php artisan mutqin:stripe-reconcile --dry-run
```

Rollback:

```
php artisan migrate:rollback --step=3
```

That reverses `2026_12_30_010600_expand_stripe_webhook_event_inbox`, `2026_12_29_235900_add_subscription_lifecycle_columns`, and `2026_12_29_234000_create_billing_records_and_access_grants`. User billing columns, assessments, saved sessions, and usage stay. After rollback, access falls back to user columns. Do not force re-subscription or reset trials.

### Status split

| Surface | Status |
| --- | --- |
| Local implementation | Phase 6 code and fixture tests in the working tree. Local DB dry-run only. |
| Stripe sandbox | Catalogue IDs verified. No new sandbox mutations this phase. No sandbox webhook. |
| Production | Not deployed. Live Stripe unchanged. Production application rows uninspected. |

### Changed paths this phase

- `config/catalogue.php`
- `app/Support/Billing/PlanCatalog.php`
- `app/Services/Billing/LegacyBillingBackfill.php`
- `app/Console/Commands/BillingBackfillCommand.php`
- `routes/api.php`
- `tests/Fixtures/Billing/Phase6ExpectedAccess.php`
- `tests/Feature/BillingMigrationRegressionPhase6Test.php`
- `tests/js/phase6-capability-distinctions.test.mjs`
- `docs/billing-restructure.md`

### Proposed live Stripe changes (not executed)

Unchanged from Phase 4/5. After deploy of inbox handlers:

- Add invoice paid/failed/action-required, pause/resume, trial_will_end, async Checkout, and `charge.refunded` to `we_1UY4mBGnjnR8GCMXLjIsdDpH`.
- Set portal return/privacy/terms URLs if still null.
- Do not enable portal plan updates, tax, or Trial Offers.
- Do not archive `pro_lifetime` until the lifetime decision is made.

### Blockers carried forward

- Lifetime tier, whether £53.82 stays purchasable, and refund revocation remain unresolved. No paid live lifetime Checkout was found.
- Inactive £5.99/£53.91 mappings remain unresolved.
- Production env and application subscription rows remain uninspected. Local DB has no paid rows, so it cannot reconcile the four live subscriptions.
- Live webhook still missing invoice/pause/trial/refund events.
- Portal return/privacy/terms URLs remain null.
- Pause access rule remains as Phase 3 recorded it.
- Tax settings unverified.
- AI Recall Mode and session voice-assistant remain unclassified.
- Privacy export is not implemented and is not advertised as a paid feature.
- Sandbox webhook delivery and test-clock renewal were not run.
- Missing advertised capabilities or unresolved billing-critical rules remain Phase 7 release blockers.

## Phase 7 — launch readiness + deployment plan

Date: 30 December 2026, 02:20 UTC. HEAD `c86f3759`. Working tree still holds uncommitted Phase 2–6 billing files. Policy pin: **Phase 3.5 matrix + catalogue `2` + HEAD `c86f3759` + granular capability map**. Full report: `docs/billing-launch-readiness.md`.

Live Stripe MCP re-check of Mutqin `acct_1TffhwGnjnR8GCMX` and sandbox `acct_1Tffi9KHwZ9fhmRp`. Reads only. Local live keys were not used. No deploy, production migration, live Checkout, charge, refund, or Stripe mutation.

### Verification

- Focused PHPUnit billing/access suite: **240 passed (1704 assertions)**. Mocked Stripe, not live integration.
- JS billing tests, capability-distinction tests, import lint, and production build passed.
- Local `/pricing` monthly £2.99 / £4.99. Local dry-run backfill left 84 users, 0 paid rows, 698 assessments unchanged.
- Live prices, four subscriptions, portal, and webhook match the 29/30 December snapshots. Observed event API version `2026-05-27.dahlia`. Endpoint `api_version` remains null.
- Live webhook deliveries: 21 subscribed billing events from 9 December 2026 still have `pending_webhooks=1`.
- Production `/pricing` still shows Lifetime and a guest Plus trial CTA. Local release UI does not.
- Sandbox catalogue IDs unchanged. No sandbox webhook. Test-clock advance remains unavailable.

### Verdict

**NOT READY.** Critical blockers: pending live webhook deliveries; missing live invoice/pause/trial/refund events; uninspected production env and subscription rows; uncommitted release; unresolved lifetime/legacy/tax decisions; incomplete sandbox E2E; null portal URLs; missing production backup evidence; production health `degraded`.

## Next

Stop. Do not deploy from this phase. Do not copy live IDs into the sandbox. Do not add live webhook events until the delivery failure is fixed and the user applies the reviewed change. Do not apply the local backfill against production from this session.

## Phase 8 — approved live Stripe changes + safe deployment

Date: 30 December 2026, 02:10 UTC. HEAD `c86f3759`. Working tree still holds uncommitted Phase 2–6 billing files plus unrelated CSS deletions. Policy pin: **Phase 3.5 matrix + catalogue `2` + HEAD `c86f3759` + granular capability map**. Full record: `docs/billing-live-rollout.md`.

Live execution boundary announced: Stripe MCP Mutqin `acct_1TffhwGnjnR8GCMX`, `livemode=true`. Reads only. Local live keys were not used. Sandbox was not used for writes.

### Approval

No user approval identifies a release SHA, production environment, and exact live-change diff. The Phase 8 prompt is not that approval.

### Preflight

- Phase 7 remains **NOT READY**. B1–B11 are still open.
- Live prices, four subscriptions, portal, webhook, and 21 pending billing deliveries match the Phase 7 snapshot. No material drift.
- Production `/health` is still `degraded`. Unsigned webhook POST still returns 400. Production `/pricing` still titles “Free and Pro” and still carries lifetime-enabled / guest trial CTA payload.
- Production Cloud env, DB rows, backups, workers, and scheduler were not inspected.
- Release is uncommitted. Unrelated CSS deletions are in the working tree and must stay out of any later billing deploy.

### Writes

None. Deploy, migrate, backfill apply, webhook event updates, and portal URL updates were skipped.

### Status

**BLOCKED/PARTIALLY APPLIED.** Stop before dependent writes. Phase 9 must not treat this as a deployed policy revision.

## Phase 9 — exact access tests, automatic fixes and verification

Date: 30 December 2026. Policy pin: **Phase 3.5 matrix + catalogue `2` + HEAD `c86f3759` + granular capability map**. Expected results come from `tests/Fixtures/Billing/Phase9ExpectedAccess.php`. Runner docs: `docs/billing-qa-agent.md`.

### Environment

- Local `.env` remains live-mode. Mocked sandbox QA used `acct_phpunit`, testing keys, and an isolated PHPUnit child environment so live webhook secrets and `QUEUE_CONNECTION=database` cannot leak into the suite.
- Production write credentials were kept outside the live-readonly runner. Restricted live read keys were not configured.
- Live-canary stayed disabled. No canary approval file exists.
- Phase 8 remains undeployed. Production is not this policy revision.

### Runs

- Sandbox mocked: `storage/app/billing-qa/phase9-sandbox-mocked-20261230i`. PHPUnit filter suite **145 passed**. Verdict **INCOMPLETE** because sandbox Stripe E2E is blocked and Test Clock / webhook delivery were not exercised.
- Live-readonly: `storage/app/billing-qa/phase9-live-readonly-20261230a`. Health returned `degraded`. Unsigned webhook returned 400. Production `/pricing` failed the Phase 3.5 revision check. Signed-in snapshots were not exercised.

### Fixes

- Isolated the sandbox PHPUnit child so inherited live `.env` values cannot change webhook verification or queue processing.
- Assessment history API accepts `surah_number`, `from`, and `to`. Individual Insights **Saved checks** now lists paginated own assessments with those filters and opens details. Viewing history does not create a saved session.
- Classroom activity filters remain on the student-platform history pane.

### Gaps

- `privacy_export` and `chart_image_export` are **NOT IMPLEMENTED**.
- Voice assistant, AI Recall, lifetime/legacy/tax, and live trial billing rules stay **BLOCKED**.
- Sandbox Checkout E2E, Test Clocks, isolated sandbox webhooks, live signed-in snapshots, and canary remain unexercised or blocked.
- Future renewal evidence stays pending.

### Verdict

**INCOMPLETE.** Required blocked and unexercised cases prohibit a blanket all-passed claim. Do not deploy from this phase. Do not run live-canary without explicit approval.
