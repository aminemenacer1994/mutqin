# MUTQIN 2.0 — Security and role authorisation audit

**Date:** 2026-12-23 (RBAC audit pass) · prior: 2026-11-30  
**Scope:** Teacher, student (connected), and parent platforms; guardian invitations; audio and PDF reports; feature flags; platform (role) switching.

## Executive summary

Server-side authorisation is **centralised** on relationship authorizers (`StudentAccessAuthorizer`, `ParentAccessAuthorizer`), Laravel policies for institution/import objects, and a consistent **404-for-unauthorised** pattern on student-scoped teacher and parent APIs (avoids account enumeration). Platform switching (`PlatformContextResolver`) only changes navigation context; **APIs still enforce account roles and relationship grants**.

`tests/Feature/EcosystemRoleAuthorizationTest.php` is the cross-role regression matrix (extended Dec 2026 with homework review, 401, individual, and parent messaging cases). Existing suites cover most sensitive paths (see test map below).

**Fixes in this pass (server-side only, no UI change):**
- `EnsureLearnerTeacherSectionEnabled` returns **401** for unauthenticated callers (was 404).
- Teacher homework review endpoints call `TeacherAssignmentService::abortUnlessTeacherManagesRecipient()` **before** request validation so cross-teacher probes get **404**, not **422** field errors.
- Parent child `progress` works when `MUTQIN_PARENT_FEATURES_ENABLED` is on and teacher features are off (`ComparableWordingAttemptQuery` no longer loads the full learner circle / learning plans).

Remaining risks are operational (feature flags, subscription bypass env) and planned product work (invitation-only public teacher registration).

---

## Authorisation model (verified)

| Actor | Grant mechanism | Never sufficient alone |
|--------|-----------------|----------------------|
| Teacher → student | Approved shared `learning_group` + student analytics consent + same active `organisation_id` | Org membership, shared org id on user row |
| Parent → child | Approved `parent_student_links` + optional permission flags | Student org, teacher group |
| Learner | `auth:sanctum` user id only (ignores forged `user_id` query/body) | Client-supplied owner ids |
| Institution staff | `OrganisationMembership` approved teacher + `OrganisationInstitutionAccess` | — |

Audio streams and report downloads resolve ownership in services (`*AudioService::stream`, `StudentProgressReportService::presentForParent`, `ParentLearningReportReader::show`) — not predictable public URLs.

---

## Route and middleware audit

| Surface | Middleware / gate | Student-scoped checks |
|---------|-------------------|------------------------|
| `/api/teacher/*` | `teacher.features`, `verified`, `auth:sanctum` | Services call `StudentAccessAuthorizer` → 404 |
| `/api/parent/*` | `parent.features` | `ParentAccessAuthorizer` on `{student}` routes |
| `/api/me/*` (class network) | `learner.teacher.section`, `learner.learning.network` | Policies + owner id |
| Teacher institution invites | `teacher.features` + `assertInstitutionAdmin` | Org id match on revoke |
| Platform switch `POST` | `auth` + `PlatformContextResolver::userCanUsePlatform` | 403 if role missing |
| Guardian teacher APIs | `TeacherGuardianController` + `ParentInvitationService` | Teacher must `allows()` student |

Teacher HTML routes return **404** when `MUTQIN_TEACHER_FEATURES_ENABLED` is false (`TeacherFeaturesTest`), not empty shells that leak UI state.

---

## Guardian invitations (verified)

| Control | Implementation | Tests |
|---------|----------------|-------|
| Token storage | SHA-256 hash only | `ParentInvitationTest` |
| Pre-accept leakage | Invite page omits student name; wrong account cannot accept | `ParentInvitationTest` |
| Expiry / resend / revoke | Status machine + new token on resend | `ParentInvitationTest` |
| Duplicate pending | Validation on email | `ParentInvitationTest` |
| Post-revoke access | `ParentAccessAuthorizer` false; APIs 404 | `ParentInvitationTest`, `EcosystemRoleAuthorizationTest` |

---

## Audio and reports (verified)

- Recitation / coaching / segment / assignment message audio: role + relationship checks before stream (`TeacherRecitationPlaybackTest`, `FeedbackHomeworkEcosystemTest`, `MushafAnnotationMarkingTest`).
- Parent PDF reports: approved link + permissions; teacher-approved progress reports require `shared_with_parents` (`StudentProgressReportTest`, `ParentLearningReportTest`).
- Revoked guardians lose download access immediately (`EcosystemRoleAuthorizationTest`).

---

## Private beta and separation (partial)

| Item | Status |
|------|--------|
| Teacher/parent APIs hidden when flags off | **Pass** — `TeacherFeaturesTest`, `ParentPlatformTest`, `EcosystemRoleAuthorizationTest` |
| Open registration with teacher role when flag on | **By design** today — not invitation-only globally |
| Institution **staff** invites | **Pass** — admin-only (`OrganisationInstitutionAdminTest`) |
| Preview sandbox vs production users | **Pass** — `LandingPreviewSandboxTest`, session owner binding |
| Demo learner isolation | **Pass** — `LearnerResourceAuthorizationTest` |
| Production `MUTQIN_UNRESTRICTED_SUBSCRIPTION` | **Unresolved ops** — must be `false` in prod (`mutqin-2.0-audit.md` P0) |

**Gap (product):** spec calls for **invitation-only teacher registration** for private beta; public registration still allows `account_role=teacher` when teacher features are enabled. Mitigation today: keep teacher features disabled in production until invite flow ships.

---

## Role switching (verified)

- Session stores `mutqin_active_platform`; invalid or unavailable platform values are ignored on read.
- Switch endpoint returns **403** without `isTeacher()` / `isParent()` (`EcosystemRoleAuthorizationTest`).
- Dual-role users: teacher API and parent API scopes are **independent** (parent link does not grant teacher roster access) — `EcosystemRoleAuthorizationTest`.

---

## Test map (representative)

```bash
php artisan test tests/Feature/EcosystemRoleAuthorizationTest.php
php artisan test --filter='LearnerResourceAuthorization|ParentInvitation|TeacherDashboard|TeacherRecitationPlayback|StudentProgressReport|ParentPlatform|TeacherFeatures|OrganisationInstitutionAdmin|Mutqin20AuditFixes'
```

| Requirement | Primary tests |
|-------------|----------------|
| Learner IDOR / forged `user_id` | `LearnerResourceAuthorizationTest` |
| Teacher cross-class / consent | `TeacherDashboardTest`, `PersonalisedLearningTest` |
| Parent permissions / messages | `ParentCommunicationTest`, `ParentChildLearningTest` |
| Guardian lifecycle | `ParentInvitationTest` |
| Audio authorisation | `TeacherRecitationPlaybackTest`, `FeedbackHomeworkEcosystemTest` |
| Institution boundaries | `OrganisationInstitutionAdminTest`, `StudentImportTest` |
| Cross-role matrix | `EcosystemRoleAuthorizationTest` |

---

## Unresolved security risks

1. **Invitation-only teacher registration** — not enforced on `/register`; rely on feature flag + ops until implemented.
2. **`MUTQIN_UNRESTRICTED_SUBSCRIPTION=true`** — bypasses billing entitlements; production must set `false`.
3. **Anchor student emails** (`teacher_anchor_student_emails`) — config bypass for demo QA; must stay empty outside controlled environments.
4. **New endpoints** — any future `{student}` or `{report}` route must use authorizers or 404 pattern (backlog item in `mutqin-2.0-audit.md`).

---

## Completion checklist (spec)

- [x] Teachers limited to consented class rosters
- [x] Students limited to own learning records (server owner binding)
- [x] Parents limited to approved links + permissions
- [x] Institution staff scoped to active organisation
- [x] Role switching does not bypass API authorisation
- [x] Guardian invitation lifecycle secured
- [x] Audio and PDF downloads authorisation-tested
- [x] Feature flags block direct URL/API access
- [x] Negative and positive authorisation tests (distributed + `EcosystemRoleAuthorizationTest`)
- [ ] Invitation-only public teacher registration (planned; unresolved)