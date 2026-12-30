# Billing commercial decisions (30 December 2026)

Recorded defaults for Phase 7 blockers that are policy choices, not code defects. Waivers here unblock rollout planning; live Stripe still needs explicit approval in `docs/billing-controlled-rollout-approval.md`.

| ID | Decision | Choice | Notes |
| --- | --- | --- | --- |
| B5 | Lifetime `pro_lifetime` £53.82 | Keep price active in Stripe; **checkout disabled** via `BILLING_LIFETIME_ENABLED=false` | No new lifetime sales until a dedicated tier decision. Existing lifetime buyers keep lifetime access (no automatic revocation). |
| B6 | Inactive £5.99 / £53.91 prices | **Preserve stored tier** on user rows; do not remap by amount | Backfill must not guess Premium vs Plus for legacy rows. |
| B8 | Portal terms URL | **Unset** until `/terms` exists | Return URL `https://mutqin.ai/progress?tab=profile&section=subscription`; privacy `https://mutqin.ai/privacy`. |
| B10 | Customer Portal subscription pause | **Enabled** (`mode=void`) via `BILLING_PORTAL_PAUSE_ENABLED` (default true) | Stripe `status=paused` ends paid access in Mutqin; collection-only pause does not (`BillingLifecyclePhase3Test`). Disable pause in Portal if product later wants billing-only pauses without access change. |
| B9 | Tax | **No automatic tax** in this rollout | `tax_behavior` stays unspecified; do not enable Stripe Tax without a separate compliance review. |
| — | AI Recall / session voice-assistant | **Unclassified** | Not in Phase 3.5 matrix; not gated as paid features in this release. |

Owner: product/engineering (Mutqin). Review again before enabling lifetime checkout or automatic tax.