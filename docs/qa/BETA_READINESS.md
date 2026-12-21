# Mutqin readiness and benchmark — 21 December 2026

**Decision: private-beta teacher journeys are implemented and covered by automated checks. Six-dimension 9+ ratings are unverified.** No teacher-trial sample, timed baseline, or authorised competitor access was available. Failed critical gates are not averaged away.

Date: 21 December 2026. Commit: `3442b630ea9f36d2d0a4d0aff603fc06fc8bb303` on `main`, with uncommitted teacher-workspace and test repairs in the working tree. PHP 8.3.24, Node v24.23.0, PHPUnit 11. PHPUnit used sqlite `:memory:`. Browser writes used the isolated SQLite file `/tmp/mutqin-teacher-mobile-overhaul.sqlite` at `http://127.0.0.1:8138`. Live MySQL student data was not written. No deployment.

`AGENTS.md` is not in the repository. Shared rules were read from `docs/00-shared-rules.md`.

## Six dimensions

Targets below are the proposed release criteria. A 9+ rating is recorded only with the evidence those criteria require.

| Dimension | Proposed 9+ evidence | Measured result | Rating |
| --- | --- | --- | --- |
| Reliability | All critical journey tests pass; no unresolved critical data loss, incorrect status, or tenant isolation defect | Teacher critical PHP slice: 173 passed. Full PHPUnit: 1713 passed, 67 failed, 5 errors. Teacher isolation and homework lifecycle tests passed. Full suite is not green. | unverified |
| Stability | No reproducible blocking crash, flicker, or uncaught application error on covered core flows; representative timings recorded | Chromium on the isolated teacher fixture recorded no `pageerror`. Login 2605 ms, students 1398 ms, assignments 1599 ms, progress 1520 ms, reload 2004 ms, mobile home 1383 ms. `GET /api/dashboard` cold build used 111 queries against a budget of 52. Public `/health` on mutqin.ai and beta.mutqin.ai returned HTTP 200 `{"status":"degraded"}`. | unverified |
| Teacher workflow efficiency | Median comparable assign/review time at least 30% lower than teachers' baseline; fewer unnecessary steps | No 5–10 teacher trials and no timed baseline against existing methods. | unverified |
| Ease of use | At least 90% unaided core task completion; median ease rating ≥9/10 | No unaided teacher trials. | unverified |
| Supports student improvement | At least 90% of tested teacher/student feedback and progress tasks completed correctly; comparable dated evidence and a clear next action | PHP homework lifecycle, feedback, correction, and progress tests passed. Isolated fixture had no submitted homework and no recitation checks, so comparable dated audio was not observed in the browser. Learning over weeks was not tracked. | unverified |
| UI/UX optimisation | At least 90% of agreed usability checks pass; no critical accessibility or responsive blocker; teacher feedback confirms clarity | Earlier today, Chromium overflow checks on this fixture passed at 320–1440. This pass: 390 and 1440 Chromium, completed and returned homework dialogs, no page errors. Firefox and WebKit were not re-run. No teacher clarity ratings. | unverified |

## Journey classification

Beta-host behaviour unless noted. Status is working / partial / broken / missing.

| Requirement | Status | Evidence |
| --- | --- | --- |
| Auth / ownership | working | `tests/Feature/TeacherBetaAccessTest.php`, `tests/Feature/BetaReleaseRegressionTest.php`. Guest `/api/teacher/overview` returned 401 on the isolated server. Two teachers cannot read each other's students. |
| Student import / add student | partial | Name-only add works (`TeacherOnboardingTest`, `TeacherStudentCreationAndProgressTest`). Beta CSV import stays locked until `real_student_imports` (`BetaReleaseRegressionTest`). Learning-plan sample import now uses Revision instead of unsupported Tajweed (`resources/learning-plan-import-samples/*`, `LearningPlanImportTest`). |
| Assignment lifecycle | working on the teacher path; partial for learner submit on the beta host | `BetaReleaseRegressionTest::test_assignment_lifecycle_for_nazra_hifz_tajweed_and_revision`. Teacher records submission. Student complete stays 403 on the beta host by design. |
| Recording | working | Same lifecycle test: Hifz requires audio; Nazra does not unless requested; PHP upload rejected. Live microphone permission was not granted in this pass. |
| Feedback / revision | working | Lifecycle test plus `tests/js/teacher-feedback-revision.test.mjs` and `tests/js/teacher-message-recovery.test.mjs` (17/17). Playback review order is wording, attention, assessment, feedback, then revision (`TeacherRecitationPlaybackReview.vue`). |
| Review queue | working | `tests/js/homework-review-queue.test.mjs`, overdue attention in `BetaReleaseRegressionTest`. Isolated fixture had 0 Submitted rows; Completed and Returned dialogs opened. |
| Comparison / date / audio | working in tests; partial in this browser fixture | `TeacherDashboardTest` comparable ranges; progress tab shows “Before and after recitation”. Fixture students had no wording checks, so dated audio comparison was not opened. |
| Counts | working | `tests/js/teacher-assignment-nav-count.test.mjs`. Isolated assignments nav showed 5. |
| Mobile | partial | Chromium 390 home and assignments had no horizontal overflow. Earlier overflow matrix 320–1440 passed on this fixture. Firefox and WebKit were not re-run. |
| Persistence | working | Reload of Students kept the workspace. `BetaTeacherOnboardingTest` keeps added students after reload. |
| Denied / failure / retry | working | `tests/js/teacher-auth-recovery.test.mjs` 6/6 after the session-expired import stub. Message retry identity tests passed. CSRF 419 remains covered in beta stability docs. |

Skipped as already working: teacher login/logout, tenant isolation, assignment create/review/return/approve/reopen on the teacher path, recording rules, review queue counts, and reload persistence. No duplicate routes, components, or navigation were added.

## What changed in this pass

Product:

- Restored feedback before revision in `resources/js/components/teacher/TeacherRecitationPlaybackReview.vue`.
- Learning-plan import samples now use Revision (`Layla revision`) because Tajweed is not an importable task type.

Tests and samples only, otherwise:

- Canonical profile section `recitations` in `tests/js/teacher-formatters.test.mjs`.
- Skeleton and playback layout assertions.
- Beta preview-nav assertions in `TeacherBetaAccessTest`.
- Register, student-role, and name-only onboarding assertions in `TeacherOnboardingTest`.
- Activated learning-plan import looks up `December Hifz` among the student's plans.
- Message-recovery loader no longer deadlocks on circular imports; student direct-message checks follow `LearnerStudentMessages.vue`.
- Auth-recovery stub includes `markTeacherSessionExpiredUi`.
- Stale source assertions updated for hidden Tajweed types, plan dismiss, memorisation URL, and self-assessment revision on the plan board.

Working tree also still contains earlier uncommitted teacher mobile and session-expired UI edits from previous passes today.

## Commands and results

| Command | Result |
| --- | --- |
| `npm run lint:imports` | Pass. `verify-js-imports: ok (662 files)`. |
| Typecheck | Not run. The repo has no `vue-tsc` or ESLint project script. |
| `npm run build` | Pass earlier in this audit. Mix compiled in 1.99m. Theme CSS gate passed. |
| `npm run audit:recitation-scenarios` | Pass. JS/PHP scored-accuracy parity 100%. Local fixtures; no live Speechmatics call. |
| `php -d memory_limit=1024M vendor/bin/phpunit --colors=never` | Fail. 1785 tests, 13751 assertions, 1713 passed, 67 failed, 5 errors. First run before the last test repairs: 1785 tests, 13698 assertions, 72 failed, 5 errors. |
| Teacher PHP slice listed below | Pass. 173 tests, 2364 assertions. |
| `npm run test:mutqin` | Fail. 326/355 files passed, 29 failed. `teacher-message-recovery.test.mjs` passed 17/17 and no longer hangs. `assignment-self-assessment.test.mjs` failed in that suite, then passed after the plan-board assertion update. |
| Isolated Chromium teacher journey on `http://127.0.0.1:8138` | Pass for login, students, add-student dialog, assignments, completed review, returned review, progress, reload, and 390 home. Submitted queue empty. No recitation checks on fixture students. |
| Read-only public smoke | `https://mutqin.ai/health` 200 degraded. `https://beta.mutqin.ai/health` 200 degraded. Login pages 200. `https://beta.mutqin.ai/` 302 to `/register`. No writes. |

Teacher PHP slice:

```bash
php -d memory_limit=512M artisan test --colors=never \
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
  tests/Feature/BetaTeacherOnboardingTest.php
```

Integrations: PHPUnit mocked mail, queue, and Speechmatics according to `phpunit.xml`. Browser checks used a real local Laravel server and cookie session. Public smoke was unauthenticated GET only.

JS files that failed in the 326/355 run: accessibility-production-pass, ai-review-details, analytics-modal-behaviour, assignment-self-assessment, audio-playback-guards, button-colour-semantics, consequential-confirm, homepage-features-carousel, i18n-keys, landing-preview-pricing, learner-connection, learner-learning-view, learner-settings-plan, learner-support-refresh, modal-consistency, mr-mutqin-contract, mushaf-annotation-marking, next-session-recommendation, parent-platform-foundation, phase1-parent-platform-navigation, phase5-student-my-learning, phase6-student-progress, post-session-info-architecture, post-session-recommendation-modal, student-platform-simplification, tajweed-colour-guide, tutorial-carousel, workspace-ai-recite-result-view, workspace-tour.

PHP errors: `MrMutqinInterpretTest` missing routes (4), `WaitingListSignupDatabaseTest` missing `deleted_at` (1). Remaining failures are mostly billing, subscription, preview, SEO, Speechmatics rate limits, and the student dashboard query budget. They were not treated as teacher-journey repairs in this pass.

## Open issues

**P0:** none found in the teacher isolation and homework tests executed here.

**P1:**

- Full PHPUnit and JS unit suites are not green, so CI-style reliability is not proven.
- Student `GET /api/dashboard?days=30` cold build used 111 queries; budget remains 52. Repeated achievement, product-event, and revision-reminder queries were in the dump. The budget was not raised.
- Private-beta teacher trials were not run, so efficiency, ease, and clarity stay unverified.
- Firefox and WebKit were not re-run after the current assets.

**P2 / watch:**

- Beta CSV import remains locked.
- Isolated fixture had no submitted homework and no recitation checks for a live comparison.
- Lesson mushaf marking is no longer asserted on the attendance sheet (`context-type="teacher_lesson"` is absent).
- Progressive-hiding entry is no longer mounted on the teacher profile progress tab.
- Public health is `degraded`, which the monitoring docs treat as up.

## Competitor comparison

IlmIng, OpenHafith, Track My Quran, Taleem Pro, Quraniya, Makatib, and Qaff were not scored. Authorised access to equivalent tasks was not available. Public marketing pages were not treated as measured competitor results. No market-leadership claim is made.

## Next action

Recruit 5–10 nontechnical teachers for unaided trials: add a student, assign to multiple students, review and return work, find a comparable recitation, and give feedback. Record time, steps, and success against each teacher's current method. Keep writes on isolated fixtures. Separately, bring the student dashboard query count back within 52 and return the full PHPUnit and JS suites to green before any 9+ reliability or stability rating.
