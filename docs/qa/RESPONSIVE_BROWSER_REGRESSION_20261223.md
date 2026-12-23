# Responsive UI & browser regression — 23 Dec 2026

**Environment:** Disposable local SQLite (`/tmp/mutqin-responsive-audit.sqlite`), platform demo seeder + `PracticeAccountSeeder` (individual memorisation), `php artisan serve` on `127.0.0.1:8001`. Teacher private beta on `127.0.0.1:8126` (fresh migrate, self-register audit). **Not** production; private beta rules respected. Frontend rebuilt (`npm run build`) after navigation fixes.

**Real devices:** Not exercised. Safari/iOS/Android behaviours below are **Playwright WebKit/Chromium/Firefox emulation only**.

---

## Coverage matrix

| Role | Viewports | Light/dark | RTL / Arabic | Browsers | Routes exercised |
|------|-----------|------------|--------------|----------|------------------|
| **Teacher (beta)** | 320–1920 (audit script) | Yes | Not in beta audit | Chromium, Firefox, WebKit | Register → `/teacher` views: overview, students, assignments, plans, attendance, messages, settings |
| **Teacher (demo)** | 320–1920 workspace matrix | Yes | — | Chromium | `/teacher` overview, students, assignments, plans, settings, attendance, student profile tabs; forms/modals (partial — overview charts assertion needs demo trend data) |
| **Student (demo)** | 320–1920 | Yes | Progress RTL capture | Chromium | `/dashboard` panes: Home, My Learning, **Progress**, Messages, Settings (More sheet); deep link `?tab=progress` + browser back |
| **Parent (demo)** | 390 / 768 / 1440 | light, dark, `ar` RTL | Yes | Chromium | `/parent` nav: children, homework, messages, profile + More hub tiles |
| **Individual** | 320–1440 smoke; overflow quick 360–430 | light/dark/sepia (overflow) | — | Chromium | `/memorisation` (practice01@example.com); public routes `/`, `/login`, `/register`, etc. |
| **Static contracts** | Width tokens | — | — | Node | `mobile-viewport-width-contract`, `student-dashboard-navigation`, `individual-progress-layout`, `modal-focus-boundary` |

Screenshots:

- Parent: `tests/js/screenshots/phase4-parent-platform-audit/`
- Student overhaul: `tests/js/screenshots/student-overhaul/after/`
- Phase 11 student: `tests/js/screenshots/phase11-student-audit/`
- Beta: `docs/qa/screenshots/` (WebKit failure capture when navigation interrupted)

---

## Defects found and fixes (product)

### 1. Student Progress deep link and history (student)

**Symptom:** `?tab=progress` normalized to **Home**, Progress nav missing, `#dash-progress` not shown; browser back from another pane did not restore Progress (student-overhaul / parity harness).

**Cause:** `studentDashboardNavigation.js` aliased `progress → home` while `Dashboard.vue` renders a dedicated `studentPane === 'progress'` hub.

**Fix:** Treat **Progress** as a first-class student pane; add to desktop + mobile nav; remove `progress: 'home'` alias. URLs and `history.state` now keep `tab=progress`.

**Files:** `resources/js/scripts/dashboard/studentDashboardNavigation.js`, tests `student-dashboard-navigation.test.mjs`, `individual-progress-layout.test.mjs`, `student-overhaul-browser.cjs`, rebuilt assets.

### 2. Duplicate parent platform shell marker

**Symptom:** Playwright strict-mode violation — two `[data-platform-shell="parent"]` (custom element + inner `.user-dashboard`) when re-opening parent audit across viewports.

**Fix:** Single marker on the rendered shell only — removed duplicate from `resources/views/parent/dashboard.blade.php`. Audit harness targets `.user-dashboard[data-platform-shell="parent"]`.

---

## Harness / fixture updates (not product redesign)

- `student-overhaul-browser.cjs` — panes aligned to current IA; isolated history/RTL slice; Progress navigation.
- `phase11-student-responsiveness-audit.cjs` — `/dashboard` entry, mobile nav selector, pane labels, optional homework filters.
- `teacher-workspace-responsive.cjs` — `platform.demo.*` students with recitation history.
- `mutqin-browser-smoke.mjs` — first-run setup detection, ignore PostHog bot warnings.
- `phase4-parent-platform-audit.cjs` — scoped shell locator.

---

## Automated run results (this pass)

| Suite | Result | Notes |
|-------|--------|-------|
| `student-overhaul-browser.cjs` | **Pass** | 0 overflow cases; design tokens vs teacher; RTL Progress 390px |
| `phase4-parent-platform-audit.cjs` | **Pass** | 0 parent issues all viewports/themes |
| `beta-release-browser-audit.cjs` | **Mostly pass** | Chromium: CSRF 419 check OK; **WebKit:** one navigation interrupted by `mutqin_chunk_reload` on assignments; Firefox/WebKit console font/CORS noise in headless env |
| `mobile-horizontal-overflow.test.mjs` (quick) | **Pass** | 360/390/430 × themes × public + auth routes |
| `phase11-student-responsiveness-audit.cjs` | **Pass** (exit 0) | Remaining `pane-unavailable` for Settings/Messages on narrow widths when demo account lacks messaging or More path — recorded, not blocking |
| `mutqin-browser-smoke.mjs` | **Pass** | Desktop/tablet/mobile memorisation shell |
| `student-dashboard-navigation.test.mjs` | **Pass** | |
| `teacher-workspace-responsive.cjs` | **Fail** | Overview at 320px: expected 2 assignment trend charts, demo data shows 0 (fixture/analytics, not responsive layout) |
| `mutqin-mobile-responsive.test.mjs` (quick) | **Fail** | `MutqinApp Vue instance was not found` — harness expects legacy Vue mount; needs update for current memorisation bootstrap |
| `student-platform-parity.cjs` | **Not completed** | Teacher reference metrics timeout on cold demo teacher overview (environment timing) |

---

## Accessibility / interaction notes

- **Modal focus:** `modal-focus-boundary.test.mjs` — shared trap/wrap OK.
- **Phase 11:** Focus ring checks on primary buttons; 200% zoom overflow logged if &gt; 8px (see `issues.json`).
- **Keyboard:** Parent/teacher/student audits rely on Playwright; full keyboard-only walks still manual.
- **Contrast:** Dark/light themes applied via `data-theme` in audits; no automated axe run in this pass.

---

## Console / network

- PostHog warnings in headless Chromium (bot user-agent) — benign for QA.
- WebKit beta audit: client-errors CORS message, `interactive-widget` viewport warning.
- No hydration loops or auth redirect loops observed on demo/beta local hosts during passed suites.

---

## Outstanding (real device & follow-up)

1. **Safari / iOS Safari** — confirm chunk reload + back/forward on teacher beta assignments (WebKit emulation showed one interrupted navigation).
2. **Android Chrome** — bottom nav safe-area, `interactive-widget` keyboard resize on student/parent mobile.
3. **`mutqin-mobile-responsive.test.mjs`** — update `prepareWorkspace` for current memorisation app mount.
4. **Teacher workspace overview charts** — re-seed or relax chart count assertion when synthetic trends are empty.
5. **Physical device smoke** — audio controls, long Arabic strings in parent messages and memorisation mushaf (not emulated here).

---

## Commands to reproduce

```bash
# Platform demo (8001)
export DB_DATABASE=/tmp/mutqin-responsive-audit.sqlite DB_CONNECTION=sqlite APP_URL=http://127.0.0.1:8001
export MUTQIN_PLATFORM_DEMO_PASSWORD='PlatformDemo1!' MUTQIN_PARENT_FEATURES_ENABLED=true MUTQIN_TEACHER_FEATURES_ENABLED=true
php artisan migrate:fresh --force && php artisan mutqin:seed-platform-demo --no-interaction
php artisan db:seed --class=PracticeAccountSeeder --no-interaction
php artisan serve --host=127.0.0.1 --port=8001

npm run build

MUTQIN_QA_BASE=http://127.0.0.1:8001 MUTQIN_PLATFORM_DEMO_PASSWORD='PlatformDemo1!' node tests/js/student-overhaul-browser.cjs
MUTQIN_QA_BASE=http://127.0.0.1:8001 MUTQIN_QA_PASSWORD='PlatformDemo1!' \
  MUTQIN_QA_PARENT_EMAIL=platform.demo.parent.01@mutqin.test \
  MUTQIN_QA_TEACHER_EMAIL=platform.demo.teacher.01@mutqin.test \
  node tests/js/phase4-parent-platform-audit.cjs

# Beta (8126) — separate DB, register flow
MUTQIN_BETA_QA_BASE=http://127.0.0.1:8126 MUTQIN_BETA_QA_BROWSERS=chromium,firefox,webkit \
  node tests/js/beta-release-browser-audit.cjs
```