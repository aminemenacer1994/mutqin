# Controlled billing rollout approval

Policy pin: **Phase 3.5 matrix + catalogue `2` + granular capability map**.

## Operator instruction (30 December 2026)

The product owner directed: **execute the billing remediation sequence in order** (commit → webhook diagnosis → health prerequisites → production env verification → deploy/migrate/backfill → Stripe sync → QA).

This record satisfies the Phase 8 *missing approval* item once a **release SHA** is filled in below and Laravel Cloud production is the deploy target.

## Release

| Field | Value |
| --- | --- |
| Release SHA | `25e82bab` (includes `9234c510` billing implementation + rollout URL pin) |
| Production hosts | `https://mutqin.ai`, `https://app.mutqin.ai` |
| Rollback SHA (pre-billing) | `c86f375921b12248b3d3b6e2624ad691b7e863f2` |
| Commercial waivers | `docs/billing-commercial-decisions.md` |

## Approved production steps

### One orchestrated path (recommended)

```bash
# Laravel Cloud shell (assets already built in deploy pipeline):
MUTQIN_DEPLOY_STAGE=production MUTQIN_SKIP_ASSET_BUILD=1 \
  bash scripts/billing/controlled-rollout.sh

# After MySQL snapshot + count review:
MUTQIN_BACKUP_CONFIRMED=1 MUTQIN_BILLING_BACKFILL_APPLY=1 \
  MUTQIN_DEPLOY_STAGE=production MUTQIN_SKIP_ASSET_BUILD=1 \
  bash scripts/billing/controlled-rollout.sh

# Live Stripe webhook events + portal URLs + resend pending deliveries:
MUTQIN_STRIPE_LIVE_SYNC=1 MUTQIN_STRIPE_RESEND_EVENT_IDS=evt_…,evt_… \
  MUTQIN_DEPLOY_STAGE=production MUTQIN_SKIP_ASSET_BUILD=1 \
  bash scripts/billing/controlled-rollout.sh
```

### Verify only (no migrate / no Stripe writes)

```bash
bash scripts/billing/billing-post-deploy-verify.sh
```

### Manual substeps

1. `scripts/deploy/production-release.sh` with `MUTQIN_DEPLOY_STAGE=production`
2. `php artisan mutqin:billing-backfill --dry-run` then apply after count review
3. `php artisan mutqin:stripe-billing-rollout --target=live --apply` **only after** deploy + webhook secret verified (B1)
4. `bash scripts/billing/stripe-resend-pending-webhook-deliveries.sh --apply` (or Dashboard resend)
5. `php artisan billing:qa --mode=live-readonly …` and sandbox E2E when isolated env exists

## Live Stripe objects (no URL / api_version change)

| Object | ID |
| --- | --- |
| Webhook | `we_1UY4mBGnjnR8GCMXLjIsdDpH` |
| Portal | `bpc_1UkiKyGnjnR8GCMXA5OOpidJ` |

Event list and portal URLs: `config/billing_rollout.php` and `docs/billing-launch-readiness.md` §Remaining live-change diff.

## Preconditions still requiring Cloud / Dashboard

- B1: `STRIPE_WEBHOOK_SECRET` matches Stripe signing secret; replay 21 pending events after deploy
- B3: production env price IDs and subscription rows for users 55, 56, 59, 60
- B10: Laravel Cloud MySQL snapshot ID recorded before backfill apply
- B11: `/health` ok (scheduler + queue worker)