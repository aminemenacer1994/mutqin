# Bug report — private beta audit

Severities: P0 security or data loss, P1 broken critical function, P2 functional or UI defect that is not a release blocker by itself, P3 cosmetic.

## P1 — Real homework cannot be submitted or completed on the beta host

**Status: fixed.** `TeacherAssignmentService::recordSubmissionByTeacher` records the class submission as awaiting confirmation. The assignment desk and the student profile expose Record submission on homework that is not yet submitted. Student complete and student approve stay forbidden on the beta host. Re-run of `BetaReleaseRegressionTest::test_assignment_lifecycle_for_nazra_hifz_tajweed_and_revision` passed with the beta flag still on for that path.

**Page / feature:** Assignments. Learner `POST /api/me/assignments/{recipient}/complete`. Teacher `POST /api/teacher/assignment-recipients/{recipient}/approve`.

**Steps:**

1. Enable the teacher beta on `beta.mutqin.ai` (or `127.0.0.1` with `MUTQIN_TEACHER_BETA_HOST` set to that host).
2. As a teacher, assign Hifz to a consented student and attach a scored attempt.
3. As that student, submit the assignment.
4. As the teacher, approve it before any submission exists.

**Expected:** The student can submit a recording, and the teacher can then complete it from the feedback workflow. The student cannot set the homework to completed.

**Actual:** The student submission returns `403` because `EnsureTeacherBetaAccess` logs out anyone who is not an allowed teacher. Teacher approval returns `422` ("The student has not submitted this task yet."). There is no other controller that calls `TeacherAssignmentService::completeByStudent`. Sample homework can still be reviewed because `BetaDemoClassroomPlanter` writes `student_completed_at` directly.

With the beta flag off, the same assignment then enforces audio, blocks student approval, accepts text and voice feedback, rejects a `.php` upload, requires new work after a correction, lets the teacher approve, and lets the teacher reopen.

**Root cause:** Beta access control and the homework state machine do not meet. Submission is learner-only. Completion requires that submission. The beta host forbids learner API access.

**Files:**

- `app/Http/Middleware/EnsureTeacherBetaAccess.php`
- `app/Http/Controllers/Api/Learning/LearnerSupportController.php`
- `app/Services/Teacher/TeacherAssignmentService.php` (`completeByStudent`, `approveByTeacher`)
- `tests/Feature/BetaReleaseRegressionTest.php`

**Fix:** Add a teacher-side way to record the student's recording and submission without opening the learner platform, or allow a narrowly scoped submission route that still cannot mark homework completed. Do not remove the beta block on `/memorisation` or parent routes.

**Regression:** `BetaReleaseRegressionTest::test_assignment_lifecycle_for_nazra_hifz_tajweed_and_revision` already asserts the `403` and the `422`. Extend it when a teacher submission path exists.

## P2 — Wording-match percent counts extra words

**Status: fixed.** `isEvaluatedTeacherWord` skips `extra` and insertion tokens. `tests/js/teacher-wording-match-score.test.mjs` passed with the existing expectation `{ matched: 2, evaluated: 4, percent: 50 }`.

**Page / feature:** Teacher playback wording-match display.

**Steps:** Score six words: two correct, one partial, one wrong, one pending, one extra. Call `wordingScoreFromWords`.

**Expected:** `{ matched: 2, evaluated: 4, percent: 50 }`. The module comment says the denominator is matched + uncertain + incorrect + omitted, not extras or unassessed words.

**Actual:** `{ matched: 2, evaluated: 5, percent: 40 }`. Pending is excluded. Extra is included because `studioWordStatusKey('extra')` is not the unassessed key, and `isEvaluatedTeacherWord` only skips unassessed words.

**Root cause:** `resources/js/scripts/teacher/wordingMatchScore.js` `isEvaluatedTeacherWord`.

**Files:** `resources/js/scripts/teacher/wordingMatchScore.js`, `tests/js/teacher-wording-match-score.test.mjs`.

**Fix:** Skip `extra` in `isEvaluatedTeacherWord`, matching the comment and the existing test. Do not change the test to expect 40%.

**Regression:** `tests/js/teacher-wording-match-score.test.mjs` (currently failing).

## P2 — Stored teacher cap does not stop registration

**Status: fixed.** `TeacherBeta::hasRegistrationCapacity()` rejects email registration and a new Google teacher once `max_teachers` is reached. A missing stored value uses `MUTQIN_TEACHER_BETA_MAX_TEACHERS` (default 50). Saving beta settings no longer clears the cap. `test_registration_closes_when_a_stored_cap_is_reached` and the release-gate cap check passed.

**Page / feature:** Beta registration and `teacher_beta_settings.max_teachers`.

**Steps:** Set `max_teachers` to 1, create one teacher, register another.

**Expected against the 50-teacher brief:** Registration stops at the cap.

**Actual:** The second teacher is created and `TeacherBeta::allows()` stays true. `TeacherBetaManagementTest` and `BetaReleaseRegressionTest` both assert this. `max_teachers` is stored and shown to admins. It is not read during registration. `TeacherBeta::allows()` only checks the teacher role and the program window.

**Root cause:** Capacity enforcement was removed when self-serve registration replaced invite tokens. The field remains.

**Files:** `app/Support/TeacherBeta.php`, `app/Services/TeacherBeta/TeacherBetaAdminService.php`, `tests/Feature/TeacherBetaManagementTest.php`.

**Fix:** If the 50-teacher limit is still required, reject registration in `RegisterController` when the teacher count reaches `TeacherBetaSetting.max_teachers`. If open registration is intentional, remove the cap from the operator docs so it is not treated as a control.

**Regression:** `BetaReleaseRegressionTest::test_feedback_validation_rate_limit_and_teacher_cap_behaviour`.

## P2 — WebKit reports the feedback modal chunk failed to load

**Status: built, browser not re-checked.** `scheduleFeedbackModalMount` now loads the chunk through `wrapChunkImport`, which retries a chunk error and then reloads once. `npm run build` compiled successfully (`public/js/app.js?id=af17622793d4214e827c593fbfbb5f86`). WebKit was not run again after that build.

**Page / feature:** Beta feedback modal bootstrap.

**Steps:** Open the local beta in Playwright WebKit after registration.

**Expected:** `feedback-modal` loads.

**Actual:** Console: `ChunkLoadError: Loading chunk feedback-modal failed` for `/js/feedback-modal.js?id=v207-93e8b340e213-20261216b`. A direct GET of that URL returned `200`. `public/mix-manifest.json` records a different query id (`80f51e1b1830b86fa4ff720eb3aa6279`). The feedback API itself passed in PHPUnit, including rate limiting.

**Root cause:** Not confirmed. The file is present. WebKit still failed the webpack chunk during bootstrap. Firefox and Chromium did not log this error.

**Files:** `public/js/app.js`, `public/js/feedback-modal.js`, `public/mix-manifest.json`.

**Fix:** Confirm the button opens on Safari. Rebuild so `app.js` and the chunk id match, and retry the chunk load in the bootstrap error handler.

**Regression:** `tests/js/beta-release-browser-audit.cjs` records the console error. A click on the feedback control is still manual.

## P2 — Getting-started tour blocks the bottom navigation

**Status: fixed.** On a 390×844 viewport the card sits above the bottom nav (card bottom 756, nav top 795) at `z-index` 1300. Skip closes the tour. Students in the bottom nav then opens the roster. Checked on the throwaway server at `127.0.0.1:8127`.

**Page / feature:** Teacher overview, first visit.

**Steps:** Register on a narrow viewport and try to open Students or Homework while step 1 of the tour is showing.

**Expected:** Skip tour and Next are usable, and the bottom nav works after skip.

**Actual:** `.teacher-spotlight__blocker` intercepts pointer events. Playwright could not click `[data-sandbox-tour=nav-students]` until the tour was removed. The tour card sits over the bottom nav (Home, Students, Homework, Messages, More). Skip tour was visible in the first WebKit capture.

**Root cause:** `teacher-spotlight` uses a full-screen blocker and `aria-modal="false"`.

**Files:** teacher spotlight component (class `teacher-spotlight`).

**Fix:** Keep the blocker off the Skip and Next controls at 320–430px, and restore nav clicks immediately after Skip.

**Regression:** `tests/js/beta-release-browser-audit.cjs`.

## P3 — External fonts failed in Firefox during this run

Plus Jakarta Sans, Amiri, and Bootstrap Icons failed to download in Playwright Firefox (`status=2152398850`). The register page still showed the form. Treat this as an environment failure unless it reproduces on a normal network.

## Not a product defect

`BetaTeacherOnboardingTest` expected at least 50 assignments. `BetaDemoClassroomPlanter` documents two homework rows per sample student (20 for ten students) and three plans per student. The assertion now uses those constants. The re-run passed.

## Checked and not filed

- Cross-teacher IDOR for students, assignments, plans, attendance, messages, and instruction audio: not found.
- Student and parent routes on the beta host: blocked.
- Real student CSV import: blocked.
- Assignment feedback stored as JSON and rendered with `{{ teacherNote }}`, not `v-html`.
- Voice-note upload of `notes.php`: `422`.
- Guest overview: `401` after logout.
- Automated Tajweed or Makhraj scoring: not claimed. Teacher assessment is a separate score.
