# Mutqin native widgets API (v1)

Desktop and mobile home-screen widgets use a **versioned, privacy-safe** JSON API. The web PWA and existing dashboard APIs are unchanged.

## Base URL

All routes live under the existing Laravel API host:

- Prefix: `/api/v1/widgets`
- Auth: Laravel Sanctum (`Authorization: Bearer <token>` for widgets; session cookie for enrollment)
- Email verification: required (same as other learning APIs)

## Feature flag

- Config: `config/widgets.php`
- Env: `MUTQIN_WIDGETS_ENABLED` (default `true` in config file; set explicitly in production if you want a staged rollout)

When disabled, widget routes return **404** (no feature leakage).

## Device enrollment (account session)

Register each physical widget installation once from the signed-in app (cookie session or full Sanctum token — **not** a widget-scoped token).

### `POST /api/v1/widgets/devices`

```json
{
  "device_uuid": "550e8400-e29b-41d4-a716-446655440000",
  "platform": "ios",
  "label": "iPhone home screen"
}
```

Platforms: `ios`, `android`, `macos`, `windows`, `other`.

Response (`201`):

- `plain_text_token` — store in the platform keychain; shown **once**
- `device` — metadata (no secret)
- `abilities` — `["widget:read"]`

Limits: `MUTQIN_WIDGET_MAX_DEVICES` (default 8), token lifetime `MUTQIN_WIDGET_TOKEN_EXPIRY_DAYS` (default 180).

### `GET /api/v1/widgets/devices`

Lists active (non-revoked) devices for the signed-in user.

### `DELETE /api/v1/widgets/devices/{device_uuid}`

Revokes the device, deletes the linked Sanctum token, and invalidates widget refresh on that installation.

## Snapshot (widget bearer token)

### `GET /api/v1/widgets/snapshot`

Optional query:

- `?widgets=last_memorisation_session,smart_revision` — comma-separated subset
- `?learning_group_id=12` — scope **teacher** widgets to one class (defaults to all authorised students, or the teacher’s first class for attendance)
- `?student_id=42` — scope **parent** widgets to one linked child (family summary when omitted; must be an authorised link)

Response envelope:

| Field | Meaning |
|--------|---------|
| `api_version` | Contract version (`1`) |
| `snapshot_id` | Unique id for this payload |
| `generated_at` | ISO-8601 timestamp |
| `ttl_seconds` | Suggested client cache lifetime |
| `privacy` | Always `aggregate` for this API |
| `roles` | Learner / teacher / parent contexts the user may use |
| `widgets` | Map of widget key → payload |
| `sync` | Server time and suggested client stale window |
| `offline` | Honest capability flags (no simulated offline AI or Tajweed detection) |

### Widget keys

| Key | Audience | Notes |
|-----|----------|--------|
| `continue_learning` | All learners | Resume latest session: surah, ayah, page, learning mode |
| `todays_learning` | Students with teacher section | Assigned nazra/hifz/tajweed/sabaq/sabqi/manzil/revision with due + completion |
| `smart_revision` | All learners | SRS reminders, next-session suggestion, weak ayahs (no rankings) |
| `student_shortcuts` | All learners | Configurable Mushaf / hide / AI recite / listen-repeat deep links |
| `last_memorisation_session` | All learners | **Legacy** slim continue payload |
| `todays_assignments` | Students with teacher section | **Legacy** due-today slice of `todays_learning` |
| `teacher_daily_overview` | Teachers | Aggregate KPIs only (no student names) |
| `teacher_todays_teaching` | Teachers | Pending recitation reviews, overdue assignments, unread messages; primary review deep link |
| `teacher_attendance` | Teachers | Today’s register completion, unmarked students, register shortcut (`view=attendance`) |
| `teacher_students_needing_attention` | Teachers | Missed assignments, recurring weak spots, revision concerns from authorised records only |
| `parent_progress_summary` | Guardians | Family aggregates only (no child names) |
| `parent_children_overview` | Guardians | Weekly assignment completion, attendance signals, practice — `progress_completions.teacher_checked` vs `app_assisted` / `student_reported`; optional per-child slots use `child_index` only |
| `parent_todays_homework` | Guardians | Due today and overdue tasks; surah labels and status; no child names, teacher names, or feedback text |
| `parent_teacher_updates` | Guardians | Unread feedback, messages, and attendance alert **counts** only |
| `last_played_recitation` | All learners | Scores and passage; **no** recording URLs |

Each widget includes a validated `deep_link` into the web app (memorisation, dashboard, teacher or parent home).

## Security

- Widget tokens are scoped to `widget:read` and cannot enroll or revoke devices.
- Production snapshot calls **require** the widget bearer token (session cookie is allowed only in `local` / `testing`).
- Deep links are built server-side from an allow-listed route set (`config/widgets.php`).
- Responses use `Cache-Control: private` with `Vary: Authorization`.

## Caching

Server-side snapshot cache: `MUTQIN_WIDGET_CACHE_TTL` seconds (default 120). Clients should honour `generated_at` + `ttl_seconds` and backoff on errors.

## Settings UI (web)

Signed-in users manage widgets under **Settings → Widgets & shortcuts** on the learner and teacher dashboards (`WidgetsShortcutsSettings.vue`).

| Endpoint | Purpose |
|----------|---------|
| `GET /api/v1/widgets/catalog` | Role-filtered widget list + install guides |
| `GET /api/v1/widgets/preview` | Session-only snapshot preview with `client_hints` |
| `GET/PATCH /api/v1/widgets/preferences` | Offline cache, stale indicators, teacher-name privacy |
| `GET/POST/DELETE /api/v1/widgets/devices` | Enrol or revoke widget bearer tokens |

Logging out revokes all active widget devices for the account.

## Native client sources

Reference implementations live under `clients/`:

- `clients/ios` — SwiftUI WidgetKit + App Group snapshot store
- `clients/macos` — Native Mac app (`WKWebView` host) + WidgetKit extension for Notification Centre (`xcodegen` / `Mutqin.xcodeproj`)
- `clients/android` — Jetpack Glance + WorkManager refresh
- `clients/windows` — PWA widget provider + Adaptive Card templates

## Testing

```bash
php artisan test --filter=WidgetApiTest
php artisan test --filter=WidgetSettingsTest
node tests/js/widgets-shortcuts-settings.test.mjs
```

## iOS / Android integration checklist

1. After login in the host app, `POST /devices` with a stable `device_uuid` (Keychain / EncryptedSharedPreferences).
2. Persist `plain_text_token` securely; never log it.
3. Widget timeline / WorkManager calls `GET /snapshot` with `Authorization: Bearer …`.
4. On logout, call `DELETE /devices/{uuid}` or rely on server-side password reset (existing token wipe).
5. Open `deep_link` URLs in the app’s WebView or universal link handler.