# Mutqin 2.0 — Teacher platform QA report

**Audit date:** 2026-12-21 (UTC)  
**Repo commit (local):** `e73ad20a4f3e95807546481891b42f3ad38c30d9` on `main` (uncommitted CSS/build artifacts in working tree)  
**Runtime:** PHP 8.3.24, Node v24.23.0, PHPUnit 11.5.55  
**Rules:** `AGENTS.md` not present; used `docs/00-shared-rules.md` and existing QA docs under `docs/qa/`.  
**Related:** [BETA_READINESS.md](./BETA_READINESS.md), [TEST_RESULTS.md](./TEST_RESULTS.md), [phase-7-teacher-value-e2e-qa.md](../phase-7-teacher-value-e2e-qa.md)

## Release recommendation

| Environment | Decision | Rationale |
|-------------|----------|-----------|
| **localhost** (isolated SQLite, beta flags) | **GO** for teacher critical path | 187-test PHP slice green; Chromium beta browser audit 0 defects; 52/53 teacher/homework JS files green. |
| **beta.mutqin.ai** | **INSUFFICIENT EVIDENCE** | Guest smoke passes; no authorised QA teacher credentials in this pass — authenticated journeys not re-verified on live beta. |
| **mutqin.ai (production)** | **N/A (by design)** + **INSUFFICIENT EVIDENCE** for teacher | `MUTQIN_TEACHER_FEATURES_ENABLED` / teacher beta off on production per [TEACHER_BETA_DEPLOYMENT.md](../TEACHER_BETA_DEPLOYMENT.md); `/teacher` returns **404** (expected). Marketing/auth smoke only. |

**Overall teacher beta:** **NO-GO** for claiming full multi-environment sign-off until live beta authenticated smoke and teacher trials are run. **GO** for continued private beta on isolated/local evidence.

---

## Per-environment totals

| Environment | PASS | FAIL | BLOCKED | NOT RUN | N/A |
|-------------|------|------|---------|---------|-----|
| localhost | 38 | 3 | 1 | 4 | 6 |
| beta.mutqin.ai | 5 | 0 | 1 | 0 | 46 |
| mutqin.ai | 4 | 0 | 0 | 0 | 47 |

*Matrix rows below: checkbox ✅ only where localhost (or env column) is **PASS** with evidence from this pass.*

**Coverage gaps:** physical iOS/Android devices, live Speechmatics, Stripe billing on beta (billing disabled by config), authorised beta/production teacher accounts, 50-teacher load test, competitor benchmarks, teacher time-on-task trials.

**Deployed build (read-only):** beta guest HTML referenced `app.js?id=cbb6e40e891a4853bc85fcb270c961c0&build=4d4408569729` — not diffed to local commit in this pass.

---

## Test matrix

| ID | Area | Scenario | localhost | beta | production | Evidence | Pri |
|----|------|----------|-----------|------|------------|----------|-----|
| ENV-01 | Environment | Isolated SQLite test DB; no shared DB reset | ✅ PASS | N/A | N/A | `phpunit.xml` `DB_DATABASE=:memory:`; browser audit used `/tmp/mutqin-qa-20261221.sqlite` | — |
| ENV-02 | Environment | `npm run lint:imports` | ✅ PASS | NOT RUN | NOT RUN | `verify-js-imports: ok (663 files)` | — |
| ENV-03 | Environment | `npm run build` + theme gate | ✅ PASS | NOT RUN | NOT RUN | Mix ~1.42m, `theme-built-css-gate: ok` | — |
| ENV-04 | Environment | Beta host HTTPS, cookies, session headers | N/A | ✅ PASS | N/A | `curl -sI https://beta.mutqin.ai/login` → 200; `Secure` session cookie | — |
| ENV-05 | Environment | Production teacher route disabled | N/A | N/A | ✅ N/A | `GET /teacher` → 404; teacher beta docs: features off on mutqin.ai | — |
| ENV-06 | Environment | Health endpoints | N/A | ✅ PASS | ✅ PASS | Both return `{"status":"degraded"}` | P2 |
| AUTH-01 | Auth | Login, logout, session end, invalid creds | ✅ PASS | BLOCKED | NOT RUN | `BetaReleaseRegressionTest`, `TeacherBetaAccessTest` (PHP slice) | P0 |
| AUTH-02 | Auth | Teacher vs student role; beta student login rejected | ✅ PASS | NOT RUN | N/A | `BetaReleaseRegressionTest` beta host isolation | P0 |
| AUTH-03 | Auth | Registration / invitation / onboarding resume | ✅ PASS | NOT RUN | N/A | `TeacherOnboardingTest`, `BetaTeacherOnboardingTest` | P1 |
| AUTH-04 | Auth | Teacher A cannot access Teacher B data | ✅ PASS | NOT RUN | NOT RUN | `BetaReleaseRegressionTest`, `TeacherBetaAccessTest` | P0 |
| AUTH-05 | Auth | No learner/parent UI on beta teacher host | ✅ PASS | NOT RUN | N/A | Beta regression: `/memorisation`, `/parent` → 404/redirect | P1 |
| AUTH-06 | Auth | Live beta teacher login | NOT RUN | BLOCKED | N/A | No approved QA credentials in agent environment | P1 |
| NAV-01 | Home / nav | Overview API, guidance, KPIs | ✅ PASS | BLOCKED | N/A | `TeacherDashboardTest`, JS `teacher-overview-*` | P1 |
| NAV-02 | Home / nav | Routes/tabs dead ends | ✅ PASS | NOT RUN | N/A | Chromium audit navigated overview, students, assignments, plans, attendance, messages, settings @ 7 viewports | P2 |
| NAV-03 | Home / nav | Needs-attention counts | ✅ PASS | NOT RUN | N/A | `BetaReleaseRegressionTest` overdue revision in roster | P1 |
| STU-01 | Students | Create / edit / search / validation | ✅ PASS | BLOCKED | N/A | `TeacherStudentCreationAndProgressTest`, `TeacherOnboardingTest` | P1 |
| STU-02 | Students | CSV import valid/invalid/duplicate | ✅ PASS | NOT RUN | N/A | `StudentImportTest`; beta CSV locked until `real_student_imports` per regression test | P1 |
| STU-03 | Students | Archive / restore / ownership | ✅ PASS | NOT RUN | N/A | `TeacherDashboardTest`, regression ownership tests | P1 |
| HW-01 | Assignments | Task types Nazra/Hifz/Tajweed/Revision + recording rules | ✅ PASS | NOT RUN | N/A | `BetaReleaseRegressionTest::test_assignment_lifecycle_*` | P0 |
| HW-02 | Assignments | Lifecycle assign → submit → review → return → resubmit → complete | ✅ PASS | NOT RUN | N/A | Same + `TeacherDashboardTest` reopen/approve | P0 |
| HW-03 | Assignments | Status queues (todo, submitted, returned, overdue) | ✅ PASS | NOT RUN | N/A | `homework-review-queue.test.mjs`, `teacher-assignment-nav-count.test.mjs` | P1 |
| HW-04 | Assignments | Student cannot mark complete; teacher cannot complete without submission | ✅ PASS | NOT RUN | N/A | `BetaReleaseRegressionTest` beta 403 on student complete | P0 |
| HW-05 | Assignments | Deadline change before/after start | ✅ PASS | NOT RUN | N/A | `BetaReleaseRegressionTest` | P2 |
| FB-01 | Feedback / audio | Text/voice feedback persistence | ✅ PASS | NOT RUN | N/A | Regression lifecycle + `TeacherRecitationPlaybackTest` | P0 |
| FB-02 | Feedback / audio | Playback review order & AI vs teacher judgment | ✅ PASS | NOT RUN | N/A | `TeacherRecitationPlaybackTest`, `teacher-wording-match-score.test.mjs` | P1 |
| FB-03 | Feedback / audio | Complete & review next queue | ✅ PASS | NOT RUN | N/A | `homework-review-queue.test.mjs`, `teacher-feedback-revision.test.mjs` | P1 |
| FB-04 | Feedback / audio | Audio access scoped to authorised users | ✅ PASS | NOT RUN | N/A | `HomeworkVoiceAudioAccessTest` | P0 |
| FB-05 | Feedback / audio | Live microphone / Speechmatics | NOT RUN | NOT RUN | NOT RUN | Guards tested; no live provider in this pass | P2 |
| PRG-01 | Progress | Comparable earlier/latest attempts | ✅ PASS | NOT RUN | N/A | `TeacherDashboardTest`, `TeacherHomeworkProgressAssessmentTest` | P1 |
| PRG-02 | Progress | Class summary / support needs | ✅ PASS | NOT RUN | N/A | `TeacherHomeworkProgressAssessmentTest`, JS progress views | P2 |
| PLAN-01 | Plans / attendance | Learning plans create/edit/import sync | ✅ PASS | NOT RUN | N/A | `LearningPlansTest`, `LearningPlanImportTest` | P1 |
| PLAN-02 | Plans / attendance | Attendance bulk/set/schedule | ✅ PASS | NOT RUN | N/A | `TeacherDashboardTest` attendance APIs | P2 |
| MSG-01 | Messaging | Teacher–student / guardian threads, throttles | ✅ PASS | NOT RUN | N/A | `StudentTeacherParentIntegrationTest`, `TeacherNotificationsTest` | P1 |
| ACC-01 | Account | Institution admin scope | ✅ PASS | NOT RUN | N/A | `OrganisationInstitutionAdminTest` | P1 |
| UX-01 | UI/UX | Desktop widths 1280–1920 overflow | ✅ PASS | NOT RUN | N/A | Chromium audit viewports include 1440, 1920; 0 horizontal overflow defects | P2 |
| UX-02 | UI/UX | Mobile 320–430 + 768 | ✅ PASS | NOT RUN | N/A | Chromium audit 320–430, 768 | P2 |
| UX-03 | UI/UX | Firefox / WebKit responsive | NOT RUN | NOT RUN | NOT RUN | Playwright browsers not run this pass (Chromium only) | P2 |
| UX-04 | UI/UX | Physical iOS/Android | NOT RUN | NOT RUN | NOT RUN | Checklist §9 — emulation only | P2 |
| REL-01 | Reliability | Teacher PHP critical slice (15 files) | ✅ PASS | N/A | N/A | **187 tests, 2472 assertions** OK (~39s) | P0 |
| REL-02 | Reliability | Teacher-filtered PHPUnit (327 tests) | ❌ FAIL | N/A | N/A | 325 pass; 1 error `MrMutqinInterpretTest` missing route; 1 fail `SubscriptionFoundationTest` (billing audience) | P2 |
| REL-03 | Reliability | Teacher/homework JS unit (53 files) | ❌ FAIL | N/A | N/A | **52 pass, 1 fail:** `teacher-mobile-css-isolation.test.mjs` (`changes > 0` — no diff vs HEAD for mobile CSS) | P3 |
| REL-04 | Reliability | Full `npm run test:mutqin` | ❌ FAIL | N/A | N/A | **323/355** files pass; failures mostly learner/memorisation/i18n; 2 teacher-related: `teacher-mobile-css-isolation`, `teacher-playback-review-footer` | P2 |
| REL-05 | Reliability | Local Chromium teacher beta browser audit | ✅ PASS | N/A | N/A | `defects: 0`; registration → `/teacher`; CSRF 419 check pass | P1 |
| BETA-01 | Beta smoke | `/` → register | N/A | ✅ PASS | N/A | HTTP 302 → `/register` | — |
| BETA-02 | Beta smoke | `robots.txt` disallow all | N/A | ✅ PASS | N/A | `Disallow: /` | — |
| BETA-03 | Beta smoke | `/memorisation` → login (no learner on beta) | N/A | ✅ PASS | N/A | HTTP 302 → `/login` | — |
| PROD-01 | Production smoke | `/login` reachable | N/A | N/A | ✅ PASS | HTTP 200 | — |
| PROD-02 | Production smoke | `/teacher` | N/A | N/A | ✅ N/A | HTTP 404 — teacher platform not exposed | — |

---

## Failures (detail)

### P2 — `SubscriptionFoundationTest` (PHPUnit broad filter)

- **Env:** localhost  
- **Repro:** `php -d memory_limit=1G vendor/bin/phpunit --filter='Teacher|…'` (327 tests)  
- **Expected:** Teacher/institution billing audiences separate from individual plan  
- **Actual:** `Failed asserting that true is false` at `SubscriptionFoundationTest.php:250`  
- **Note:** Not in the 187-test critical teacher slice (slice **PASS**).

### P2 — `MrMutqinInterpretTest::test_teacher_student_count_command`

- **Env:** localhost  
- **Actual:** `Route [api.mr-mutqin.interpret] not defined`  
- **Note:** Assistant route optional; not teacher core workflow.

### P3 — `teacher-mobile-css-isolation.test.mjs`

- **Env:** localhost  
- **Actual:** `assert.ok(changes > 0)` — working tree matches `HEAD` for `teacher-mobile.css` (test expects a scoped mobile diff).  
- **Likely:** Test is a regression guard when mobile CSS changes; fails on unchanged tree.

### P2 — `teacher-playback-review-footer.test.mjs`

- **Env:** localhost  
- **Note:** Failed in full `npm run test:mutqin` run; not re-isolated in this pass. See [BETA_READINESS.md](./BETA_READINESS.md) for playback review ordering fixes.

### BLOCKED — Authenticated beta / production teacher

- Missing authorised disposable QA accounts in this environment (beta deploy doc: `SHOW_DEMO_ACCOUNTS=false` on beta).

### NOT RUN — Playwright full matrix

- `bash scripts/run-mobile-responsive-qa.sh` (teacher 8125 + platform 8001 + preview 8003) not executed end-to-end this pass (~5m+); prior evidence `docs/mutqin-2.0/evidence/qa-run-summary-20261215.md`.

---

## Commands executed (this pass)

```bash
npm run lint:imports                    # pass
npm run build                           # pass
php -d memory_limit=512M vendor/bin/phpunit --colors=never \
  tests/Feature/TeacherDashboardTest.php \
  tests/Feature/TeacherStudentCreationAndProgressTest.php \
  tests/Feature/TeacherRecitationPlaybackTest.php \
  tests/Feature/TeacherHomeworkProgressAssessmentTest.php \
  tests/Feature/StudentImportTest.php \
  tests/Feature/LearningPlansTest.php \
  tests/Feature/TeacherOnboardingTest.php \
  tests/Feature/LearningPlanImportTest.php \
  tests/Feature/TeacherBetaAccessTest.php \
  tests/Feature/BetaReleaseRegressionTest.php \
  tests/Feature/BetaTeacherOnboardingTest.php \
  tests/Feature/TeacherNotificationsTest.php \
  tests/Feature/OrganisationInstitutionAdminTest.php \
  tests/Feature/StudentTeacherParentIntegrationTest.php \
  tests/Feature/HomeworkVoiceAudioAccessTest.php
# OK (187 tests, 2472 assertions)

# Teacher + related homework JS (53 files): 52 pass, 1 fail (css-isolation)
npm run test:mutqin                     # 323/355 files pass

# Local browser (after npx playwright install chromium)
MUTQIN_BETA_QA_BROWSERS=chromium MUTQIN_BETA_QA_BASE=http://127.0.0.1:8126 \
  node tests/js/beta-release-browser-audit.cjs   # defects: 0
```

Read-only:

```bash
curl -sI https://beta.mutqin.ai/login
curl -sI https://mutqin.ai/login
curl -sL -w "%{http_code} %{url_effective}\n" https://mutqin.ai/teacher
curl -s https://beta.mutqin.ai/health
curl -s https://mutqin.ai/health
```

**Teacher routes (discovery):** Web `routes/web/app.php` — `/teacher`, `/teacher/onboarding`, tutorial route. API prefix `api/teacher/*` in `routes/api.php` (overview, students, attendance, assignments, playback, plans, messages, notifications, progress reports, institution APIs behind `teacher.features`).

**Existing suites reused:** PHPUnit files above; JS `tests/js/teacher-*.test.mjs`, `homework-*.test.mjs`; browser `tests/js/beta-release-browser-audit.cjs`; orchestrator `scripts/run-mobile-responsive-qa.sh`.

---

## Benchmarks (six dimensions) — evidence only

| Dimension | Evidence this pass | Teacher trial / 9+ rating |
|-----------|-------------------|---------------------------|
| **Reliability** | Critical PHP slice 187/187; browser audit 0 defects; broad PHPUnit/JS not fully green | **Unverified** as 9+ |
| **Stability** | No Chromium `pageerror` in audit; health `degraded` on live hosts | **Unverified** |
| **Teacher workflow efficiency** | Not timed (assign/review steps) | **Unverified** (target ≥30% vs baseline) |
| **Ease of use** | No unaided teacher cohort | **Unverified** (target ≥90% tasks, median ≥9/10) |
| **Supports student improvement** | Lifecycle + feedback tests pass; comparable audio not exercised in empty submitted queue fixture | **Unverified** longitudinally |
| **UI/UX optimisation** | Chromium overflow checks 320–1920 on core teacher views | **Unverified** without teacher clarity ratings |

Competitor products were not scored (no authorised equivalent task access).

---

## Prioritized next actions

1. **P1:** Run authenticated smoke on `https://beta.mutqin.ai` with approved QA teacher accounts (read-only first, then disposable write data).  
2. **P1:** Recruit 5–10 teachers for timed trials (add student, multi assign, review/return, find comparable recitation, feedback) per [BETA_READINESS.md](./BETA_READINESS.md).  
3. **P2:** Re-run `scripts/run-mobile-responsive-qa.sh` (Firefox/WebKit + homework reopen fixture) after deploy verification.  
4. **P2:** Triage `teacher-playback-review-footer.test.mjs` and full-suite PHPUnit/JS failures unrelated to teacher slice before CI GO.  
5. **P3:** Adjust or skip `teacher-mobile-css-isolation.test.mjs` when no mobile CSS diff is expected, or document intentional CSS freeze.