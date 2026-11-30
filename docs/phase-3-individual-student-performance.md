# Phase 3 — Individual student performance

## Delivery summary

Student **Progress → Overview** includes a personal performance panel backed by `StudentPerformanceEngine`, with week/month/**custom** period pickers, period-over-period comparison, Sabaq/Sabqi/Manzil track completion, homework and attendance, assisted vs independent AI checks, assessment provenance (AI wording vs teacher-verified Tajweed), coaching/progressive-hiding notes, **current learning targets**, **areas needing more practice**, recurring/corrected mistakes (Memorisation tab), expandable metric definitions, and quick practice actions. Data is scoped to the signed-in student and authorised teachers only — no class rank or fabricated scores.

## Metric definitions (authoritative)

See `App\Services\Performance\StudentPerformanceMetricCatalog::definitions()` and the `metric_definitions` / `provenance` keys on `GET /api/dashboard/progress`.

| Key | Meaning |
| --- | --- |
| `ai_word_match` | Average wording-match % from valid, deduplicated AI Recite checks (not Tajweed). |
| `teacher_verified` assessments | `TeacherRecitationAssessment` Tajweed scores only. |
| `homework_completion` | Due tasks completed in window. |
| `revision_consistency` | Revision due vs done (`HomeworkLessonMonitor`). |
| `attendance` | `(present + late) / total` marked lessons. |
| `sabaq` / `sabqi` / `manzil` | Teacher-assigned Hifz tasks completed in window. |
| `recurring_mistake_reduction` | Teacher coaching marks with ≥2 occurrences. |
| `progressive_mushaf_hiding` | Assignments with progressive hiding enabled. |

No composite “class rank” or invented scores.

## Tests

```bash
php artisan test --compact tests/Feature/StudentLearnerPerformanceTest.php tests/Feature/StudentProgressSnapshotTest.php tests/Feature/StudentPerformanceEngineTest.php
node tests/js/phase3-student-learner-performance.test.mjs
node tests/js/phase6-student-progress.test.mjs
```

**Results (re-run after custom/targets UI):**

```bash
php artisan test --compact tests/Feature/StudentLearnerPerformanceTest.php tests/Feature/StudentProgressSnapshotTest.php tests/Feature/StudentPerformanceEngineTest.php
node tests/js/phase3-student-learner-performance.test.mjs
node tests/js/phase6-student-progress.test.mjs
node tests/js/student-progress-view.test.mjs
```

**Results (2026-11-29, post custom/targets UI):** PHP **6 passed** (66 assertions); JS phase3, phase6, and student-progress-view **passed**.

## Screenshots

Re-run authenticated browser capture after `npm run build` for updated Progress overview:

- `tests/js/screenshots/student-overhaul/after/student-progress-390-light.png`
- `tests/js/screenshots/student-overhaul/after/student-progress-390-dark.png`
- `tests/js/screenshots/student-overhaul/after/student-progress-1440-light.png`

Runner: `node tests/js/student-overhaul-browser.cjs` (isolated QA server).

## Changed files (Phase 3)

- `app/Services/Performance/StudentLearnerPerformanceService.php` (new)
- `app/Services/Teacher/StudentHifzProgressService.php`
- `app/Http/Controllers/Api/DashboardController.php`
- `resources/js/scripts/dashboard/studentLearnerPerformanceView.js`
- `resources/js/scripts/dashboard/studentDashboardNavigation.js` (custom `window` + `from`/`to` URLs)
- `resources/js/views/Dashboard.vue`
- `resources/js/views/Dashboard.student.css`
- `resources/js/scripts/api/learning.js`
- `resources/js/locales/en.json`
- `tests/Feature/StudentLearnerPerformanceTest.php` (new)
- `tests/js/phase3-student-learner-performance.test.mjs` (new)
- `tests/js/phase6-student-progress.test.mjs`