# Teacher platform — teacher-only private beta audit

Living checklist against the teacher-only private beta brief. **Access control** is gated by `MUTQIN_TEACHER_BETA_ENABLED` on the beta host (`beta.mutqin.ai`); production `mutqin.ai` is unchanged when the flag is on elsewhere.

## Beta entry and isolation

| Requirement | Status | Notes |
| --- | --- | --- |
| Invitation-only teacher access | **Done** | `TeacherBetaInvitationService`, `mutqin:invite-teacher`, `EnsureTeacherBetaAccess` |
| Close public registration / demo login | **Done** | `TeacherBeta::isClosedPath`, `RegisterController`, `DemoLoginController` |
| Block learner, parent, institution, non-beta admin surfaces | **Done** | `TeacherBeta::isBlockedPlatform`; covered in `TeacherBetaAccessTest` |
| Teacher workspace only after login | **Done** | `AuthRedirect`, onboarding → `/teacher` |
| Cross-teacher student isolation | **Done** | `StudentAccessAuthorizer` + feature test |

Config reference: `config/mutqin.php` → `teacher_beta`.

## Teacher workspace features (preserve function)

| Area | Status | Beta notes |
| --- | --- | --- |
| Dashboard / overview | **Operational** | KPIs, attention list, quick actions |
| Student roster, filters, archive | **Operational** | Teacher-managed enrolment via import / onboarding names |
| Bulk import (CSV, paste, wizard) | **Operational** | Creates internal student users with random passwords; **no credentials surfaced**; onboarding copy states no invitations |
| Classes / groups | **Operational** | Create/rename in Settings → Classes |
| Assignments / homework desk | **Operational** | Create, assign, review without learner sign-in |
| Learning plans | **Operational** | Plans hub + per-student composer |
| Attendance | **Operational** | Register grid, lesson context |
| Performance / analytics / reports | **Operational** | Profile tabs, PDF reports, certificates where implemented |
| Mushaf mistake marking & progressive hiding | **Operational** | Teacher assignment + playback flows |
| Smart revision & AI Recite (teacher review) | **Operational** | Same APIs; subject to org AI limits |
| Notes & feedback | **Operational** | Private notes, task feedback |
| Payment status | **N/A on beta** | `MUTQIN_TEACHER_BETA_BILLING_DISABLED=true`; checkout blocked server-side |

## Invitations and accounts (must not ship on beta)

| Requirement | Status | Notes |
| --- | --- | --- |
| No student self-registration on beta | **Done** | Student routes 404 under enforcement |
| Do not auto-generate shareable student logins | **Mostly** | Import sets internal password only; no invite email |
| Disable student class invite codes | **Done** | API 404 via `TeacherBeta::allowsLearnerInvitations`; Settings class dialog hides invite block when `teacher_beta` |
| Disable parent / guardian invitations | **Done (API)** | `MUTQIN_PARENT_FEATURES_ENABLED=false` → `ParentFeatures::abortUnlessEnabled` on guardian API; **UI** hides guardians + parent message tab when `teacher_beta` |
| Disable institution “connections” for teachers | **Done (UI)** | Settings hides Connections tab when `teacher_beta`; institution API routes blocked on beta |
| Teacher-to-teacher institution invites | **Blocked** | Institution platform paths 404 on beta |

## Frontend `teacher_beta` flag

Passed from `DashboardController` → `TeacherDashboard.vue` → shell children.

| Surface | Gated? |
| --- | --- |
| Private Beta badge / feedback entry | Yes |
| Hero “connect school” CTA | Hidden |
| Settings → Connections | Tab removed |
| Settings → class invite code | Hidden |
| Student profile → guardians | Hidden |
| Student profile → parent messages tab | Hidden |
| `memorisation_url` / open in learner app | Nulled in auth payload |

**Still using full nav on beta:** Messages desk (teacher↔student threads), Plans, Attendance — all valid for teacher-recorded work.

## Private beta management (product brief)

| Requirement | Status | Notes |
| --- | --- | --- |
| Max 50 invited teachers | **Done** | `MUTQIN_TEACHER_BETA_MAX_TEACHERS`, enforced in `TeacherBetaInvitationService` |
| 5 AI Recite attempts / teacher / day | **Done** | `MUTQIN_TEACHER_BETA_AI_RECITE_DAILY_LIMIT`; server-side via `UserAiReciteUsageService` |
| Show remaining daily AI attempts | **Done** | Teacher dashboard hero (`auth.ai_recite_usage`) |
| Disable billing on beta | **Done** | `MUTQIN_TEACHER_BETA_BILLING_DISABLED`; checkout 404; complimentary entitlements |
| Beta start / end dates | **Done** | `MUTQIN_TEACHER_BETA_STARTS_AT` / `ENDS_AT`; blocks access after end |
| Admin invite / suspend / revoke / extend | **Done** | `/admin/teacher-beta`, `api/admin/teacher-beta/*`, CLI unchanged |
| Self-serve registration | **Done** | Guests hit `/` → `/register`; personalised invite tokens removed |
| Feedback & usage monitoring | **Partial** | Existing teacher feedback modal + admin list shows onboarding + AI counts |

## Private beta 2.0 setup (2026-12-08)

| Requirement | Status | Notes |
| --- | --- | --- |
| Three-step beta onboarding (teaching profile, subjects, classroom) | **Done** | `teacher/beta-onboarding.blade.php`. Production teacher onboarding is unchanged. |
| Getting-started checklist | **Done** | Computed from students, assignments, assessments, AI usage, and feedback. Dismiss and edit preferences from the teacher workspace. |
| Demo classroom | **Done** | Five fictional students, four sample assignments, one plan. Removable without touching other students. Real imports stay off until an admin enables them. |
| Phased groups | **Done** | Week 1–4 date windows with a 50-teacher cap each, editable in admin. |
| Admin settings | **Done** | Max teachers, AI daily limit, open/closed, real-student import flag, bulk invite, resend. |
| Beta ended screen | **Done** | `/beta/ended` when a participant's access has finished. No charge and no subscription enrolment. |

## Known gaps / follow-up

1. **Messages desk** — Parent tab hidden when `teacher_beta`; guardian message APIs require `ParentFeatures` (404 when off).
2. **Import email requirement** — Full CSV import still requires email per row; name-only path is onboarding paste. Consider synthetic emails for beta if brief requires email-free roster.
3. **“Open in Memorisation”** links — Auth payload nulls URL; dashboard no longer falls back to `/memorisation` on beta; hiding preview links omitted when base URL absent.
4. **CRUD / validation bugs** — No single tracker; file issues per workflow (import, attendance, assignment save) as QA finds them.
5. **Unfinished features** — Do not expose via nav or empty states pretending success; treat as separate product audit.

## Tests

```bash
php artisan test --filter=TeacherBeta
```

## E2E audit (2026-12-03)

| Area | Result |
| --- | --- |
| Authentication & invitation gate | **Pass** — 16 `TeacherBeta*` feature tests |
| Security / isolation / role block | **Pass** — cross-teacher 404, platform 404, revoked/suspended/expired |
| Parent / learner exposure | **Pass** (post-fix) — guardian APIs 404 without parent features; UI parent tab gated |
| Beta SEO | **Pass** (post-fix) — `robots.txt` is `Disallow: /` on beta host |
| Deployment config | **Manual** — confirm separate DB, `APP_URL`, env checklist in `config/mutqin.php` |
| UI/UX responsive | **Not automated here** — see `TEACHER_OVERHAUL.md` |
| Full teacher CRUD smoke | **Partial** — import suite (22 tests) green; no single E2E browser run |

**Deployment readiness:** **Conditional go** once beta Laravel Cloud env uses an isolated database, `MUTQIN_TEACHER_BETA_ENABLED=true`, `MUTQIN_PARENT_FEATURES_ENABLED=false`, and operators verify backups/logging in production dashboard.

**Laravel Cloud (Option B):** Attach custom domain `beta.mutqin.ai`, set env per `docs/TEACHER_BETA_DEPLOYMENT.md`, run `php artisan mutqin:verify-teacher-beta-deploy`. Do not browse the default `*.laravel.cloud` URL for beta QA unless you also set `MUTQIN_TEACHER_BETA_HOST` to that hostname.

## Related docs

- `TEACHER_OVERHAUL.md` — responsiveness (separate initiative)
- `docs/mutqin-2.0-security-role-authorization.md` — historical gap note on registration (superseded by beta flag on beta host)