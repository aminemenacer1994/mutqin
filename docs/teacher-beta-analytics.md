# Teacher beta analytics

Internal admin view: `/admin/teacher-beta` (`GET /api/admin/teacher-beta?from=YYYY-MM-DD&to=YYYY-MM-DD`). Access matches existing beta admin analytics. Dates are Europe/London calendar days.

## Definitions

| Metric | Counted as | Denominator / notes |
| --- | --- | --- |
| Invited | Program teachers created in the selected dates | Open teacher registration replaced invitation records |
| Registered | Invited teachers with a verified email | Invited |
| Activated | Invited teachers with at least one real student | Sample `@students.beta.mutqin.test` students do not count |
| Active this week | Meaningful teaching action in the rolling last 7 London days | Not page views or last login |
| 7/14-day retention | Meaningful action in the later window after the registration cohort week | Incomplete cohorts are flagged |
| Reviews | Reviewed assignment recipients in range | Demo homework excluded |
| AI usage / failures | Completed and failed assessments for program teachers and their real students | Demo students excluded |
| Estimated AI cost | `(completed + failed) × MUTQIN_TEACHER_BETA_AI_COST_PER_ASSESSMENT_USD` | Missing rate is unknown, not zero |

Demo/test teachers with demo Stripe markers are excluded.

## Events

Server events are listed in [product-events.md](product-events.md). Recording uses `recordQuietly` and never blocks the teacher action.

## Feedback

Teachers use Share feedback. Diagnostic context is stored only with consent. Student identifiers, recordings, recitation text, and credentials are stripped.
