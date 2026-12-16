# Mutqin 2.0 private beta — readiness

**Decision: GO, with the browser items below still manual**

Date: 16 December 2026. Scope: 14-day teacher-only private beta, up to 50 teachers. This audit used the in-memory PHPUnit database and a throwaway SQLite file at `/tmp/mutqin-beta-audit.sqlite`. Production data was not used.

## What changed after the audit

The P1 homework loop is closed on the beta host. A teacher records the student's submission with `POST /api/teacher/assignment-recipients/{recipient}/submission`. That sets awaiting confirmation and does not mark the homework complete. Approval still returns `422` when nothing has been submitted. The student complete and approve calls stay `403`. Learner and parent routes stay blocked.

The stored teacher cap now rejects another registration. Extra words are left out of the wording-match denominator. The feedback modal import retries a failed chunk. On a 390×844 check, the getting-started card sits above the bottom nav, Skip closes the tour, and Students opens. An overdue Hifz assignment shows Record submission and hides Mark complete until it is handed in.

WebKit was not re-run after the asset rebuild. Firefox font failures stay an environment note.

## What passed

- Teacher registration, login, logout, password reset, and the email-verification gate when that flag is on.
- Teacher workspace isolation between two teachers for students, classes, assignments, plans, attendance, messages, and instruction audio.
- Sample students stay in the owning classroom. Real CSV import stays locked.
- Nazra, Hifz, Tajweed, and Revision creation rules, including audio required for Hifz and Tajweed.
- On the beta host, a teacher can record a Nazra submission without audio and a Tajweed submission with a recording, then approve it. A second record does not add another submission. A PHP upload is rejected. Another teacher receives `404`.
- Correction, resubmit, teacher approval, reopen, deadline edit before the student starts, and group assignment. The student path was executed with the beta flag turned off, after the beta host had already refused the student call.
- Overdue homework appears in Needs Attention. One-student overview stayed under 180 queries.
- Beta feedback API accepts a valid report, rejects forged status fields, and rate-limits.
- CSRF on `POST /sign-out` returns `419` outside the test runner.
- Completed-homework detail in the Vue sources is read-only, and teacher notes are rendered as text.
- Teacher recitation assessment is separate from the AI wording-match score. The score is not presented as Tajweed.

## What was not executed

- A controlled load test of 50 concurrent teachers. No staging environment was available.
- The full historical PHPUnit suite. The beta suites and the new release-gate file were executed.
- Live Speechmatics calls. Recitation checks used existing local fixtures.
- A granted microphone permission, session-expiry wall clock, and page-flicker timing.
- Firefox and WebKit at every viewport. Chromium covered the seven requested viewports until the messages view navigated away mid-check. Completed sweeps recorded no horizontal overflow.

## Tests added

- `tests/Feature/BetaReleaseRegressionTest.php`
- `tests/js/teacher-done-modal-readonly.test.mjs`
- `tests/js/beta-release-browser-audit.cjs`

Pest was not added. This repository standardises on PHPUnit. Playwright was already installed.

Details: [TEST_RESULTS.md](TEST_RESULTS.md), [BUG_REPORT.md](BUG_REPORT.md), [MANUAL_TESTS.md](MANUAL_TESTS.md).
