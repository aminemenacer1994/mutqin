# Mobile teacher overhaul — 13–14 December 2026

Implemented in the existing Laravel/Vue teacher platform. The user subsequently authorized a new teacher reopening workflow. It adds one teacher-only API action and stores its audit history in existing JSON evidence; no database migration, subscription change or role expansion is required. The existing `991.98px` mobile breakpoint and teacher theme tokens remain the boundary between phone and desktop interfaces.

## Route and component audit

| Destination / workflow | Mobile treatment | Existing behavior retained |
|---|---|---|
| `/register`, `/teacher/onboarding` | Existing responsive onboarding verified; shared import dialog uses full-screen phone layout | Invitation checks, teacher-only role, onboarding persistence, CSV validation and enrolment |
| `/teacher` Home | One Assign homework action; actionable queue, overdue work under Needs Attention, recent activity; desktop KPI grid omitted on phones | Actual overview/roster data and existing priority ordering |
| `?view=students` | Avatar/name/learning-information rows; search; Add student primary, Import secondary; filters expand | Pagination, archived records, restore, class permissions and import limits |
| `?view=student&student=…` | Defaults to Homework; Homework/Progress/Attendance tabs; direct Learning Plans and Messages shortcuts | Analytics remain in Progress; existing management/confirmation actions |
| `?view=assignments` | Compact rows with student, range, category, date, status and one primary action; Submitted/Assigned/Done/Overdue/All filters | Canonical task lifecycle, overdue calculation, task-specific recording requirements and pre-submission edit actions |
| Assign homework | Full-screen single-column form; inline scrollable student/surah lists; multi-student selector inside the form | Existing `student_ids`, types, learning categories, range/deadline validation, optional instructions, recordings and submission guard |
| Recitation review / `?view=reviews` | Full-screen review; 56px playback control, separate seek/segment controls; detailed wording results collapsed; assessment and response in one scrollable flow | Qur’an rendering, AI-versus-teacher distinction, text/voice feedback, review save, correction and approval rules |
| `?view=attendance` | Flat register, touch status controls, date/class/bulk controls; decorative introductory metrics omitted | Immediate per-row saves, clear/toggle behavior, notes and bulk actions |
| `?view=plans` and profile Plans | Simple full-width plan rows; detail opens before secondary edit/delete actions; full-screen forms | Activities, drafts, activation, progress, conflicts, voice instructions and destructive confirmation |
| `?view=messages` | Conversation list → focused full-screen thread; Back; collapsed search/quick replies; composer follows `visualViewport` | Existing student/parent communication permissions, text/voice messages, unread state and search |
| `?view=settings`, More, `/profile` | Compact More sheet; Home/Students/Homework/Messages/More bottom bar; top-right avatar opens Profile | Secondary destinations, account settings, logout and private-beta restrictions |

The new `TeacherReopenHomework.vue` component is shared by the Homework and student-profile details. `POST /api/teacher/assignment-recipients/{recipient}/reopen` accepts an optional note, the current review version, and a client request UUID. The existing correction state represents the new practice cycle; the timeline distinguishes reopening and preserves the prior approval date.

Core changes live in `TeacherDashboard.vue`, the existing `Teacher*` components, `TeacherAddStudent.vue`, `TeacherMobileFilters.vue`, and `resources/js/styles/teacher-mobile.css`. The CSS is loaded last by the teacher Sass entry and scoped to teacher surfaces. Shared teleported dialogs receive the phone layout only when a teacher shell is present. Student and parent styles are unchanged.

## Functional and accessibility fixes

- Direct Add student uses the current import service and its validation/enrolment safeguards. Existing users require confirmation; busy state prevents repeated submissions; failed requests keep recoverable batch state.
- Bulk selection now handles an empty search correctly and submits all checked students through the existing API.
- Essential English/Arabic names wrap; list rows replace compressed tables on phones. Inputs use at least 16px text and key controls target 44px or more.
- Full-screen dialogs retain focus trapping, dirty-form confirmation, scroll locking, safe-area padding and keyboard-aware sizing. Small destructive confirmations stay compact.
- More restores keyboard focus to its trigger. Navigation height is measured so larger text reserves enough bottom space.
- The focused message view removes surrounding toolbar/navigation space and keeps Send accessible at simulated viewport heights of 844, 400 and 320px. Quick replies share the expandable search area on phones.
- Audio transport no longer squeezes the seek bar between segment actions. Initial mobile disclosure state is read before component computed properties initialize.
- Production build output preserves the existing minified assets. The reopening transition is the authorized backend addition; no stored production data was modified.

## Validation

All browser mutations used disposable local SQLite databases with synthetic students, messages, plans and a silent recitation fixture. Microphone tests used Chromium's fake media device. Mail used the array driver; no live classroom or billing record was modified.

| Check | Result |
|---|---|
| Main teacher pages, Add student, profile, Assign homework | Chromium widths 320, 360, 375, 390, 393, 412, 430, 480, 768, 1024, 1440; light/dark; 768×500 landscape; no document overflow |
| Dialog containment and bottom navigation | Main forms stay within viewport; navigation hidden during focused work |
| Registration/onboarding | Passed at 390, 768, 1440; resume, guidance, CSV import, profile and beta isolation covered by existing suite |
| Student creation | Actual save, long Arabic/English name, roster refresh and double-click protection passed |
| Homework | Actual two-student assignment, pre-submission edits/deadline extension, text/voice feedback, playable fixture, review completion and return for correction passed |
| Submission lifecycle | Required additional correction attempt supplied in isolated fixture; resubmission and approval passed; completed detail had no edit/correction controls |
| Attendance | Individual and bulk status changes persisted after reload; existing toggle-to-clear semantics retained |
| Learning plans | Draft create/edit passed; duplicate-title validation also visibly handled |
| Messaging | Actual text send, profile shortcut, back navigation, hidden bottom nav, short viewport composer passed |
| Accessibility/states | 200% root text on main lists; More Escape/focus; empty search; injected loading/500-error/retry; avatar Profile passed |
| Build | `npm run build`: import validation (639 files with reopening), production Mix and theme CSS gate passed |
| JavaScript | Five focused test files passed: lifecycle, formatters, viewport separation, platform isolation, responsive foundation |
| PHP (13 December baseline pass) | 108 tests, 1,490 assertions, 102 passed / 6 failed; all failures reproduced on unchanged HEAD |
| Reopening transition | Five focused API tests passed, 60 assertions; timeline history test passed; browser confirmation/save/reload passed at 320/390/768/1440 in light/dark |
| Final PHP regression | 121 tests, 1,601 assertions, 115 passed / the same 6 baseline failures |

The six baseline PHP failures are:

1. `TeacherDashboardTest::test_teacher_can_send_direct_message_voice_note` — audio URL returns 404.
2. `TeacherDashboardTest::test_student_and_teacher_can_exchange_messages_on_the_assigned_task` — audio URL returns 404.
3. `TeacherDashboardTest::test_existing_learner_dashboard_still_loads` — expected learner endpoint returns 404.
4. `TeacherBetaAccessTest::test_login_lands_on_the_teacher_dashboard_and_revoked_teachers_cannot_enter` — login/onboarding redirect expectation differs.
5. `BetaTeacherOnboardingTest::test_registration_is_invite_only_and_forces_teacher_role` — expected validation error absent.
6. `BetaTeacherOnboardingTest::test_suspended_or_expired_invitation_cannot_register` — expected validation error absent.

Baseline comparison used `git archive HEAD` in `/tmp/mutqin-mobile-head`, with Composer App/Tests class mappings redirected to that checkout. These remain unresolved backend/test discrepancies, not a passing regression suite.

### Re-running browser checks

Use a disposable local database with the existing onboarding QA teacher (`qa.desktop@school.test`) and students. The existing `beta-teacher-onboarding-browser.cjs` creates that classroom from `qa.mobile`, `qa.tablet` and `qa.desktop` invitations; its default password is contained in the test. Enable private beta and real-student imports only for the local QA server, with array mail and synchronous queues.

```sh
MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8125 node tests/js/teacher-mobile-overhaul.cjs
MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8125 node tests/js/teacher-mobile-states.cjs
MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8125 node tests/js/teacher-homework-reopen.cjs
MUTQIN_BETA_QA_BASE=http://127.0.0.1:8126 node tests/js/beta-teacher-onboarding-browser.cjs
```

The reopening browser script requires a completed An-Nas fixture and mutates it once. The new mobile scripts reject non-local hostnames. The overview error/loading cases are intercepted only inside the test browser. Recitation lifecycle checks additionally used a disposable local attempt/audio fixture; those manual checks are documented above rather than represented as a generally seeded test.

## Decisions and remaining limitations

- **Recording:** the user explicitly chose existing task-specific recording requirements. Universal mandatory audio was not introduced.
- **Completed homework:** the user explicitly authorized reopening on 14 December. A confirmed Reopen homework action starts a new practice/submission cycle; other completed detail fields stay read-only. Earlier approvals, submissions and feedback remain saved. Owner/consent checks, request idempotency and review-version checks protect the transition. Completed linked plans become active (paused if another plan is already active); archived plans stay archived. Completed assignment reminders reopen for the new cycle.
- **Attendance:** existing automatic saves are preserved. A second Save Attendance button would duplicate an already-completed operation, so the interface uses the existing saved/error feedback.
- **Device coverage:** Chromium viewport resizing tests the layout response, not an actual iOS/Android virtual keyboard. Physical Safari/Chrome, notches, dynamic toolbars and screen-reader use still need device QA. Safe-area and visual-viewport support are implemented but not claimed as physically verified.
- **Other-role coverage:** static platform isolation, backend permission checks and private-beta route rejection passed where noted; this is not an exhaustive visual pass through every student/parent page.
- **Deployment:** changes are local and have not been deployed.

Representative screenshots are in [evidence/teacher-mobile-2026-12-13](evidence/teacher-mobile-2026-12-13/).
