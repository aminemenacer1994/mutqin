# Mutqin 2.0 — Implementation progress

## Explicit homework reopening (14 Dec 2026)

- User authorized a new reopening workflow. Added a confirmed Reopen homework action to completed Homework and student-profile details, sharing one component and teacher API endpoint.
- Reopening records the teacher, prior approval date and optional note; earlier submissions and feedback stay saved. Fresh linked practice and another student submission are required before approval. Task-specific audio requirements remain unchanged.
- Owner/consent checks, a request UUID and review-version checks prevent unauthorized, duplicate and stale reopening requests. Completed linked plans and reminders return to an appropriate open state; an existing active plan is respected and archived plans stay archived.
- Five API tests pass (60 assertions), covering the full repeated submission cycle, permission failures, stale retries, audio requirements, reminders and plan conflicts. The timeline regression also passes. Reopening passed browser save/reload and confirmation checks at 320/390/768/1440 in light/dark. The expanded PHP regression has 115 passes and the same 6 baseline failures (121 tests, 1,601 assertions). Full browser/build verification is recorded in the [mobile audit](MOBILE_TEACHER_OVERHAUL.md).


## Mobile teacher overhaul (13 Dec 2026)

- Implemented the mobile Home, Students, Homework, student profile, Attendance, Learning Plans, Messages and More layouts using the existing teacher shell and tokens. Complex teacher dialogs now fill the phone viewport; desktop tables and sidebar remain available above the existing 992px breakpoint.
- Simplified student/plan rows and homework actions, added a direct Add student form through the existing import/enrolment service, retained bulk homework selection, and added profile shortcuts to plans and messages. The five bottom destinations are Home, Students, Homework, Messages and More; the header avatar opens Profile.
- Fixed long-name wrapping, cramped audio transport controls, mobile disclosure defaults, touch selection, More-menu focus restoration, bottom-navigation overlap, and the message composer at short viewport heights. Audio remains required only on tasks configured to require it, as explicitly requested.
- Production build, theme CSS gate, five focused JavaScript test files, and mobile browser validation passed. The matrix covers 320, 360, 375, 390, 393, 412, 430, 480, 768, 1024 and 1440px, light/dark mode, landscape, and separate 200% text checks. Registration/onboarding and CSV import passed at 390/768/1440px.
- Actual local workflows exercised: student creation/double-click protection, profile messaging, text and synthetic voice feedback, recording playback, bulk homework assignment, review completion, return for correction, resubmission/approval, attendance persistence, and plan creation/editing. Empty/loading/error/retry states and avatar navigation passed.
- Backend regression: 102 of 108 tests passed (1,490 assertions); all six failures also reproduce on an isolated unchanged HEAD checkout. They concern two audio URL responses, a learner endpoint, revoked-beta login redirect, and two invite-registration expectations. These failures were present before the reopening backend addition documented above.
- Remaining scope decisions: attendance retains its existing automatic saves; no duplicate Save button was added. The reopening rule conflict was resolved by explicit user authorization on 14 December; see the update above. Physical iOS Safari/Android keyboard and safe-area behavior still require device QA.
- Full route/component audit, reproduction notes, and evidence: [MOBILE_TEACHER_OVERHAUL.md](MOBILE_TEACHER_OVERHAUL.md).

## Teacher mobile simplification (10 Dec 2026)

- Reduced the first screen of Students, Assignments, Plans, and Attendance by keeping search and primary actions visible while moving secondary filters into expandable controls on mobile. Desktop filters stay visible.
- Made student cards show the two main homework measures first, with the other progress measures expandable. Assignment counts now use a compact horizontal strip; account tabs use a balanced two-column layout.
- Reworked student profile and recitation history spacing so names, dates, and review actions have full width on phones. Switching Messages from a student thread to Parents now shows the parent inbox instead of the previous thread.
- Verified the production build, relevant teacher JavaScript checks, and a signed-in browser pass at 320, 390, 768, and 1440 px. No horizontal document overflow or page errors were observed in the checked teacher views.

## Progress and recitation UI refinement (9 Dec 2026)

- Reworked the active desktop Progress view: shorter Learning tracks, a four-metric paid Insights summary, full-width Weak Ayahs rows, and a flatter two-column chart grid. The one-check comparison notice is now compact and no longer dominates the chart area.
- Rebuilt the shared report dialog with a clear header, grouped controls, close action and a visible Premium requirement when a Free user selects Advanced analytics. Changing away from Advanced resets CSV to PDF so the form cannot retain a disabled format.
- Further simplified the active Recite Check Results modal: plain result hero, quieter disclaimer, and one expandable detail section without a repeated heading. The earlier plan-aware Free/Premium/Premium Plus behavior remains intact.
- Wording-match trend charts now require two scored observations; a single assessment remains visible in metrics without implying a trend.
- Rendered review completed with a local synthetic Premium Plus account and Playwright. The active `/progress` route, Weak Ayahs rows, Advanced charts, report dialog, and actual result modal were captured in `docs/mutqin-2.0/evidence/`. The account was granted only a local complimentary entitlement and never touched Stripe.
- The live result exposed two presentation defects during review: `tier=pro` was labeled Premium, and a scored 80% appeared beside 5/6 matched words without explanation. The modal now reads the canonical Premium Plus plan and explains the difference between scored accuracy and the simple word ratio.
- Mobile screenshots and computed-style checks confirmed the result's paid-plan shell is flat, with no nested result card or pill-like stat cards. A 320, 390, 768, 1024, 1440 and 1920 px viewport sweep found no document-level horizontal overflow. The Advanced view also rendered in dark mode.
- A real report PDF was downloaded from the browser and visually inspected. The inspection revealed a transparent page background, which was fixed with explicit white A4 fills. Pagination now flows across three pages rather than four forced pages; the regenerated first page visibly embeds the activity chart and consistency heatmap, and the file contains chart image objects.
- The local synthetic Premium Plus account and all seeded review attempts, assessments and weak spots were removed after browser review. Screenshot and PDF artifacts remain as review evidence; no live customer or Stripe record was changed.
- Final backend regression caught unrelated in-flight edits that had granted Free accounts advanced analytics and unrestricted checks, removed weak-spots API gates, and hidden pricing navigation. Restored the stated plan boundaries and route guards; `SubscriptionBillingTest`, `IndividualProgressTest`, and `AdvancedAnalyticsTest` now pass: 40 tests, 251 assertions. No other user data was altered.
- Final JavaScript review passed 10 focused checks across report data, AI score presentation, result layout and recommendation behavior. The production Mix build, theme CSS gate and `git diff --check` also pass.

## Individual Mutqin critical overhaul (9 Dec 2026)

| Phase | Status | Notes |
|---|---|---|
| 1. Premium AI allowance | Implemented; automated checks pass | Root cause was same-day pre-Premium assessments being counted in reservation seeding and fallback usage. Added durable `premium_ai_allowance_started_at`, first-activation handling without reactivation resets, and entitlement-eligible scored-attempt counts. Failed/repeated-submission coverage passes. Browser allowance walkthrough remains unverified. |
| 2. Recite results modal | Implemented; rendered browser review passed | Active `Memorisation.vue` / `Dashboard.vue` mounts use `WorkspaceAiReciteResultModal.vue`. Rebuilt the compact results hierarchy, Arabic focus rows, reference audio, expandable details, score-method explanation when the percent differs from a simple ratio, and one wording/Tajweed disclaimer. Actual saved synthetic result rendered at 80% with 5/6 matched words and Premium Plus labeling. |
| 3. Weak Ayahs | Implemented; API tests pass | Free API payload now locks and omits weak rows. The active desktop and mobile progress views have paid-only summary, filters, individual ayah rows, highlighted words, attempt/score/date metadata and focused retry/revision actions. Browser permission and navigation walkthrough remain unverified. |
| 4. Advanced analytics | Implemented; rendered charts reviewed | Added surah performance, activity consistency and comparable repeated-ayah series to the live Chart.js dashboard. The activity bars separate completed AI checks from revision sessions; active days include either activity. Filters and deterministic insights are based on the selected report payload. Actual two-check synthetic data rendered in desktop and mobile dark mode. |
| 5. PDF analytics | Implemented; actual download inspected | Client export renders line/bar charts and a high-resolution activity heatmap into the PDF, with surah performance and weak-ayah improvement charts only when data supports them. Export data comes from the same filtered report view. A real downloaded PDF was rendered; the white A4 background and embedded activity chart were visually confirmed. |
| 6. Responsive/browser verification | Browser review completed for redesigned views | Playwright ran under approved local browser permissions. Actual screenshots cover desktop Progress, Weak Ayahs, Insights, modal, report dialog, mobile layouts and dark mode. All requested viewport widths showed no document-level overflow. No live subscription was modified. Allowance and Stripe transition browser scenarios remain outside this UI review. |

### Verification log (9 Dec 2026)

- `php artisan test tests/Feature/SubscriptionBillingTest.php tests/Feature/IndividualProgressTest.php tests/Feature/AdvancedAnalyticsTest.php` — 40 passed, 251 assertions.
- `node --experimental-vm-modules --test tests/js/advanced-analytics-view.test.mjs tests/js/post-session-recommendation-modal.test.mjs tests/js/analytics-modal-behaviour.test.mjs` — 13 passed.
- `npm run lint:imports` — passed (629 files).
- `npm run build` — Laravel Mix production build and theme CSS gate passed.
- `git diff --check` — passed.
- The initial browser process was denied by macOS sandbox permissions. Playwright was then run with the approved local browser escalation; visual QA and real PDF inspection completed in the refinement pass above.

## Selected-account Premium Plus access (9 Dec 2026)

- Admin-created Premium and Premium Plus accounts now receive complimentary entitlement in the same database transaction as account creation. This removes the previous second-request failure gap where a selected account could be created without its intended access.
- Existing-user complimentary grants, expiry changes, and revocation remain admin-only, audited, and separate from Stripe billing. Normal self-service Premium Plus checkout remains paid.
- Verified with `php artisan test --filter='Phase6SubscriptionAdministrationTest'` — 10 passed, 94 assertions. The selected Premium Plus account had the Premium Plus entitlement while Stripe subscription fields stayed unset; invalid grants roll the account creation back. `npm run build` and `git diff --check` passed.

## Editorial master prompt (26 Nov 2026, evening)

| Item | Status | Notes |
|------|--------|-------|
| Seven-section preview homepage IA | Done | `Homepage.vue` — explorer canvas, personal learning, pricing teaser, closing CTA |
| Locked preview palette (§4.1) | Done | `preview-editorial-tokens.css` + `preview-theme-locked-tokens.json` |
| Theme regression test (§0) | Done | `tests/js/landing-preview-theme-regression.test.mjs` |
| Newsreader / Inter on `/preview` | Done | `preview/home.blade.php` font preload |
| §11 visual/media evidence | Pending | See `COMPLETION_SUMMARY.md` |

| Group | Scope | Status | Verified |
|-------|--------|--------|----------|
| A | `/preview` gate, copy overrides, robots, tests | **Complete** | PHPUnit + JS static (26 Nov 2026) |
| B | Ecosystem + authentic teacher UI on `/preview` | **Complete** | PHPUnit + JS static (26 Nov 2026) |
| C | `/preview/teachers`, `students`, `parents` | **Complete** | PHPUnit + JS static (26 Nov 2026) |
| D | `/preview/learning`, `institutions` | **Complete** | Re-audited 26 Nov 2026 (PHPUnit + JS static + claim checks) |
| E | Pricing vs business PDFs | **Complete** | PHPUnit + JS static (26 Nov 2026) |
| F | `/preview/demo` sandbox | **Complete** | PHPUnit + JS static (26 Nov 2026) |
| G | Resources + responsive evidence | **Complete** | Static + optional Playwright (26 Nov 2026) |
| H | Launch QA gate | **Complete** | PHPUnit + JS static + regression smoke (26 Nov 2026) |
| J1 | Sandbox architecture and security | **Complete** | PHPUnit (26 Nov 2026) |
| J2 | Sandbox UI/UX and entry (`/preview/demo`) | **Complete** | PHPUnit + JS static (26 Nov 2026) |
| J3 | Full functional sandbox experiences | **Complete** | PHPUnit + JS static (26 Nov 2026) |
| J4 | Sandbox guided tours, motion, Playwright recordings | **Complete** | JS static + recording scripts (26 Nov 2026) |
| J5 | Sandbox conversion, exit menu, final QA | **Complete** | PHPUnit + JS static; Playwright optional (26 Nov 2026) |
| I | Motion design and UI smoothness (`/preview` only) | **Complete** | JS static + preview regression (26 Nov 2026) |

## Documentation sync (26 Nov 2026)

- `MASTER_REQUIREMENTS.md` aligned with full user brief (Groups A–H, design, authenticity rules).
- `prompts/GROUP_A.md` through `GROUP_H.md` and `prompts/README.md` added.

## Group A — Results (26 Nov 2026)

### Audit (public site preserved)

- `/` still serves `resources/views/home.blade.php` → `Homepage.vue` without `landingPreview`.
- Existing indexable SEO metadata unchanged for `/`.
- Teacher, student, parent dashboards untouched.

### Implemented

| Area | Files |
|------|--------|
| Allowlist | `app/Support/LandingPreviewAccess.php`, `config/mutqin.php` |
| Middleware | `app/Http/Middleware/EnsureLandingPreviewAccess.php` |
| Routes | `GET /preview`, `GET /preview/pricing` |
| Views | `resources/views/preview/home.blade.php`, `preview/pricing.blade.php` |
| Copy | `homepage.preview.*`, `pricingPage.preview.*` |
| SEO | `Disallow: /preview`; preview HTML `noindex` |

### Tests

```bash
php artisan test tests/Feature/LandingPreviewAccessTest.php
node --test tests/js/landing-preview-homepage.test.mjs
```

## Group B — Results (26 Nov 2026)

### Implemented

| Area | Files |
|------|--------|
| Protected PNGs | `resources/marketing/preview-2.0/*.png` (from `reference/screenshots/`) |
| Asset delivery | `LandingPreviewAssets`, `LandingPreviewAssetController`, `GET /preview/assets/{asset}` |
| Preview UI | `Homepage.vue` — ecosystem list, classroom spotlights, preview hero browser frame |
| Styles | `Homepage.css` — `.preview-browser`, `.preview-ecosystem`, `.preview-classroom` |
| Copy | `en.json` — `homepage.preview.ecosystem.*`, `classroom.*`, hero pillars |

### Tests run

```bash
php artisan test tests/Feature/LandingPreviewAccessTest.php
node --test tests/js/landing-preview-homepage.test.mjs
```

### How to review

1. Sign in as `menacer72@gmail.com` (verified).
2. Open `http://127.0.0.1:8000/preview`.
3. Confirm ecosystem section, four classroom spotlights, and hero teacher overview image load from `/preview/assets/overview.png`.
4. Confirm `/` still shows the original phone hero fan (no preview sections).

## Group C — Results (26 Nov 2026)

### Implemented

| Area | Files |
|------|--------|
| Routes | `/preview/teachers`, `/preview/students`, `/preview/parents` |
| Views | `resources/views/preview/teachers.blade.php`, `students.blade.php`, `parents.blade.php` |
| UI | `PreviewAudiencePage.vue`, `PreviewAudiencePage.css` |
| Copy | `previewTeachers.*`, `previewStudents.*`, `previewParents.*` in `en.json` |
| Cross-links | Ecosystem role titles on `/preview` link to audience pages |

### Tests run

```bash
php artisan test tests/Feature/LandingPreviewAccessTest.php
node --test tests/js/landing-preview-audience.test.mjs
node --test tests/js/landing-preview-homepage.test.mjs
```

## Group D — Results (26 Nov 2026, re-audit same day)

### Implemented

| Area | Files |
|------|--------|
| Routes | `/preview/learning`, `/preview/institutions` |
| Views | `resources/views/preview/learning.blade.php`, `institutions.blade.php` |
| UI | Extended `PreviewAudiencePage.vue` (`learning`, `institutions`, public + protected images) |
| Copy | `previewLearning.*`, `previewInstitutions.*`; Premium callout links to `/preview/pricing` |
| Cross-links | Ecosystem personal + institution rows on `/preview` |

### Re-audit (26 Nov 2026)

Cross-checked against `docs/mutqin-2.0-audit.md`, `config/billing.php`, `LandingPreviewAssets`, and organisation admin services.

| Check | Result |
|-------|--------|
| Memorisation + connect-on-one-account claims | Match learner workspace + `ConnectionOnboardingController` |
| AI recite daily allowance | Matches `billing.limits.*.ai_assessments_per_day` via `UserAiReciteUsageService` |
| Premium note (entitlement, not role) | Aligned; copy no longer implies saved history is premium-only |
| Institution staff invites + audit | Match `OrganisationInstitutionService` / invitation audit records |
| Cross-institution transfer | Explicitly marked unavailable in copy |
| Teacher feature gate | Institution footnote mentions teacher features must be enabled |
| Screenshots | Learning: `public/images/landing/2026-11-*`; institutions: protected `students` + `assignments` PNGs (Nov 2026 teacher captures) |
| Duplicate signup flows | None on audience pages |

### Fixes applied (re-audit)

- `previewLearning.premium.note` and AI capability copy aligned with billing limits (not marketing-only FAQ numbers).
- `previewInstitutions` staff + footnote tightened for configuration / teacher-feature gating.
- Added `tests/js/landing-preview-group-d.test.mjs`; extended audience + homepage JS static tests.
- Refreshed all `resources/marketing/preview-2.0/*.png` from Nov 2026 teacher session captures; manifest in `docs/mutqin-2.0/reference/screenshots/MANIFEST.md`.
- Institutions spotlight secondary → `assignments`; `/preview` classroom uses `overview-priorities` + `assignment-create`; teachers spotlight → `review-detail`.

### Tests run

```bash
php artisan test tests/Feature/LandingPreviewAccessTest.php
node --test tests/js/landing-preview-audience.test.mjs
node --test tests/js/landing-preview-homepage.test.mjs
node --test tests/js/landing-preview-group-d.test.mjs
```

### Limitations

- Individual commercial claims reconciled on preview pricing (Group E); teacher/institution PDF tiers still not sold.
- Optional Playwright captures: run `landing-preview-responsive-audit.cjs` with preview credentials.
- Institution admin UI not shown; copy states staff invites and audit exist where enabled.

### Blockers / notes

- Phase 03 route scaffold for `/preview/teachers` etc. completed in Group C.

## Group E — Results (26 Nov 2026)

### Goal

Align `/preview/pricing` with `Mutqin_2.0_Business_Model.pdf` and live `config/billing.php` without changing Stripe products or public `/pricing`.

### Implemented

| Area | Files |
|------|--------|
| Preview copy | `pricingPage.preview.*` — disclaimer, teacher/institution honesty, PDF mismatch note |
| UI | `PricingPage.vue` — preview-only commercial notes block |
| Styles | `pricing-page.css` — `.pricing-preview-notes` |
| Tests | `LandingPreviewPricingAlignmentTest.php`, `landing-preview-pricing.test.mjs` |

### PDF → config reconciliation

Source: `docs/mutqin-2.0/reference/Mutqin_2.0_Business_Model.pdf` (proposals; PDF states prices are not confirmed live plans).

| Business model claim | Config / code | Status | Test evidence |
|----------------------|---------------|--------|---------------|
| Individual Free £0 | `billing.plans.free` | **Verified** | `LandingPreviewPricingAlignmentTest::test_billing_display_amounts_match_audited_config` |
| Individual Premium £2.99/mo | `premium_monthly` → 299 pence | **Verified** | Same + layout `mutqinBilling.premiumMonthly` |
| Individual Premium Plus £5.99/mo (proposed) | `premium_plus_monthly` → **£4.99** (499 pence) | **Mismatch (disclosed on preview)** | Preview `pdfMismatchNote`; no public copy change |
| Free: limited AI + saved sessions | `billing.limits.free.*` | **Verified** | `SubscriptionBillingTest`, `LandingPreviewPricingAlignmentTest::test_entitlement_limits_match_billing_config` |
| Premium: higher AI + tools | `billing.limits.premium.*`, `SubscriptionEntitlement` | **Verified** | `SubscriptionBillingTest` (FIND_AYAH, WORD_BY_WORD gates) |
| Premium Plus: unlimited AI / analytics | `User::hasProAccess()` → null daily limit | **Verified** | `SubscriptionBillingTest` (pro tier AI limit null) |
| Teacher Free £0 (class essentials) | No teacher plan keys; teacher features flag | **Verified (free)** | No teacher keys in `config/billing.plans`; preview `teacherNote` |
| Teacher Pro £7.99 | Not in Stripe config | **Not sold** | `test_no_teacher_or_institution_checkout_plans_in_config` |
| Institution from £24.99 | Not in Stripe config | **Not sold** | Same; org features code-only where enabled |
| Students/parents/class core free | Product architecture | **Verified** | `MASTER_REQUIREMENTS.md`, preview copy Groups B–D |
| Annual 25% / lifetime 50% discounts | `billing.php` math | **Verified** | `BillingCheckoutTest` (annual gate) |

### Fixes applied

- Preview pricing page states limits are config-driven and calls out PDF vs live price gaps (Premium Plus £5.99 proposal vs £4.99 config).
- Explicit notes that teacher Pro and institution licence checkout are not live.

### Not changed (per scope)

- Public `/pricing` route and `pricingPage.*` marketing strings (except shared `preview` namespace used only when `landingPreview`).
- Stripe price IDs, `expected_unit_amount`, or checkout flows.

### Tests run

```bash
php artisan test tests/Feature/LandingPreviewAccessTest.php tests/Feature/LandingPreviewPricingAlignmentTest.php tests/Feature/SubscriptionBillingTest.php
node --test tests/js/landing-preview-pricing.test.mjs tests/js/landing-preview-homepage.test.mjs
```

### Limitations

- Business PDF teacher/institution tiers remain roadmap; institution pilots are commercial, not self-serve checkout.
- Regional pricing and sponsored accounts (PDF §04) not implemented.

## Group F — Results (26 Nov 2026)

### Implemented

| Area | Files |
|------|--------|
| Hub | `GET /preview/demo` → `PreviewDemoPage.vue` |
| Personas | `LandingPreviewDemo`, `LandingPreviewDemoController` |
| Subroutes | `/preview/demo/memorisation`, `GET|POST` status/enter, `POST /preview/demo/exit` |
| Labelling | `partials/preview-demo-banner.blade.php` on teacher/student dashboards + guest memorisation |
| Docs | `docs/mutqin-2.0/PREVIEW_DEMO.md` |
| Entry | Preview home “Interactive demo sandbox” → `/preview/demo` |

### Simulated vs live

| Simulated | Live |
|-----------|------|
| Org/platform demo accounts (`@example.com`, `@mutqin.test` markers) | Vue apps, APIs, entitlements on real accounts |
| AI scores, assignment counts from seeders | Preview allowlist gate (`landing.preview`) |
| Guest memorisation (`demo_mode`) | Stripe/billing unchanged |

Parent demo excluded (`ParentDemoCatalog` links a real child mailbox).

### Capture evidence

Manual (allowlisted session): `/preview` → “Open demo hub” → enter **Organisation halaqa teacher** after `mutqin:seed-organisation-network` → banner visible on `/teacher` → **End demo** returns to login.

Automated: `LandingPreviewDemoTest`, `LandingPreviewAccessTest` (demo route).

### Tests run

```bash
php artisan test tests/Feature/LandingPreviewDemoTest.php tests/Feature/LandingPreviewAccessTest.php
node --test tests/js/landing-preview-demo.test.mjs tests/js/landing-preview-homepage.test.mjs
```

## Group G — Results (26 Nov 2026)

### Implemented

| Area | Files |
|------|--------|
| Resources hub | `GET /preview/resources` → `PreviewResourcesPage.vue` |
| Downloads | `GET /preview/resources/files/{business-model\|business-plan}.pdf` (gated) |
| Responsive CSS | `Homepage.css` — `homepage--preview` clip, mobile preview nav/browser rules |
| Accessibility | `main#main-content` on audience, demo, resources pages; existing `focus-visible` on nav |
| Capture tooling | `tests/js/landing-preview-responsive-audit.cjs` → `reference/screenshots/preview-responsive/` |
| Entry | Preview home **Reviewer resources** button |

### Verification matrix

| Width | Theme | Method |
|-------|-------|--------|
| 390 | light/dark | Playwright audit (optional) |
| 768 | light/dark | Playwright audit (optional) |
| 1280 | light/dark | Playwright audit (optional) |
| 1440 | light/dark | Playwright audit (optional) |

Static: `landing-preview-responsive.test.mjs` asserts overflow-related CSS and landmarks (always run).

### Limitations

- Not a full WCAG 2.2 audit; contrast spot-check only via existing theme tokens.
- Playwright PNGs are not committed until the audit script is run locally with credentials.

### Tests run

```bash
php artisan test tests/Feature/LandingPreviewResourcesTest.php tests/Feature/LandingPreviewAccessTest.php
node --test tests/js/landing-preview-resources.test.mjs tests/js/landing-preview-responsive.test.mjs
```

## Group H — Launch QA gate (26 Nov 2026)

### Checklist (see `prompts/GROUP_H.md`)

| Item | Result |
|------|--------|
| Groups A–G requirements | Met in-tree; deferred items documented per group (teacher/institution checkout, WCAG full audit, optional Playwright PNGs) |
| Public `/` and `/pricing` | Unchanged: `home` vs `preview/home`; `content.pricing` vs `preview/pricing` |
| SEO | `Disallow: /preview` in robots; preview HTML `noindex`; `/` remains `index, follow` |
| Business PDF alignment | Group E tests + `LandingPreviewPricingAlignmentTest` (re-run below) |
| Social proof | `TESTIMONIALS_SECTION_ENABLED = false`; placeholders `published: false`; no testimonial block on preview home |
| Product-owner homepage approval | **Not recorded** — required before any cutover (see runbook) |

### Visual / screenshot evidence

| Source | Path |
|--------|------|
| Teacher UI reference (Nov 2026) | `docs/mutqin-2.0/reference/screenshots/` (+ `MANIFEST.md`) |
| Marketing PNGs served on preview | `resources/marketing/preview-2.0/*.png` |
| Responsive audit output (optional, local) | `docs/mutqin-2.0/reference/screenshots/preview-responsive/` |
| Reviewer session uploads (26 Nov 2026) | Cursor attachment assets under project `assets/Screenshot_2026-11-26_*` |

Uploaded captures match preview storytelling: teacher overview, students list, review detail, assignments, learning-plan modal, parent/guardians tab, demo flows — consistent with protected assets, not synthetic UI mocks.

### Regression smoke (core app untouched by preview routes)

```bash
php artisan test \
  tests/Feature/LandingPreviewAccessTest.php \
  tests/Feature/LandingPreviewPricingAlignmentTest.php \
  tests/Feature/LandingPreviewDemoTest.php \
  tests/Feature/LandingPreviewResourcesTest.php \
  tests/Feature/SeoPagesTest.php \
  tests/Feature/SubscriptionBillingTest.php \
  tests/Feature/AuthPageRenderTest.php \
  tests/Feature/ParentPlatformTest.php \
  tests/Feature/TeacherDashboardTest.php

node --test \
  tests/js/landing-preview-homepage.test.mjs \
  tests/js/landing-preview-audience.test.mjs \
  tests/js/landing-preview-group-d.test.mjs \
  tests/js/landing-preview-pricing.test.mjs \
  tests/js/landing-preview-demo.test.mjs \
  tests/js/landing-preview-resources.test.mjs \
  tests/js/landing-preview-responsive.test.mjs
```

**Result (26 Nov 2026):** all commands above passed in local CI-style run (PHPUnit ~28 preview-focused + 71 regression assertions batches; JS 7/7).

### Known limitations (unchanged from A–G)

- Teacher Pro / institution licence not in Stripe; disclosed on `/preview/pricing`.
- Premium Plus PDF price (£5.99) vs config (£4.99) disclosed on preview only.
- Full WCAG audit and committed responsive PNGs remain optional.
- Parent demo persona excluded by design (`LandingPreviewDemoTest`).

### Blockers

- **Homepage cutover:** awaiting signed product-owner approval (checklist item in `GROUP_H.md`).
- **No auto-deploy:** flipping `/` requires manual steps in `HOMEPAGE_FLIP_RUNBOOK.md`.

### Homepage cutover approval

| Field | Value |
|-------|--------|
| Approved by | _Pending_ |
| Date | — |
| Notes | Public marketing routes remain canonical until this row is filled. |

## Group J1 — Sandbox architecture and security (26 Nov 2026)

### Audit (pre-change)

| Area | Finding |
|------|---------|
| Group F hub | Persona enter logged into synthetic users but dropped preview owner allowlist |
| Parent persona | Missing from hub; only teacher/student org + platform teacher |
| Session isolation | Browser session flag only; no server row or cross-visitor boundary |
| Side effects | Billing and mail not globally gated during demo impersonation |

### Implemented

| Area | Files |
|------|--------|
| Persistence | `preview_sandbox_sessions` migration, `PreviewSandboxSession` model |
| Session service | `PreviewSandbox`, `PreviewSandboxService` |
| Middleware | `EnsureActivePreviewSandbox`, `BlockPreviewSandboxSideEffects`; `LandingPreviewAccess::allowedForRequest` |
| Controller | `LandingPreviewDemoController` — owner binding, exit restore, `POST /preview/demo/reset` |
| Personas | `platform_classroom_student`, `platform_classroom_parent` (shared `platform_demo` classroom) |
| Config | `mutqin.preview_sandbox.*` (public access default **false**) |
| Mail guard | `MessageSending` listener when `suppress_outbound_mail` |
| Cleanup | `mutqin:preview-sandbox-cleanup` (hourly schedule) |
| Docs | `prompts/GROUP_J1.md`, `PREVIEW_DEMO.md` |

### Security checks (PHPUnit)

| Test | Evidence |
|------|----------|
| Hub while impersonating | `LandingPreviewSandboxTest::test_preview_hub_accessible_while_impersonating_demo_via_owner_session` |
| Owner restored on exit | `test_demo_exit_restores_preview_owner` |
| Synthetic login without row | `test_synthetic_user_without_sandbox_session_is_rejected` |
| Cross-owner session | `test_cross_owner_sandbox_session_is_rejected` |
| Classroom binding | `test_classroom_persona_mismatch_returns_forbidden` |
| Billing blocked | `test_billing_checkout_blocked_during_sandbox` |
| TTL cleanup | `test_cleanup_command_removes_expired_rows` |

### Tests run

```bash
php artisan test tests/Feature/LandingPreviewSandboxTest.php tests/Feature/LandingPreviewDemoTest.php tests/Feature/LandingPreviewAccessTest.php
```

### Limitations

- Shared seeded classrooms (not per-visitor DB clones); isolation is session authorisation + owner binding.
- Public no-registration demos prepared via `MUTQIN_PREVIEW_SANDBOX_PUBLIC` but intentionally off.
- Full queue/storage boundary tests deferred; mail and checkout guards are in place.

## Group J2 — Sandbox UI/UX and entry experience (26 Nov 2026)

### Implemented

| Area | Files |
|------|--------|
| Entry hub | `PreviewDemoPage.vue`, `PreviewDemoPage.css` — Notion-style picker, live screenshots, explore vs guided launch |
| Experiences | `LandingPreviewDemo::experiences()`, `resolveExperiencePersonaId()` — Teacher, Student, Parent, Personal learning |
| Toolbar | `PreviewSandboxToolbar.vue`, `partials/preview-demo-banner.blade.php` — fixed bottom bar on teacher, student, parent, guest memorisation |
| API | `LandingPreviewDemoController` — `experience` enter, `switch`, `guided`, `walkthrough/restart`; status returns `experiences` |
| Copy | `en.json` — `previewDemo.hero`, `experiences.*`, `launch.*`, `toolbar.*` |
| Routes | `preview.demo.switch`, `guided`, `walkthrough.restart` |

### UX

- Headline **Try Mutqin for yourself** with role list and authentic PNG/JPG previews (`/preview/assets/*`, landing session shot).
- **Launch demo** posts `experience` + optional `guided` flag; no forced onboarding.
- Toolbar: demo indicator, role switcher (classroom-bound), guided toggle, restart walkthrough, reset, exit, get started; session expiry hint when under 30 minutes.
- Restores preview owner when opening personal learning from an impersonated role (Group J1 owner binding preserved).

### Tests run

```bash
php artisan test tests/Feature/LandingPreviewDemoTest.php
node --test tests/js/landing-preview-demo.test.mjs
```

## Group J4 — Interactive guided tours and sandbox motion (26 Nov 2026)

### Implemented

| Area | Files |
|------|--------|
| Tour engine | `composables/sandboxWalkthroughSteps.js`, `composables/useSandboxWalkthrough.js` |
| Overlay UI | `components/preview/PreviewSandboxWalkthrough.vue` (replaces passive coach tips) |
| Sandbox motion | `styles/sandbox-motion.css`, `styles/sandbox-walkthrough.css` |
| Wiring | `partials/preview-demo-banner.blade.php`, `PreviewSandboxToolbar.vue` (`data-sandbox-tour` on role switch) |
| Dashboard hooks | `TeacherNav.vue`, `TeacherHero.vue`, `Dashboard.vue` — `data-sandbox-tour` targets |
| Experiences | `connected` experience + `LandingPreviewDemo::resolveWalkthroughId()` |
| Session | `WALKTHROUGH_ID_SESSION_KEY` on guided enter / restart |
| Recordings | `scripts/preview-sandbox/record-all.mjs`, `lib/demo-session.mjs`; npm `preview-sandbox:record` |
| Copy | `en.json` — `previewDemo.walkthrough.*`, `experiences.connected` |
| Tests | `landing-preview-sandbox-walkthrough.test.mjs` |

### Tours

- **Teacher / Student / Parent / Personal** — contextual spotlight, progress, skip, pause, back; click- and role-switch-advance where possible.
- **Connected** — nine-step cross-persona flow (assignment → student → review → parent) with shared sandbox state.
- **Non-blocking** — scrim does not trap scroll; reduced-motion disables transitions.

### Recording outputs

- WebM (+ optional FFmpeg MP4) under `public/preview-sandbox-recordings/{teacher,student,parent,personal,connected}/` (not `public/preview/` — that path shadows Laravel’s `/preview` hub on `php artisan serve`).
- Requires local preview allowlist login + seeded demo data (`MUTQIN_PREVIEW_EMAIL` / `MUTQIN_PREVIEW_PASSWORD`).

### Tests run

```bash
node --test tests/js/landing-preview-sandbox-walkthrough.test.mjs \
  tests/js/landing-preview-demo.test.mjs
php artisan test tests/Feature/LandingPreviewDemoTest.php
```

### Limitations

- Connected tour advances on genuine UI actions where detectable; complex assignment save/submit may need manual **Continue** on optional steps.
- Automated recordings not committed as binary artefacts in git; scripts produce media on demand.
- Captions/narration tracks deferred; screenshots + video only in this pass.

## Group J3 — Full functional sandbox experiences (26 Nov 2026)

### Audit (pre-change)

| Area | Finding |
|------|---------|
| Marketing demos | Needed explicit live vs simulated labelling per experience |
| Connected flows | Platform/org seeders already link teacher assignments to students |
| Entitlements | No safe way to preview Free / Premium / Premium Plus without Stripe |
| Reset | Cleared quotas only; no optional catalogue restore or confirm step |
| Guided tours | Toolbar flag existed but no in-app coach steps |

### Implemented

| Area | Files |
|------|--------|
| Capability audit | `PreviewSandboxCapabilities`, `GET /preview/demo/capabilities` |
| Catalogue restore | `PreviewSandboxCatalogRestore` (org + platform seeders only) |
| Entitlement overlay | `PreviewSandboxEntitlement`, `POST /preview/demo/entitlement`, `SubscriptionEntitlement` integration |
| Guided coach | `PreviewSandboxWalkthroughCoach.vue`, walkthrough copy in `en.json` |
| Toolbar | Persona switch, tier selector, confirm reset + optional restore |
| Guest memorisation | `demo-memorisation.blade.php` uses overlay tiers for Vue auth props |
| Docs | `prompts/GROUP_J3.md`, `PREVIEW_DEMO.md` (J3 section) |

### Connected state (verified)

| Flow | Evidence |
|------|----------|
| Teacher assignments → students | `LandingPreviewSandboxExperienceTest::test_platform_demo_links_teacher_work_to_students` |
| Persona switch same classroom | `LandingPreviewDemo::switchablePersonas` + toolbar switch |
| Owner subscription untouched | `LandingPreviewSandboxExperienceTest::test_entitlement_preview_does_not_mutate_owner_subscription` |

### Tests run

```bash
php artisan test tests/Feature/LandingPreviewSandboxExperienceTest.php tests/Feature/LandingPreviewSandboxTest.php tests/Feature/LandingPreviewDemoTest.php
node --test tests/js/landing-preview-demo.test.mjs
```

### Limitations

- Bulk CSV import and institution checkout remain outside the sandbox story (marked simulated/partial in capabilities JSON).
- Catalogue restore re-runs demo seeders only; production rows are never deleted.
- Mr. Mutqin voice and full analytics marked partial until feature flags/config allow.

## Group I — Motion design overhaul (26 Nov 2026)

Phases 25–33 (preview environment only). Public `/` and dashboards unchanged. No new animation npm dependencies.

### Implemented

| Area | Files |
|------|--------|
| Motion tokens + utilities | `resources/js/styles/preview-motion.css` |
| Shared observer / page enter / hero staging | `resources/js/composables/usePreviewMotion.js` |
| Hero platform switcher | `components/preview/PreviewHeroShowcase.vue` |
| Connected workflow demo | `components/preview/PreviewWorkflowDemo.vue` |
| Preview home wiring | `Homepage.vue` — staged hero, showcase, workflow section |
| Audience, pricing, demo, resources | `PreviewAudiencePage.vue`, `PricingPage.vue`, `PreviewDemoPage.vue`, `PreviewResourcesPage.vue` |
| Copy | `en.json` — `homepage.preview.heroShowcase.*`, `homepage.preview.workflow.*` |
| Tests | `landing-preview-motion.test.mjs`, extended `landing-preview-homepage.test.mjs` |

### Motion system

- Duration tokens: 100–760 ms band (press, hover, tab, product, reveal, hero).
- Easing: shared `--motion-ease-out` / `--motion-ease-enter` (CSS only; no GSAP/Motion).
- Scroll reveals: `bindRevealObserver` (IntersectionObserver, stagger, reduced-motion instant reveal).
- Preview-only suppression of infinite hero glow / float loops.
- `prefers-reduced-motion`: disables transitions, workflow autoplay, and shot crossfades.

### Performance and accessibility

| Check | Result |
|-------|--------|
| Transform/opacity-first transitions | Yes — reveals, tabs, shots |
| No extra animation libraries | Confirmed — `package.json` unchanged |
| Keyboard workflow controls | Step buttons + tablist arrows on hero showcase |
| Workflow autoplay pauses off-screen | IntersectionObserver in workflow component |
| Public homepage animation path | Unchanged when `landingPreview` is false |

### Measurements

- Lighthouse / LCP not re-run in this session (no local preview server in CI). Prior Group G/H static gates unchanged.
- Bundle impact: two small Vue SFCs + one CSS module; no new webpack entries beyond existing preview mounts.

### Visual QA

- Authentic PNGs only (`/preview/assets/*` + existing landing JPG for student practice and personal hero).
- No synthetic dashboards or fabricated assessment UI.

### Remaining limitations

- Phase 29 automated Playwright marketing videos not wired on `/preview` (tutorial carousel unchanged).
- Full 60 FPS device sweep and Lighthouse 90+ not committed in this pass; optional `landing-preview-responsive-audit.cjs` still applies.
- Workflow / hero copy English-only until locale sync (`audit:i18n`).

### Tests run

```bash
node --test tests/js/landing-preview-motion.test.mjs \
  tests/js/landing-preview-homepage.test.mjs \
  tests/js/landing-preview-audience.test.mjs \
  tests/js/landing-preview-responsive.test.mjs \
  tests/js/landing-preview-pricing.test.mjs \
  tests/js/landing-preview-demo.test.mjs
```

### Group H re-check after Group I

| Item | Result |
|------|--------|
| Public `/` and `/pricing` | Still separate routes and bundles; preview-only classes on `landingPreview` |
| `/preview` gate and `noindex` | Unchanged |
| No auto-deploy | Unchanged |
| Product-owner homepage approval | Still **pending** |

## Group J5 — Sandbox conversion & final QA (26 Nov 2026)

### Audit (Groups J1–J4)

| Area | Finding |
|------|---------|
| Conversion | Generic register CTA only; no post-tour messaging |
| Exit | Single POST to demo hub; no landing / plans path |
| Tours | `complete` fired only on connected flow |
| QA | PHPUnit covered session security; no conversion/exit regression suite |
| Public sandbox | `MUTQIN_PREVIEW_SANDBOX_PUBLIC` still **false** |

### Implemented

| Area | Files |
|------|--------|
| Conversion sheet | `PreviewSandboxConversionSheet.vue` — after tour `Done`, optional plan compare |
| Exit menu | `PreviewSandboxExitMenu.vue` + toolbar trigger (`<dialog>`) |
| Toolbar | Role-specific Get started label; exit dialog; link prefetch; `useSandboxMediaPause` |
| API | `LandingPreviewDemoController::exit` — `destination=hub\|landing\|pricing` |
| Banner config | `conversionExperience`, `pricingUrl`, `demoHubUrl`, `registerUrl` |
| Tours | `complete: true` on teacher/student/parent/personal final steps |
| Copy | `en.json` — `previewDemo.conversion.*`, `previewDemo.exit.*` |
| Playwright | `scripts/preview-sandbox/qa-smoke.mjs` — `npm run preview-sandbox:qa` (env-gated) |
| Docs | `prompts/GROUP_J5.md` |

### Conversion UX

- Persistent **Get started** in toolbar; label follows experience (teacher / student / parent / personal).
- Non-blocking conversion region after guided tour completion (session-dismiss per walkthrough id).
- Copy states Premium is add-on tooling on the same account; classroom teacher/student/parent access described as free.

### Sandbox exit

| Action | Behaviour |
|--------|-----------|
| Continue exploring | Closes dialog |
| Return to demo hub | Navigates to `/preview/demo` (owner still in preview allowlist) |
| View plans | Link to `/preview/pricing` |
| Start registration | Link to `/register` (no live checkout in sandbox) |
| Return to landing | Exit POST → `/preview` |
| End demo + hub | Exit POST → `/preview/demo` (default) |

### Security & billing (unchanged)

- Live Stripe checkout remains blocked during sandbox (`LandingPreviewSandboxTest`).
- Owner subscription columns untouched by entitlement overlay (`LandingPreviewSandboxExperienceTest`).
- No automatic deploy; public `/` unchanged.

### Automated QA

```bash
php artisan test \
  tests/Feature/LandingPreviewSandboxTest.php \
  tests/Feature/LandingPreviewSandboxExperienceTest.php \
  tests/Feature/LandingPreviewSandboxConversionTest.php \
  tests/Feature/LandingPreviewDemoTest.php \
  tests/Feature/LandingPreviewAccessTest.php

node --test \
  tests/js/landing-preview-sandbox-conversion.test.mjs \
  tests/js/landing-preview-sandbox-walkthrough.test.mjs \
  tests/js/landing-preview-demo.test.mjs

# Optional (running app + MUTQIN_PREVIEW_EMAIL/PASSWORD):
npm run preview-sandbox:qa
```

Recording commands (J4, unchanged): `npm run preview-sandbox:record` / `preview-sandbox:rehearse`.

### Performance

- `prefetch` for register + preview pricing from toolbar mount.
- Pause `video`/`audio` when tab hidden during sandbox.
- Role switch still full POST navigation (shared classroom state); no unsafe client-only impersonation.

### Limitations

- Full cross-role Playwright classroom loop not in CI (smoke only).
- Lighthouse / 60 FPS device sweep not re-run; use `landing-preview-responsive-audit.cjs` when server available.
- Locale sync for conversion copy pending `audit:i18n`.

### Group H re-check after Group J5

| Item | Result |
|------|--------|
| Public `/` and `/pricing` | Unchanged; conversion links target preview routes only |
| `/preview` gate and `noindex` | Unchanged |
| `MUTQIN_PREVIEW_SANDBOX_PUBLIC` | **false** |
| Live billing in sandbox | Still blocked |
| No auto-deploy | Unchanged |
| Product-owner homepage approval | Still **pending** |

## Stripe plan navigation correction — 2026-12-09

### Implemented

- The Free pricing card no longer submits a Premium checkout key. Free is an entitlement state, not a Stripe product.
- Paid subscribers choosing the Free card now go to Stripe billing management for cancellation rather than a fake “Downgrade” checkout.
- Free is rejected by the checkout endpoint; a focused feature test confirms no Stripe request or entitlement change occurs.
- Premium Plus trial eligibility is limited to guests and Free accounts, so current Premium/Premium Plus subscribers do not see a trial offer.
- Added CTA coverage for Free → paid, Premium → Premium Plus, Premium Plus → Premium, and Premium Plus → Free navigation.

### Verification

- `node --test tests/js/subscription-cta.test.mjs` — passed.
- `php artisan test --filter='BillingCheckoutTest|BillingLifecyclePhase4Test'` — 30 passed, 121 assertions; all Stripe calls used HTTP fakes.
- `npm run build` — passed; the pricing bundle compiled and the theme CSS gate passed. Generated dashboard CSS was restored after the build.
- Browser-driven rendered-page QA remains unavailable in this environment: PHP's local server cannot bind a loopback port (`Operation not permitted`).

### Scope note

- No live customer subscription or Stripe account was modified. Paid plan changes continue through the existing Stripe subscription update/schedule service and are covered with Stripe-mocked lifecycle tests.

## Progress Insights layout polish — 2026-12-09

### Implemented

- Premium users no longer see the duplicate empty Basic practice chart beside the Advanced analytics charts.
- Insights now uses one full-width chart column, removing the narrow nested layout that caused chart legends and labels to collide.
- Advanced chart cards have more room for axes and legends; the grid remains responsive, and insufficient-data messaging stays in place for Basic users.

### Verification

- `npm run build` — passed; production bundles compiled and the theme CSS gate passed.
- `git diff --check` — passed. Generated CSS artifacts from the build were restored.
- Rendered browser QA was not available because the local PHP server cannot bind loopback ports in this environment.

## Recite Check Results modal plan-aware polish — 2026-12-09

### Implemented

- The active result modal now reads the server entitlement snapshot and shows each plan with its actual daily allowance (including “Unlimited checks” for Premium Plus). Weak-ayah word guidance is available only when the entitlement grants advanced analytics; Premium Plus uses its existing full-access entitlement.
- Free users keep the core assessment summary and see a compact Premium explanation when the assessment contains words to revisit. Paid users see the full word-highlighted ayah review and reference audio.
- Removed the redundant, sometimes empty “Main focus” panel; the assessment summary and weak-ayah section now carry the recommendation once.
- Tightened the modal to a 49rem desktop maximum, one scrollable content area, a compact footer, and a 16px inset on small screens. Added a low-contrast plan prompt with dark-mode styling.
- Updated modal assertions to cover entitlement-gated content and the revised hierarchy.

### Verification

- Focused result/modal tests — 4 passed.
- `npm run build` — passed; production bundles compiled and the theme CSS gate passed. Generated dashboard CSS was restored after the build.
- `git diff --check` — passed.
- Actual browser rendering remains unverified: the local PHP server cannot bind loopback ports in this environment, so I could not open the modal in a browser for a fresh screenshot.

## Private beta teacher onboarding and authentication — 2026-12-10

### Implemented

- Added a beta-only, two-screen setup at `/teacher/onboarding`: a welcome with the registered name and optional teaching setting, followed by optional student creation/import. Both “Skip for now” and “Go to dashboard” finish setup without student data.
- Reused `users.teacher_onboarding`, the personal classroom provisioner, validated name-entry/import services, CSV template, import review dialog, and shared toast host. No dependency or database migration was added.
- Persisted the current step, completion, per-section dismissals, and student-submission receipts under the existing account record. Row locks serialize updates and classroom provisioning. Completed legacy beta accounts remain completed.
- Added independent, anchored guidance for Dashboard, Students, Assignments, Learning plans, Attendance, student Progress, and Messages. Dismissal and acknowledgement save to the account. Profile and teacher account settings can restart guidance without reopening setup.
- Restored invitation-only registration: an active invitation is required; revoked, suspended, and expired invitations are rejected. Teacher role assignment and teacher-only platform restrictions remain enforced.
- Moved beta access middleware into the web/API route stacks so sessions authenticate before access checks. Previously the global middleware rejected authenticated browser API calls with 401 responses before Sanctum could load their session.
- Fresh XSRF cookies now take precedence over stale page meta tokens, including retry requests. Teacher session expiry leaves the page stable with an explicit sign-in action instead of automatically cycling through `/login` and `/teacher`.
- Fixed Profile redirecting beta teachers to the blocked learner dashboard, and removed a duplicate `localeError` declaration that prevented the Profile script from running. Profile preference requests also use the current XSRF cookie.
- Removed invalid IPv6 literal sources from the browser CSP (same-origin IPv6 remains covered by `self`). Fixed mobile filter-label overflow and narrow empty-state actions; beta workspace decorative motion is disabled.

### Verification

- **102 backend tests passed, 1,745 assertions**: `BetaTeacherOnboardingTest`, `TeacherBetaAccessTest`, `TeacherOnboardingTest`, `ContentSecurityPolicyTest`, `GoogleAuthControllerTest`, and `AuthPageRenderTest`.
- **3 behavioral authentication tests passed**: cookie versus meta-token precedence, bounded CSRF retries, and stable teacher session expiry. Existing CSRF, network fallback, and teacher onboarding JS checks also passed (7 tests).
- `npm run build` passed, including import validation and the theme CSS gate.
- Playwright exercised actual registration, step persistence/reload, skip, student creation with double submission, CSV template download/import, every guidance section, Profile restart, platform denial, stale page tokens, and simulated session expiry. All three viewports passed in light and dark modes without horizontal overflow, unexpected 401s, or uncaught JavaScript errors.
- Automated registration-to-dashboard timings: **390px: 2.379s; 768px: 2.442s; 1440px: 5.663s including sample student creation and CSV import**. These are automated local timings, not a human usability study or production latency measurement.
- Assignment creation was also exercised through the real task dialog with a sample student; it saved successfully and displayed the shared success toast.
- Browser harness: `tests/js/beta-teacher-onboarding-browser.cjs`. It requires an isolated beta database with active invitation-only rows for `qa.mobile@school.test`, `qa.tablet@school.test`, and `qa.desktop@school.test`; run with `MUTQIN_BETA_QA_BASE` pointing at that local instance. No production accounts were changed.

### Existing controls and baseline failures

- CSV imports still respect the existing administrator-controlled `real_student_imports` setting. When disabled, the import workflow explains that restriction; the template, sample name creation, and skip path remain available. Import success was tested with the setting enabled.
- Wider regression runs found six failures also reproduced against an isolated checkout of the unchanged HEAD: two voice-message audio responses, the learner-circle route, the default beta AI allowance expectation, the obsolete five-person group-cap expectation, and a removed public Profile subscription-link expectation. These are outside the onboarding/authentication changes. The relevant authentication/onboarding suite passes.
- Changes are implemented and built locally; no deployment was performed.

## Teacher authentication and loading stability — 2026-12-11

- Background overview polls no longer supersede an unfinished initial request or overlap an active refresh. An initial failure remains on its explicit retry state rather than restarting through background polling.
- Kept teacher navigation and the page header mounted while overview data loads; only the overview content shows placeholders.
- Added a 10-second timeout to both CSRF-cookie refresh clients so authentication recovery cannot wait indefinitely outside the normal API timeout.
- Verification: 49 focused backend tests (1,075 assertions), seven JavaScript checks, production build, and theme CSS gate passed.
- Real-browser QA used the isolated SQLite database: login, authenticated API calls with no Referer, a delayed overview plus repeated visibility events (one request), desktop/mobile plan toolbar, and a simulated expired session held stable past the polling interval all passed without uncaught JavaScript errors.
- The supplied screenshot's “Details” control is absent from the current plan-toolbar source and rebuilt browser output. No deployment was performed.

### Live deployment diagnosis — 2026-12-11

- The affected URL is confirmed as `https://beta.mutqin.ai/api/teacher/overview?days=30`.
- Read-only requests to the live login document returned build `7a431fe99ad6`, referencing app bundle hash `8f48b9f5c70a93220e0faf35669d1053`. HTML was marked no-store and Cloudflare reported BYPASS.
- The referenced live app bundle still contains the unconditional 401 redirect to `/login`, lacks `mutqin:teacher-session-expired`, and makes CSRF refresh requests without a timeout. The tested local bundle contains the stable session handler. Therefore the live site is not serving the current fixes.
- An anonymous API request with same-origin Origin/Referer/Sec-Fetch-Site headers returned an empty-message 401 without Laravel session cookies. This is consistent with beta authorization running globally before session middleware; it does not establish the state of the user's private session. The local fix moves that middleware into the authenticated route stacks.
- Required release: publish the tested PHP and frontend source together, build assets in the beta Laravel Cloud environment, refresh its deployment caches, and verify with a real teacher login. Publishing/deploying has not been authorized or performed.


## Private beta authentication, rendering and error handling completion — 2026-12-12

### Root causes and changes

- Preserved and verified the pending invitation/onboarding changes. The principal 401 cause was beta authorization running globally before the web/Sanctum session middleware. `bootstrap/app.php` now checks beta access inside the session-aware route stacks, after authentication. Registration remains invitation-only and teacher-only; no guard, CSRF check, or platform restriction was bypassed.
- Tightened `EnsureFirstPartySpaRequestsAreStateful`: a browser's `same-origin` fetch metadata can authenticate a request without Referer, but an untrusted sibling subdomain or a cookie alone cannot enable the stateful API stack. Configured Sanctum frontends retain their existing behavior.
- `useTeacherDashboard.js` now shares all concurrent overview loads, uses the navigation cache on return/back/forward, stops startup work after expiry, and cannot accept a late successful response after another request expires the session. Removed the additional eager recent-student request. `learning.js` coalesces concurrent identical roster/group/assignment/attendance/plan reads without caching settled responses and rejects further teacher requests once the session expires.
- The workspace shell remains mounted during navigation and initial data fetching. Removed the view-key remount. Student, assignment, attendance, and plan refreshes retain loaded content; empty successful rosters also benefit from the navigation cache. Failed refreshes preserve data and surface feedback rather than silently clearing it.
- Added `TeacherSignInState.vue` for dashboard/onboarding expiry, hiding private content and offering an explicit sign-in action without redirect loops. A 403 remains a permission failure. Added `TeacherFeedback.vue`, reusing the dismissible toast host for recoverable errors and compact inline retry controls for failed data loads. Teacher forms retain validation; restrictions remain visible as neutral inline copy. Removed duplicate success/error banners and routed technical API messages through `scripts/teacher/errors.js`. Existing HTTP/developer error tracking remains enabled. Teacher offline feedback uses the same neutral toast host; its live region is no longer hidden from assistive technology.
- `teacher-dashboard.scss` keeps phone/tablet plan search, dropdowns and status tabs reachable and aligned. Desktop retains the compact aligned toolbar. Branding and theme tokens are unchanged; the obsolete Details control is absent.
- Extended `VerifyTeacherBetaDeployCommand` and `docs/TEACHER_BETA_DEPLOYMENT.md` to check effective shared session storage, cookie domain/path/security, HTTPS, and web/Sanctum guard alignment.

### Verification

- **113 backend tests passed, 1,782 assertions**: invitation access, beta onboarding, legacy onboarding, deployment configuration, CSP, Google authentication, authentication pages, role authorization and student import coverage. The PDF/role sweep required `php -d memory_limit=512M vendor/bin/phpunit`; the initial 128 MB run exhausted memory in dompdf. After PHP formatting, the affected access/config suite passed again: **24 tests, 145 assertions**.
- **14 focused JavaScript tests passed** for CSRF precedence/retry bounds, request coalescing, expiry blocking, 401/403 distinctions, late responses, and safe validation/error messages. **11 existing feedback/network checks passed**. The wider 37-file teacher/network/toast sweep had 34 passing files after running the browser-dependent playback-footer test with browser access. Two failures (`teacher-progressive-hiding-entry`, `teacher-wording-match-score`) and the `teacher-message-recovery` timeout were independently reproduced in a read-only export of unchanged HEAD; they are pre-existing, not new passing claims.
- Production build, import checks, theme CSS gate, focused Pint checks and `git diff --check` passed. The existing developer watcher was left running; the final production build completed after source edits.
- `tests/js/beta-teacher-onboarding-browser.cjs` passed actual invitation → registration → onboarding → dashboard at **390 / 768 / 1440 px**, in light/dark mode: reload persistence, optional student creation (including double submission), CSV template/download/import, assignment creation, every guidance section, profile guidance restart, and student/parent platform denial. The isolated QA database was rebuilt before the successful run to remove a duplicate CSV student left by an earlier run.
- `tests/js/teacher-beta-stability-browser.cjs` passed actual existing-teacher login, no-Referer cookie authentication, an intentionally missing-CSRF request rejected with 419, delayed overview plus repeated clicks/visibility events producing exactly **one** request, persistent sidebar during section/history navigation, visible content during a simulated 503, sanitized neutral feedback, 403 without logout, and server-side session invalidation followed by exactly one 401 and a clean sign-in state. It then verified guest direct URLs return to login. Final plan controls were checked for alignment and viewport containment at all three widths in both themes, with no page overflow or uncaught Vue/browser errors.
- Browser tests used **APP_ENV=local**, **SESSION_DRIVER=database**, mail=array, synchronous jobs and an isolated `/tmp` SQLite database. CSRF was active; production accounts and data were untouched. Browser scripts require a local beta instance and fresh invitations for `qa.mobile@school.test`, `qa.tablet@school.test`, and `qa.desktop@school.test`; run onboarding first, then stability. Screenshots: `/tmp/mutqin-beta-onboarding-shots/` and `/tmp/mutqin-beta-plans-{390,768,1440}-{light,dark}.png`.

### Remaining release blocker

The public beta was still serving build `7a431fe99ad6` with app hash `8f48b9f5c70a93220e0faf35669d1053` during the read-only deployment inspection, and that bundle lacked the teacher-expiry handler. No deployment was performed. Private Laravel Cloud settings and its live session store cannot be verified through the available connections. Deploy the PHP and rebuilt assets together, keep APP_KEY/session storage stable, refresh cached configuration, run `php artisan mutqin:verify-teacher-beta-deploy` in the beta runtime, and repeat the real-teacher smoke checks there. A passing local run does not establish that the live environment has been corrected.

### Follow-up: release investigation — 2026-12-12

- Confirmed the fixes are committed in `70a0413d0ebef483d8db44abf01323ab201b9f9d` and present on GitHub `main`. The public login response still references the old bundle hash above. This confirms stale live assets; the exact deployed PHP commit is not exposed (`mutqin-release` is only `v208`).
- Inspected GitHub Actions run `48922995783`: Composer installation fails because the workflow selects PHP 8.2 while locked `spatie/laravel-backup`, `spatie/db-dumper`, and `maennchen/zipstream-php` require PHP 8.3. Updated the workflow to PHP 8.3 and Node from `.nvmrc` (22), including GD and the missing Composer setup needed by the JS suite's PHP probe. Updated the Cloud runtime guidance in `.env.example` and `TEACHER_BETA_DEPLOYMENT.md`.
- Workflow YAML validation, Composer install dry run/platform checks, 14 focused JS tests and 24 backend tests (145 assertions) pass. GitHub also reports existing JS assertion and bundle-budget failures; the runtime changes do not claim to resolve those or make the full CI suite green.
- No GitHub deployment records or repository webhooks are exposed. This does not rule out a Cloud GitHub App integration. The repository workflow only tests; it does not deploy. No connected Cloud tool/session was found, and plugin discovery did not return a Laravel Cloud integration. The beta Cloud environment's latest commit, deployment status and build/deploy log have been requested to establish the remaining cause. No live deployment or private Cloud configuration change was performed.

## Teacher beta onboarding experience — 2026-12-12

- Rebuilt the existing two-step beta setup with a responsive welcome, account name, optional teaching-setting choices, visible progress, and clearer student creation/import/skip paths. Retained the existing invitation, session, classroom and import services; no database migration or dependency was added.
- Added an interactive, keyboard-accessible Assign → Review → Guide preview with clearly labelled illustrative data. The introduction explains teacher assessment, AI wording suggestions, missing recordings, learning plans and report approval.
- Added a dashboard getting-started checklist linking to Students, Assignments and Plans, plus the existing feedback dialog. Teachers explicitly mark steps as explored. Progress, hide/show state and guidance restart are saved per account; restarting guidance preserves explored steps.
- Student setup now restores the actual authorised-roster state on reload, only reports import success when rows were imported, and prevents leaving an open name-entry form accidentally. Focus returns to the appropriate control after form cancellation, student creation and checklist hide/show.
- Added complete English, French and Spanish onboarding copy (96 matching keys). Styling uses existing theme tokens, with desktop/tablet columns and a single-column phone layout.

### Verification

- Eight focused onboarding behavior tests passed (126 assertions), including account isolation, invalid checklist actions, idempotency, save/resume, student creation, CSV imports and roster restoration.
- The broader onboarding/access run has three existing failures: invitation-only registration, suspended/expired invitation registration, and revoked-user login redirect. All three were independently reproduced in an isolated export of unchanged HEAD (28 tests, 224 assertions). These changes do not claim to resolve those failures.
- Production build, theme CSS gate, JavaScript import check, focused Pint check, locale-key parity and `git diff --check` passed.
- Actual browser registration → setup → dashboard passed at 390, 768 and 1440 px, including keyboard preview navigation, selected teaching environment, reloads, double-submission protection, CSV download/import, assignment creation, per-section guidance, checklist persistence/hide/show/navigation, guidance restart and session expiry. No horizontal overflow or unexpected browser errors were observed.
- Additional local browser checks passed for checklist failed-save rollback and retry, sanitised error text, opening the feedback dialog, and keyboard focus restoration. Screenshots in English/French/Spanish were checked in both themes after theme transitions settled; account language was changed through the real preferences endpoint.
- QA used an isolated `/tmp/mutqin-onboarding-design.sqlite` database, `APP_ENV=local`, database sessions, active CSRF, array mail and synchronous jobs. No production data was changed. Preview screenshots: `/tmp/mutqin-onboarding-{en,fr,es}-{390,768,1440}-{light,dark}.png`; checklist: `/tmp/mutqin-onboarding-checklist.png`.
- Implemented and built locally. No deployment was performed.

## Teacher beta onboarding polish — 2026-12-12

- Fixed the mirrored Arabic greeting at its source: Vue's scoped-CSS compilation of a misplaced `:global([dir=rtl])` selector had applied `scaleX(-1)` to every RTL element. Mirroring now targets navigation icons only; the Arabic text and font remain correct.
- Replaced the large three-card dashboard checklist with a compact next-step row. “View steps” expands three directly navigable rows with completion checkboxes. Account-scoped progress and hide/show persistence remain intact, with focus restoration and failed-save rollback.
- Guidance now has a subtle backdrop, an opaque themed surface, clear titles and dismissal controls, and a persistent help button. Keyboard focus stays inside the panel; Escape/outside-click immediately dismiss it even when saving fails. Scroll locks are released on dismissal and navigation. Guidance stays above transient success notifications.
- Phones use a viewport-constrained bottom sheet and 44px controls. The checklist wraps its action on narrow screens. Both components use existing light/dark theme tokens and respect reduced-motion preferences. Added matching English, French and Spanish copy.
- Added a compiled scoped-CSS regression check for RTL mirroring and browser coverage for compact checklist behavior, focus, dismissal and viewport containment. Existing end-to-end coverage continues to exercise registration, import, assignments, navigation and persisted progress against the isolated local QA database.
- Verification passed: production build and theme CSS gate; JavaScript import check; compiled RTL regression; 107-key English/French/Spanish parity; full registration-to-dashboard browser flow at 390/768/1440px; and focused layout/keyboard/failure checks at 320/390/768/1440px in both themes. The compact checklist measured 119px on desktop/tablet and 155px on phones. Browser checks confirmed the Arabic greeting is RTL without mirroring, opaque panels stay within the viewport, notifications do not cover guidance, Tab wraps, Escape restores focus, dismissal survives reload, and a simulated 503 releases the overlay and scroll lock. No unexpected browser errors or horizontal overflow were observed.
- No deployment was performed.
