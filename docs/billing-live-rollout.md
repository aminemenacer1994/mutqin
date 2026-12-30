# Billing live rollout — Phase 8

Date: 30 December 2026, 02:10 UTC.  
Environment attempted: production Laravel Cloud (`https://mutqin.ai`, `https://app.mutqin.ai`) and live Stripe Mutqin `acct_1TffhwGnjnR8GCMX`.  
HEAD: `c86f375921b12248b3d3b6e2624ad691b7e863f2`. Billing Phases 2–6 remain **uncommitted**.  
Policy pin: **Phase 3.5 matrix + catalogue `2` + HEAD `c86f3759` + granular capability map**.  
`mutqin-stripe-03a-plan-access-matrix.md` is absent. The granular map is the Phase 3.5 / Phase 6 map in `docs/billing-restructure.md`. `AGENTS.md` is absent; shared rules were read from `docs/00-shared-rules.md`.

**Final status: BLOCKED/PARTIALLY APPLIED**

No live write was applied. Partial here means read-only preflight only.

Live execution boundary: Stripe MCP is connected to Mutqin `acct_1TffhwGnjnR8GCMX`, `livemode=true`. Sandbox `acct_1Tffi9KHwZ9fhmRp` was not used for this phase. Local `.env` live keys were not used. No other Stripe account was substituted.

## Approval

The Phase 8 prompt is conditional execution scope. It is not approval.

Searched: this request, `docs/billing-restructure.md`, `docs/billing-launch-readiness.md`, and prior billing-phase transcripts. No user approval identifies a release SHA, production environment, and exact live-change diff.

A report checkbox is not present and would not be sufficient.

**Missing approval (required before any dependent write):**

1. Phase 7 verdict must be **READY FOR CONTROLLED ROLLOUT** for this exact capability revision. Current verdict remains **NOT READY**.
2. A committed release SHA. Current billing work is uncommitted on `main` at `c86f3759`.
3. Explicit approval of the production target: Laravel Cloud production for `mutqin.ai` / `app.mutqin.ai`.
4. Explicit approval of the exact live Stripe diff, object by object, after Phase 7 blockers B1–B11 are resolved or explicitly waived.
5. Explicit approval of production migrations and backfill apply, with expected production row counts.
6. Named accountable owner, backup/restore evidence, and monitoring thresholds.

Until that approval exists, deploy, migrate, backfill apply, cache/worker restart, webhook event changes, and portal URL changes stay stopped.

## Policy consumed

Standard individual rules remain Free / Premium / Premium Plus: AI **5/20/unlimited daily**, Find an Ayah **5/10/unlimited daily**, saved sessions **5/10/unlimited total**. Monthly and yearly access are identical. Quota upgrades replace limits without resetting usage. Advertised trial is seven-day Plus only.

Unresolved decisions were not invented: lifetime tier and future £53.82 sales, lifetime refunds, inactive £5.99/£53.91 mappings, tax treatment, AI Recall Mode, session voice-assistant, production stored tiers, portal terms URL, and numeric monitoring budgets.

Phase 3.5 is the target policy. Local implementation evidence is not production evidence. Production `/pricing` is still the previous release.

## Release gates

| Gate | Result | Evidence |
| --- | --- | --- |
| Phase 7 **READY FOR CONTROLLED ROLLOUT** | FAIL | `docs/billing-launch-readiness.md` verdict **NOT READY**. Re-checked 30 December 2026 02:10 UTC; blockers still present. |
| No critical blockers | FAIL | B1–B11 in the Phase 7 report remain open. |
| Agreed commercial rules | PARTIAL | Matrix and live price IDs match. Lifetime, legacy inactive prices, tax, and portal terms remain unresolved. |
| Passing tests/build for this release | PASS local, stale for deploy | Phase 7 recorded **240** PHPUnit billing/access tests, JS tests, lint, and build. Application code did not change after that report. Uncommitted tree still cannot be deployed as a pinned SHA. |
| Sandbox integration evidence | FAIL / incomplete | Phase 7: no sandbox webhook; test-clock advance unavailable. Not re-run in this blocked phase. |
| Commit / artifact | FAIL | HEAD `c86f3759`. Working tree dirty. Unrelated CSS deletions in `public/css/mobile-system.css`, `public/css/teacher-dashboard.css`, and `public/css/vue-styles.css.map` must stay out of any later release. |
| Production target and access | BLOCKED | Host is Laravel Cloud. No Cloud CLI, dashboard session, production env read, or production DB access in this session. |
| Stripe account / live mode / IDs | PASS read | MCP `acct_1TffhwGnjnR8GCMX`, live. Price, portal, webhook, and subscription IDs match the Phase 7 snapshot. |
| Backup / rollback evidence | BLOCKED | Laravel Cloud snapshots not inspected. Rollback SHA for this uncommitted release does not exist. Current production remains the rollback target only after a later deploy. |
| Accountable owner / thresholds | BLOCKED | Phase 7 left owners unassigned. Numeric lag/error budgets are not in policy. |

## Read-only preflight — 30 December 2026, 02:10 UTC

Commands / operations:

- `git rev-parse HEAD`, `git status --short`, `git log`, `git diff --stat`
- Stripe MCP `list_available_accounts_or_orgs`
- Live reads: `GetAccount`, `GetProducts`, `GetPrices`, `GetPricesPrice` for the four current Premium / Plus IDs, `GetSubscriptions`, `GetWebhookEndpoints`, `GetWebhookEndpointsWebhookEndpoint`, `GetBillingPortalConfigurations`, `GetBillingPortalConfigurationsConfiguration`, `GetEvents` (`delivery_success=false` and latest events)
- `GET https://mutqin.ai/health`, `GET https://app.mutqin.ai/health`
- Unsigned `POST` to `/api/stripe/webhook` on both hosts
- `GET https://mutqin.ai/pricing` HTML inspection
- Local `.env` **names and non-secret price IDs only**

### Git / release scope

- Branch `main` tracks `origin/main` at `c86f3759`.
- Billing application files, migrations, catalogue, tests, and checkpoint docs are modified or untracked.
- Unrelated working-tree CSS deletions are present and are outside this billing release.

### Local env (not production)

Local `APP_ENV=local`. Price IDs match the live Premium / Plus map. `BILLING_LIFETIME_ENABLED=false`. `MUTQIN_UNRESTRICTED_SUBSCRIPTION=false`. `STRIPE_PORTAL_CONFIGURATION_ID` unset. Secret values were not printed. Production Cloud env remains uninspected.

### Live Stripe before-state

Account Mutqin `acct_1TffhwGnjnR8GCMX`, charges enabled, default currency GBP. Dashboard timezone Europe/London.

Active prices, exact IDs:

| Plan | Amount | Interval | Price ID |
| --- | --- | --- | --- |
| Premium | £2.99 | month | `price_1UZsO6GnjnR8GCMXSV6BF8Ql` |
| Premium | £26.91 | year | `price_1UZslNGnjnR8GCMX8laCHfmS` |
| Premium Plus | £4.99 | month | `price_1UkS0BGnjnR8GCMXaOcWCS45` |
| Premium Plus | £44.91 | year | `price_1UkS0CGnjnR8GCMXpTTT8jqy` |
| Lifetime | £53.82 | one-time | `price_1UZslOGnjnR8GCMXZhXOb4X6` still active |

Premium prices still carry legacy `pro_*` metadata. Inactive prices unchanged: £9.99 / £17.99 / £5.99 / £53.91. Products: active Premium `prod_VZDCH6E8lREKIy`, archived Premium `prod_VZDCvopZl8MXmZ`, active Premium Plus `prod_Vm00vPSdUyL84g`.

Four active subscriptions, all monthly, trial fields null, automatic tax off:

| User | Subscription | Price | Cancel shape |
| --- | --- | --- | --- |
| 55 | `sub_1UkiHsGnjnR8GCMXaWCHpzpF` | Premium `price_1UZsO6…` | `cancel_at` = item period end `2027-01-09T10:38:35Z`, `cancel_at_period_end=false` |
| 56 | `sub_1Ukj8zGnjnR8GCMXQxkBKifj` | Premium `price_1UZsO6…` | `cancel_at` = item period end, `cancel_at_period_end=false` |
| 59 | `sub_1UklJEGnjnR8GCMX6MmbE1Pe` | Plus `price_1UkS0B…` | no scheduled cancel |
| 60 | `sub_1UkoArGnjnR8GCMXDdf1yI0H` | Plus `price_1UkS0B…` | `cancel_at` = item period end `2027-01-09T16:54:47Z`, `cancel_at_period_end=false` |

Webhook `we_1UY4mBGnjnR8GCMXLjIsdDpH`: enabled, URL `https://app.mutqin.ai/api/stripe/webhook`, `api_version=null`, events still only `checkout.session.completed` and subscription created/updated/deleted.

Portal `bpc_1UkiKyGnjnR8GCMXA5OOpidJ`: default, plan updates disabled, one-month pause enabled, cancel at period end, `trial_update_behavior=end_trial`, default return / privacy / terms URLs null.

Unsuccessful webhook deliveries: **21** events, `has_more=false`, all `pending_webhooks=1`, created 9 December 2026 10:39–16:59 UTC. Types: 4 Checkout completed, 4 subscription created, 13 subscription updated. Event API version `2026-05-27.dahlia`. Latest unrelated live events (`balance.available`, payouts) show `pending_webhooks=0` because they are not subscribed.

No material drift from the Phase 7 live snapshot.

### Production surfaces

| Check | Result |
| --- | --- |
| `https://mutqin.ai/health` | `{"status":"degraded"}` |
| `https://app.mutqin.ai/health` | `{"status":"degraded"}` |
| Unsigned webhook POST | HTTP 400 on both hosts |
| Production `/pricing` title | Still “Free and Pro Hifz Plans” |
| Production amounts | £2.99 / £4.99 monthly; yearly £26.91 / £44.91 present in page payload |
| Production lifetime / trial copy | Page payload still has `lifetimeEnabled:true` and guest CTA `Start free trial` |
| Production Cloud env, workers, scheduler, DB rows, backups | Not inspected |

Signed-in production access snapshots were not taken. Creating accounts, consuming quota, live Checkout, event replay, and mutating reconciliation were out of scope.

## Ordered runbook — not executed

Phase 7 dependency order remains the plan. Every write below was skipped.

| Step | Intended action | Result |
| --- | --- | --- |
| 1 | Verify production env mappings, HTTPS webhook, signing-secret presence, queues, scheduler, reconcile jobs | BLOCKED. Production env unread. Local secret names present. Public webhook route rejects unsigned posts. Health degraded. |
| 2 | Deploy compatible schema/code; approved migrations; backfill dry-run then apply | SKIPPED. No release SHA. No approval. Production backup evidence missing. |
| 3 | Apply Stripe changes only after compatible handlers/UI are live | SKIPPED. Handlers are not in production. Webhook deliveries still pending. |
| 4 | Refresh caches and restart workers | SKIPPED. No deploy. |
| 5 | Enable agreed features after prerequisites | SKIPPED. Production still serves the previous pricing UI. |

No live write, so no before/after patch, operation ID, or idempotency key exists.

## Proposed live Stripe diff — still not approved, still not executed

These remain proposals from Phase 7. They are not authorised by this phase.

| Object | Current | Proposed later | Why blocked now |
| --- | --- | --- | --- |
| `we_1UY4mBGnjnR8GCMXLjIsdDpH` | 4 events; URL and `api_version` unchanged | Add async Checkout success/failure, pause/resume, `trial_will_end`, invoice paid/failed/action-required, `charge.refunded`. Keep the existing four events. Do not change URL or API version. | B1 pending deliveries; handlers not deployed; no approval |
| `bpc_1UkiKyGnjnR8GCMXA5OOpidJ` | return/privacy/terms null; plan updates off | Set return URL to the existing billing return path; privacy `https://mutqin.ai/privacy`; leave plan updates disabled; terms unresolved | No approval; terms page decision missing |
| Catalogue / prices | Current IDs and amounts | No create, archive, or reprice | Out of scope unless separately approved |
| Tax / Trial Offers / portal plan changes | tax unspecified; plan updates off | No change | Unresolved or previously decided off |

Do not run `mutqin:stripe-provision-live` for this rollout.

## Stop / recover

No containment or rollback was required. No live change was made, so there is nothing to reverse.

If a later approved rollout starts: halt on failed health, access regression, unexpected charge, data anomaly, or threshold breach. Roll back code, schema, and Stripe settings independently. Do not restore an old database over later payments, disable all webhooks, or replay live events until handlers match.

## Remaining monitoring

Not started. After a future deploy, observe webhook pending/fail count, inbox lag, queue backlog, payment/access mismatches, and quota errors. Follow-up remains 24–72 hours and the next renewal cycle. Those checks are assigned only after an owner is named.

Pending live evidence after any future deploy: durable webhook processing, production stored tiers for users 55/56/59/60, signed-in Free/Premium/Plus access snapshots, monthly/yearly parity, and cancellation display for the three `cancel_at` subscriptions.

## Decisions still required

1. Explicit Phase 8 approval naming release SHA, production environment, and exact live diff.
2. Resolve or explicitly waive Phase 7 blockers B1–B11.
3. Commit a clean billing release that excludes unrelated CSS deletions.
4. Lifetime £53.82 future sales, lifetime tier, and refund revocation.
5. Inactive £5.99/£53.91 mappings.
6. Tax treatment.
7. Portal terms URL, or an explicit decision to leave it unset.
8. Production backup confirmation and accountable owner.
9. Numeric monitoring thresholds.

Phase 9 must not treat this blocked preflight as a deployed policy revision.
