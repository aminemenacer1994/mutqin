# Student workspace — teacher design alignment

Updated 1 January 2027. The teacher platform is the visual and structural reference for the student workspace. Student data, capabilities, APIs and authorization remain separate.

## Shared design contract

The student dashboard now opts into the teacher design with `data-workspace-design="teacher"`. Its role marker remains `data-platform-shell="student"`. Shared CSS accepts the existing teacher role or the explicit design opt-in; no teacher identity or permissions are assigned to students.

The student-specific shell overrides were removed. The teacher styles own the page width, desktop sidebar, mobile header and bottom navigation, greeting, typography, spacing, card surfaces, borders, shadows, tabs, fields and dialog chrome. Old student mobile rules are excluded when the shared teacher design is active. No duplicate copy of the teacher stylesheet was introduced.

## Screen inventory and resulting structure

| Student surface | Teacher pattern used |
| --- | --- |
| Home | Teacher greeting/identity header, desktop `TeacherKpiGrid`, `TeacherSectionPane` activity cards, shared avatars and navigation |
| Homework desktop | Teacher assignment table with Teacher, Homework, Due, Status and Actions columns |
| Homework mobile/tablet | Teacher task cards, type icon, status, metadata and contextual icon actions |
| Homework filters | Shared status controls and filter disclosure, with student search and status/type/deadline fields |
| Assignment and submission dialogs | Compact `TeacherDialog` title/pills hierarchy and `TeacherTaskDetailBreakdown` metadata |
| Learning plan | Teacher pane and plan summary styling, next milestone and remaining lesson rows |
| Progress | Teacher-style tabs for Recitation, Notes and Assignments; one section visible at a time, with date filters for relevant metrics |
| Messages | Teacher search toolbar above the inbox, shared inbox/thread structure, shared avatars and conversation components; mobile back/composer behavior retained |
| Profile | Teacher account identity, tabs and mobile panels; Profile, Teachers/classes and Preferences remain available |
| `/profile` | Existing common account page, preserving student access and compact mobile actions |
| `/memorisation` | Existing shared practice appearance; student-specific surface restyling removed |
| Recitation results | Shared result layout and surfaces, retaining student evidence grouping and unchecked states |

`LearnerAssignmentRow` uses the teacher mobile card structure. `LearnerAssignmentActions` keeps the same action selection and busy behavior in the desktop table and mobile cards. Cancelled and reassigned tasks have no start action. Desktop task titles still open details. Student forms, teacher feedback, attempts, recording/playback links, plan state and message permissions remain intact.

The original accessibility requirements remain: meaningful mobile action icons, accessible names/titles and minimum 44px student action targets. Navigation, choices, status labels and confirmation text remain visible. The mobile account panel closes before another tab is selected, and its close control restores focus to the selected tab.

## Data and content safeguards

No Quran text, diacritics, assessment scores, entitlement rules, API contracts or authorization rules were changed. Automated wording checks remain distinct from teacher Tajweed review. Missing word tones remain unchecked, and repeated word evidence is preserved when weak areas are grouped by ayah.

The Quran reader safeguard also updates the shared layout helper only for student phone readers, so it does not reassert `nowrap`. It allows whole words to continue on another visual row at narrow widths, retaining RTL order, typeface and word interactions. It loads after the shared practice styles. Physical-device rendering still requires verification.

The learner translation helper accepts both a Vue composer and an application i18n instance. Student Arabic labels, status text and navigation were corrected without modifying Quran content.

## Three-section Progress update

The student Progress view now exposes only Recitation, Notes and Assignments. Tabs support keyboard navigation and link directly to the selected section. Older Overview and Memorisation links resolve to the relevant remaining section. Recitation keeps revision suggestions and weak-passage guidance in a disclosure. The assignment summary keeps its date scope and opens the full Homework view. The Homework grid uses the available width even when revision guidance is present, and assignment text has a readable column. Teacher notes, class relationships and AI recitation results use spaced rows and shared teacher surfaces. Individual-account Progress remains separate.

The new read-only `tests/js/student-progress-three-sections.cjs` covers the three sections, one visible panel at a time, light/dark, English/Arabic, eight viewport widths, keyboard and URL behavior, revision suggestions, an incomplete recitation result, populated teacher notes, and desktop Homework column widths. Screenshots and results are in `scratch/student-redesign/three-sections/`.

## Student usability refinement

The selected Progress tab and message thread now have distinct visual states. The learning plan separates its goal, metrics, progress and milestones, and avoids empty separators in milestone descriptions. The conversation layout keeps the composer in view and uses the same 768px breakpoint as the message interaction logic; a previously hidden tablet conversation is now accessible. Homework search and filters share a compact row.

The responsive regression covers all five student pages across eight viewport widths, English and Arabic, and light and dark themes. It passed 160 cases and 625 checks, including opening and composing at tablet and desktop widths; the state suite passed 304 checks. The focused Progress suite passed 505 checks. The production build and theme and import checks also passed. Evidence is in `verified/`, `states/`, and the `ux-*.log` files under `scratch/student-redesign/`.

## Verification and evidence

Browser evidence is local and gitignored under `scratch/student-redesign/`. The tests use demo accounts and browser-only edge-case fixtures. They do not send messages, submit learning evidence, change account details or make payments. Locale writes are intercepted.

The responsive matrices use 320, 375, 390, 430, 768, 1024, 1440 and 1920px, English/Arabic and light/dark modes. The design-parity test compares teacher and student geometry and computed styles, rather than comparing different account content as identical images.

| Check | Evidence |
| --- | --- |
| Teacher/student design parity | `teacher-parity/report.json` — shell, sidebar, active navigation, greeting, typography, pane surfaces and assignment layouts |
| Student responsive behavior | `verified/report.json` — all five main pages, search/filter interaction, empty/error/retry and keyboard-sized message composer |
| Assignment/result/account states | `states/report.json` — statuses, long content, plan states, dialogs, focus/Escape, result legend, disabled/dirty forms and account confirmation |
| Practice screens | `practice/report.json` — workspace, setup, techniques, saved tools, shortcuts and search |
| Other roles | `roles/report.json` — teacher and parent shell isolation and overflow |
| Student integration | `integration-tests.log` — workflow, authorization, AI feedback, progress, activity and notifications |
| Build and static checks | Build, imports, theme and Quran integrity logs in the evidence directory |

Earlier production-build verification (before the three-section update):

| Gate | Result |
| --- | --- |
| Production build, imports, theme and Blade cache | Passed |
| Quran content integrity | Passed |
| Student responsive matrix | 160 cases, 605 checks; no errors or failures |
| Assignment, result, Home and account states | 304 checks; no errors |
| Teacher design comparisons | 34 cases; no errors or differences in the compared styles/geometry |
| Student practice matrix | 192 cases; no errors, overflow or out-of-viewport Quran words |
| Teacher and parent regression matrix | 32 cases; no errors |
| Integration tests | 36 passed, 492 assertions |
| Full frontend suite | 330/366 passed; all 36 failing files also fail on baseline |

All 418 browser matrix cases passed. The state checks also cover due-work, unread-feedback and empty Home views, a single Homework page heading, search/filter alignment, the Messages toolbar, and profile close/focus behavior. Aggregate results are in `final-summary.json`.

After the three-section update, the production build, imports, theme and Quran integrity checks passed. The focused Progress matrix passed 505 checks; the student responsive matrix passed 160 cases and 605 checks; the state checks passed 304 checks; teacher and parent isolation passed 32 cases; and integration tests passed 36 tests with 492 assertions. The full frontend suite again passed 330 of 366 test files, with the same 36 failures as the untouched baseline. Evidence is in the `three-sections/` directory and `*-three-sections*.log` files.

Reproduction:

```sh
npm run build
npm run lint:imports
npm run test:theme
npm run test:quran-integrity
npm run test:mutqin
node tests/js/student-teacher-design-parity.cjs
node tests/js/student-ui-responsive.cjs
node tests/js/student-ui-states.cjs
node tests/js/student-progress-three-sections.cjs
node tests/js/student-practice-responsive.cjs
node tests/js/student-role-isolation.cjs
php artisan test --filter='StudentTeacherParent|StudentActivity|StudentAiFeedback|StudentProgressSnapshot|StudentNotifications|StudentLessonManagementWorkflow|LearnerResourceAuthorization|StudentLearnerPerformance|StudentHifzProgress'
```

The AI feedback integration fixture has an active Premium entitlement, which is required by the weak-area feature it tests. Application entitlement behavior is unchanged. Selector guards were updated to recognize the shared design opt-in while continuing to verify mobile viewport grouping.

## Screenshots

| View | Teacher reference | Student result |
| --- | --- | --- |
| Home desktop | [Teacher](../scratch/student-redesign/teacher-parity/teacher-1440-light-en.png) | [Student](../scratch/student-redesign/teacher-parity/student-1440-light-en.png) |
| Home mobile | [Teacher](../scratch/student-redesign/teacher-parity/teacher-390-light-en.png) | [Student](../scratch/student-redesign/teacher-parity/student-390-light-en.png) |
| Assignments desktop | [Teacher](../scratch/student-redesign/teacher-parity/teacher-assignments-1440.png) | [Student](../scratch/student-redesign/teacher-parity/student-assignments-1440.png) |
| Assignments mobile | [Teacher](../scratch/student-redesign/teacher-parity/teacher-assignments-390.png) | [Student](../scratch/student-redesign/teacher-parity/student-assignments-390.png) |
| Homework after Progress update | — | [Student](../scratch/student-redesign/three-sections/assignments-1440.png) |

Original student screenshots remain in [before](../scratch/student-redesign/before/). Additional final screenshots are in [verified](../scratch/student-redesign/verified/), [states](../scratch/student-redesign/states/) and [practice](../scratch/student-redesign/practice/).

## Release limits

The final frontend run has 36 failing test files, all of which also fail in the untouched checkout; the individual baseline results are in `baseline-results.json` and `baseline-comparison.json`. No additional failing test files were introduced. The full suite must not be described as clean. The requested conditional commit remains deferred while that release gate is unresolved.

Chromium viewport tests do not replace physical iOS/Android, real software-keyboard, screen-reader or live microphone/provider checks. No live speech-recognition accuracy claim follows from UI fixtures. The existing local webpack watcher was paused during production builds and visual verification to prevent concurrent asset writes and has been resumed. Original generated-asset backups are retained under `scratch/student-redesign/original-assets/`.
