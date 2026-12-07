# Phase 6 — Administration and final audit

Date: 7 December 2026.

Automated checks below were run with `php artisan test` against the local suite. The new admin subscription screen was not opened in a browser.

## What changed

Super Admin subscription management is on the existing admin dashboard and API.

- Overview counts come from live user rows. Seeded demo mailboxes are excluded. Monthly and annual recurring revenue use paid Stripe plan prices only. Trials, lifetime purchases, and complimentary access are not revenue.
- Complimentary Premium or Premium Plus is stored on `admin_complimentary_tier` and `admin_complimentary_until`. Grant, expiry, and revoke do not write Stripe customer, subscription, plan, or status columns. Referral `complimentary_pro_until` is left in place.
- Sensitive actions require `confirmed: true`. Each grant, expiry change, revoke, allowance reset, and billing-column edit is written to `subscription_admin_audit_logs`.
- Allowance reset clears today’s AI check, Find an Ayah, or assigned-task counters for that account. Provider-cost rows cannot be reset. Another account’s counters are not touched.
- Plan names in the admin directory and profile tier label are Free, Premium, and Premium Plus. Stored tier `pro` still means Premium Plus.
- Teacher-assigned AI recitation, when the task link matches the student and the ayah range, draws on the teacher or institution allowance. It does not consume the student’s personal AI counter, and a forged task id does not open a token.
- Bulk billing-status edits now save through the user model, so the entitlement version updates, and they are audited.

## Pass / fail

| Check | Result | Evidence |
| --- | --- | --- |
| Subscription overview from live rows | Pass | `Phase6SubscriptionAdministrationTest` |
| Complimentary access separate from Stripe | Pass | Same suite; referral month still survives revoke |
| Confirmation and audit log | Pass | Unconfirmed grant returns 422 and writes nothing |
| No card or payment-method fields on the admin payload | Pass | Response whitelist |
| Allowance reset cannot target provider cost or another user | Pass | Same suite |
| Free, Premium, Premium Plus, trial, expired trial, complimentary, cancelled, failed payment, downgrade | Pass | Account matrix test |
| Super Admin `menacer72@gmail.com` unrestricted, billing tier unchanged | Pass | Matrix test and `BillingLifecyclePhase4Test` |
| Premium does not grant teacher or parent access | Pass | Matrix test |
| Role change does not reset personal usage | Pass | Matrix test |
| Parent without an approved child link is denied | Pass | `ParentAccessAuthorizer` |
| Teacher-assigned AI uses the teacher allowance | Pass | Token mint plus reservation test |
| Forged assignment id is rejected | Pass | 422, no personal counter change |
| Private beta checkout stays closed | Pass | Phase 6 and phase 4 tests |
| Beta teacher daily AI limit stays 5 | Pass | `resolvedDailyLimit` on the beta host |
| Webhook signature, duplicate delivery, expiry, downgrade, trial | Pass | Existing billing suites, re-run |
| Atomic AI reservation and duplicate submit | Pass | `CoreFeatureEnforcementTest`, `SubscriptionBillingTest` |
| Admin directory, create, and bulk status | Pass | `AdminDashboardTest` |
| Saved sessions ignore teacher-assigned rows | Pass | Existing enforcement test |
| Admin subscription screen in the browser | Not run | API and Vue wiring only |
| Dark mode, mobile layout, accessibility, cross-device sync | Not re-run | No new browser pass this phase |
| Live Speechmatics invoice as the cost figure | Not available | Admin cost uses `BILLING_AI_CHECK_COST_PENCE` (default 2) |

## Migration

`database/migrations/2026_12_07_170000_add_admin_complimentary_access_and_audit.php`

Adds `users.admin_complimentary_tier`, `users.admin_complimentary_until`, and `subscription_admin_audit_logs`.

Apply with the normal deploy migration. The admin subscription API returns errors until this migration has run.

## Rollback

1. Deploy the previous application revision.
2. If this migration is the latest one, run `php artisan migrate:rollback --step=1`.
3. That drops the audit table and the two admin complimentary columns. Referral complimentary Pro and Stripe subscription columns are not in this migration.
4. Do not roll back `2026_12_07_160000_add_billing_lifecycle_columns` or `2026_12_07_160000_add_feature_allowance_reservations` as part of this rollback. Those belong to the earlier billing work already in the tree.
5. Complimentary grants made after the migration are removed with the columns. Paid Stripe state is unchanged by those grants, so paid access remains.

## Files for this phase

- `app/Http/Controllers/Api/Admin/SubscriptionController.php`
- `app/Http/Controllers/Api/Admin/DashboardController.php`
- `app/Http/Controllers/Api/Billing/FeatureAllowanceController.php`
- `app/Models/SubscriptionAdminAuditLog.php`
- `app/Models/User.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/AdminSubscriptionService.php`
- `app/Services/AdminDashboardService.php`
- `app/Services/Billing/SubscriptionEntitlement.php`
- `app/Services/Billing/UsageService.php`
- `app/Services/Memorisation/RecitationAssessmentService.php`
- `app/Support/Billing/SubscriptionAccess.php`
- `config/billing.php`
- `config/mutqin.php`
- `database/migrations/2026_12_07_170000_add_admin_complimentary_access_and_audit.php`
- `lang/en/admin.php`
- `lang/en/billing.php`
- `lang/en/profile.php`
- `lang/ar/profile.php`
- `lang/es/profile.php`
- `lang/fr/profile.php`
- `resources/js/locales/en.json`
- `resources/js/scripts/api/admin.js`
- `resources/js/views/AdminDashboard.vue`
- `resources/js/views/AdminDashboard.css`
- `resources/js/views/Memorisation.js`
- `routes/api.php`
- `routes/web/app.php`
- `tests/Feature/Phase6SubscriptionAdministrationTest.php`
- `docs/phase-6-subscription-administration-audit.md`

The working tree also contains earlier uncommitted subscription work. This list is only the phase 6 administration pass.

## Production blockers

- Run the new migration before opening the subscription admin actions.
- The 30-day AI cost card is an estimate from `BILLING_AI_CHECK_COST_PENCE`, not a provider invoice.
- Institution and teacher catalog plans are still unset. Assigned-task AI therefore uses `MUTQIN_ASSIGNED_AI_CHECKS_PER_DAY` (default 20) on the teacher. A configured `plans.audiences.institution.plan` or `plans.audiences.teacher.plan` replaces that default. The beta teacher’s own 5 daily checks are unchanged.
- Lifetime checkout stays off unless `BILLING_LIFETIME_ENABLED` is turned on. This phase does not turn it on.
- Public checkout on the beta host stays disabled.
- Older checkout sentences in `lang/en/billing.php` still say “Pro” in a few places. Admin and profile labels now say Premium Plus.
- The new admin screen still needs a logged-in browser pass on desktop and a narrow viewport before calling the UI done.
