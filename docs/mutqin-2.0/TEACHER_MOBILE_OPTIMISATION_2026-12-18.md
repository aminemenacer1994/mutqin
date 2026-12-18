# Teacher mobile optimisation — 18 December 2026

This pass builds on the existing teacher mobile implementation. The boundary remains Bootstrap `lg`: mobile below `992px`; tablet/desktop at and above `992px` retain their existing layouts. No dependencies, routes, APIs, permission rules, assignment transitions or backend changes were introduced by this pass.

## Changes in this pass

- The bottom navigation now names Assignments explicitly. Its existing five destinations remain Home, Students, Assignments, Messages and More.
- Assignments has three primary filters: To do, Submitted and Done. All, Overdue and In progress remain accessible inside the filter disclosure. Mobile status selection is separate from the existing desktop status selection.
- Student-profile sections wrap into readable rows instead of truncating five labels. The nested homework list uses a native status selector. All existing filters remain available.
- The assignment form places From/To together and keeps optional written/voice instructions in a disclosure. An active recorder stays visible if the disclosure is collapsed.
- Controls and fields use a minimum 44px target and 16px field text. The learning-plan student picker fills its own row instead of shrinking beside search.
- Attendance uses compact rows, readable names, the existing completion summary and quick status controls. On narrow phones the week dates use two rows. Its mobile calendar uses a native date field and the existing date-selection handler.
- Before/after recitation players stack on mobile, retaining their dates and existing audio controls.
- Focused messages hide the surrounding page toolbar and expose message search in a disclosure. The existing visual-viewport sizing and scroll behavior retain access to the composer.
- A pre-existing Add student CSV error passed the `importEmail` method instead of its result. The mobile form now resolves that value before using the existing upload/process/review/commit service. The desktop save path is unchanged. Unit tests cover provided/practice email and repeated clicks.

The owned application edits are in `teacher-mobile.css`, `scripts/teacher/constants.js`, `TeacherAssignmentsSection.vue`, `TeacherTaskSheet.vue`, `TeacherAttendanceSection.vue`, `TeacherAddStudent.vue`, and the student-profile Tasks/Messages components. `public/css/teacher-dashboard.css` is generated from the teacher Sass entry.

## Validation

Browser checks use Chromium, synthetic classrooms in disposable local SQLite databases, array mail and fake microphone input. No live classroom or production account was changed.

| Check | Coverage |
|---|---|
| Teacher pages | Home, Students, Assignments, Learning plans, Attendance, Messages and Account |
| Nested profile | Homework, Recitations, Progress, Plans and Attendance |
| Main matrix | 196 mobile cases passed at 320, 375, 390, 414, 430, 768 and 991px in light/dark; no document overflow or visible targets below 44px |
| Main forms | Add student and Create assignment, including the same desktop screenshot matrix |
| Nested dialogs | 120 cases passed: recorded instruction, To do/Submitted/Done detail, attendance date/note/schedule, plan creation, recitation assessment and account sections at all five requested phone widths |
| Standard teacher import | Import dialog at all five requested phone widths, light/dark |
| Recording | Start, stop, playable preview, released microphone tracks, retained draft and discard confirmation |
| Actual saves | Messages, two assignments with instructions, attendance reload and learning-plan draft |
| Add student | Actual mobile save with Arabic name, double-click protection and reload persistence passed |
| Keyboard/layout states | 844/400/320px conversation heights, 200% root text, More Escape/focus, empty search, loading, API error/retry and avatar profile route |
| Backend | 21 focused tests, 342 assertions passed: homework progress assessment, assignment voice instructions, recitation playback and teacher features |
| Isolation | All 132 changed CSS declarations are inside teacher selectors and media queries below 992px; sampled student/parent/individual screenshots compared at 320, 390, 1024, 1280, 1440 and 1920px in both themes |
| Builds | Production Mix/import validation/theme gate passed; final development build passed |

The desktop gate compares 112 full-page screenshot pairs: 14 surfaces × four requested desktop widths × two themes. Chromium raster noise is limited to 0.01% of pixels differing by at most two RGB levels, plus at most two antialiased pixels differing by at most sixteen levels. Layout shifts and hover backgrounds fail the gate. Full captures and machine-readable results are under `/tmp/mutqin-teacher-mobile-dec18`; other-role captures are under `/tmp/mutqin-teacher-mobile-other-roles`.

## Concurrent workspace changes

The worktree had existing plan/attendance edits at the start. Additional edits to teacher progress, wording scores, review content and the progress backend appeared during this pass. Those edits were preserved; they are not part of the mobile changes listed above. The initial 112-pair desktop comparison passed before those later edits. Final integration differences, if present, are recorded separately in `desktop-differences.json` rather than being hidden or re-baselined.

**Final desktop result: 104 of 112 pairs passed.** The eight differences are the student Progress screen at every requested desktop width in both themes. Concurrent additions in `TeacherHifzProgress.vue` and its progress model changed that page's content and height. The final strict desktop gate therefore fails for the combined worktree. These changes were not reverted because they belong to concurrent work. Zero desktop differences cannot be certified for the combined worktree until those changes are reconciled.

**Mobile-only desktop result: all 112 pairs passed.** To separate this pass from concurrent work, an isolated source snapshot used HEAD plus the plan/attendance edits present at the start and only the eight owned mobile source changes. Its assets were served through the local browser harness against the original screenshots. All 196 mobile cases also passed in that build, with no overflow or undersized controls. The isolated build and matrix are under `/tmp/mutqin-teacher-mobile-isolated-source` and `/tmp/mutqin-teacher-mobile-isolated`. The exact owned source changes are preserved as `evidence/teacher-mobile-2026-12-18/mobile-only.patch`.

The final other-role matrix passed all 36 pairs. The remaining integration-test failures are two existing source assertions: `teacher-playback-review-layout.test.mjs` expects the former revision panel, and `teacher-done-modal-readonly.test.mjs` expects the former combined completion condition. Both expectations also fail against the unchanged HEAD structure. The lifecycle, viewport, plan-progress, progress-model, playback-sync, directory, messaging and mobile-specific tests passed where run.

Representative captures, machine-readable results and final logs are in [evidence/teacher-mobile-2026-12-18](evidence/teacher-mobile-2026-12-18/). Full matrices remain at the temporary paths above.

## Re-running

Use the existing disposable `qa.desktop@school.test` classroom for the read-only matrix and nested dialogs. Use a separate copy for save tests, so fixtures used by screenshot comparisons stay stable. The other-role test expects the synthetic platform-demo accounts. Scripts reject non-local hosts.

```sh
node tests/js/teacher-mobile-css-isolation.test.mjs
node tests/js/teacher-mobile-add-student.test.mjs
MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8135 node tests/js/teacher-mobile-optimisation.cjs --baseline
# Make/build the mobile change, then compare:
MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8135 node tests/js/teacher-mobile-optimisation.cjs --verify
MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8135 node tests/js/teacher-mobile-workflows.cjs
MUTQIN_MOBILE_FUNCTIONAL_BASE=http://127.0.0.1:8137 node tests/js/teacher-mobile-save-workflows.cjs
MUTQIN_MOBILE_QA_BASE=http://127.0.0.1:8137 node tests/js/teacher-mobile-add-student-browser.cjs
MUTQIN_MOBILE_OTHER_BASE=http://127.0.0.1:8136 node tests/js/teacher-mobile-platform-isolation.cjs --baseline
MUTQIN_MOBILE_OTHER_BASE=http://127.0.0.1:8136 node tests/js/teacher-mobile-platform-isolation.cjs --verify
# Optional: serve assets from an isolated build while keeping the same local API fixtures:
MUTQIN_MOBILE_QA_SHOTS=/tmp/mutqin-teacher-mobile-isolated MUTQIN_MOBILE_QA_ASSET_ROOT=/tmp/mutqin-teacher-mobile-isolated-source/public node tests/js/teacher-mobile-optimisation.cjs --verify
```

These are browser viewport and simulated-keyboard checks. Physical iOS/Android keyboards, safe areas, dynamic browser chrome and screen readers still require device QA. Other-role coverage samples the main screen for each role; it is not an exhaustive audit of every other-platform route. Changes remain local and have not been deployed to mutqin.ai or beta.mutqin.ai.
