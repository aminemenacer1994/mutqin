# Test results — 16 December 2026

Only commands listed here were executed in this audit. A row is a pass only when that command finished green.

## Backend

| Command | Result |
| --- | --- |
| `php artisan test tests/Feature/BetaReleaseRegressionTest.php` | **Pass** on the audit run. 6 tests, 143 assertions, 6.52s. |
| Re-run after the finding fixes: `BetaReleaseRegressionTest`, `TeacherBetaManagementTest`, `TeacherBetaAccessTest`, `BetaTeacherOnboardingTest` | **Pass.** 41 tests, 488 assertions, 17.90s. The beta host now records a teacher submission, and a stored cap of 1 rejects the next registration. |
| `php artisan test` on `TeacherBetaAccessTest`, `TeacherBetaManagementTest`, `BetaTeacherOnboardingTest`, `TeacherBetaSeederTest`, `VerifyTeacherBetaDeployCommandTest`, `BetaDemoClassroomPlanterTest` | **40 passed, 1 failed** on the first run. The failure was `BetaTeacherOnboardingTest`: the dashboard seeded 20 assignments, and the test required 50. |
| Re-run of `test_teacher_dashboard_seeds_demo_data_before_onboarding_completes` after aligning the assertion with `BetaDemoClassroomPlanter::MIN_HOMEWORK` (2 per sample student) | **Pass.** 9 assertions. |
| `php artisan test tests/Feature/TeacherDashboardTest.php --filter=test_teacher_can_assess_recitation_separately_from_ai_score` | **Pass.** 14 assertions. AI wording match is not labelled as Tajweed, and an out-of-range Tajweed score is rejected. |

`BetaReleaseRegressionTest` covered:

- Registration forces the teacher role even if the form posts `account_role=student`.
- Login, logout, session end (`401` on `/api/teacher/overview` after logout), password reset, and the verification notice when `AUTH_REQUIRE_EMAIL_VERIFICATION` is on.
- Beta host returns `404` for teacher requests to `/memorisation`, `/parent`, learner assignments, and the parent shell.
- A student login on the beta host is rejected.
- Two teachers cannot read or change each other's students, assignments, plans, attendance, messages, instruction audio, or approvals.
- Hifz and Tajweed require a recording. Nazra and Revision do not, unless recording is requested.
- On the beta host, student submission and student approval return `403`. Teacher approval before submission returns `422`. A teacher can record the submission and then approve it without turning the beta flag off.
- With the beta flag off, submission without audio returns `422`, a recording allows submission but not completion, a repeated submit does not add a second submission, text and voice feedback work, a PHP upload is rejected, correction requires new work, the teacher can approve, and reopen clears the completed timestamp.
- The teacher can change the deadline before the student starts, and cannot change it after start.
- A class assignment creates one recipient per consented student.
- Overdue revision is included in the attention roster. Overview `kpis.needs_attention` is `1`.
- The first `/teacher` visit seeds 10 sample students. Another teacher receives `404` for those profiles. Memorisation redirects those sample users to login.
- Real CSV import is rejected and does not create `sara@example.test`.
- Feedback create, validation, and `429` after repeated posts.
- A stored `max_teachers` of 1 now rejects the next registration. `TeacherBetaManagementTest::test_registration_closes_when_a_stored_cap_is_reached` passed.

## Frontend unit

| Command | Result |
| --- | --- |
| `node --experimental-vm-modules --test tests/js/teacher-done-modal-readonly.test.mjs` | **Pass.** 3 tests, including after the record-submission control was added. Done detail has no composer or textarea. Teacher notes use text interpolation. |
| `node --experimental-vm-modules tests/js/teacher-wording-match-score.test.mjs` | **Pass** after extra words were excluded. Expected `{ matched: 2, evaluated: 4, percent: 50 }`. |
| `npm run build` | **Pass.** Mix compiled in 1.82m. Theme CSS gate passed. |
| Phone check on `http://127.0.0.1:8127` at 390×844 | **Pass.** Tour card clears the bottom nav. Skip closes it. Students opens. An overdue Hifz assignment shows Record submission and does not show Mark complete. |
| `tests/js/recitation-mistake-detection.test.mjs` | **Pass.** |
| `tests/js/ai-recitation-reliability.test.mjs` | **Pass.** |
| `tests/js/recitation-edge-scenarios.test.mjs` | **Pass.** |
| `tests/js/recitation-validation.test.mjs` | **Pass.** |

## Browser

Local server: `http://127.0.0.1:8126`, SQLite `/tmp/mutqin-beta-audit.sqlite`, beta flag on, parent features off. Server stopped after the run.

`node tests/js/beta-release-browser-audit.cjs`

| Check | Result |
| --- | --- |
| `POST /sign-out` without a CSRF token | **Pass.** HTTP 419. The first probe used `/logout`, which is not the route (`405`). |
| Chromium registration through to `/teacher` | **Pass** on the final run. |
| Firefox and WebKit registration | **Pass** on the final run, after each browser used its own email. An earlier shared email correctly showed "The email has already been taken." |
| Viewports 320, 375, 390, 430, 768, 1440, 1920, light and dark | **No horizontal overflow recorded** on the views that finished. Chromium stopped on Messages when a navigation destroyed the page context, so that view was not measured at every viewport. Firefox and WebKit were measured at 390 and 1440 for Overview and Homework. |
| Firefox font downloads | **Fail in this environment.** Plus Jakarta Sans, Amiri, and Bootstrap Icons did not download. The register page still rendered. |
| WebKit console | `ChunkLoadError` for `feedback-modal` during bootstrap. `GET /js/feedback-modal.js` returned **200**. `interactive-widget` is ignored by WebKit. |
| Onboarding spotlight | Observed blocking bottom-nav clicks until Skip tour. The audit script then dismissed it in order to measure the pages. |

Screenshots from intermediate harness failures are in `docs/qa/screenshots/`. They show a blank page, a duplicate-email register form, and a navigation timeout. They are not product overflow defects. The raw log is `docs/qa/screenshots/browser-audit.json`.

## Not run

- `composer test` / the full PHPUnit directory.
- `npm run test:mutqin` as a whole.
- Live Speechmatics, paid email, and Stripe.
- A 50-teacher load test.
- Microphone permission grant, session lifetime expiry, and flicker timing.
