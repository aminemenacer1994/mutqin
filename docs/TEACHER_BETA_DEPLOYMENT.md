# Teacher beta on `beta.mutqin.ai` (Laravel Cloud)

Separate Laravel Cloud **application** and **MySQL database** from production `mutqin.ai`. Do not reuse the production database.

## 1. Domain (Option B)

1. In the beta environment diagram, **Add domain** → `beta.mutqin.ai`.
2. Add the DNS records Laravel Cloud shows (usually CNAME or A) at your registrar.
3. Wait until the domain shows **Active** (not Pending).
4. Use **`https://beta.mutqin.ai`** in the browser. While `MUTQIN_TEACHER_BETA_ENABLED=true`, the `*.laravel.cloud` hostname redirects there so guests reach register/login, not the marketing homepage.

## 2. Environment variables (override injected values)

Set these on the **beta** app only, then **Deploy** (config is cached at deploy):

| Variable | Value |
| --- | --- |
| `APP_URL` | `https://beta.mutqin.ai` |
| `MUTQIN_MARKETING_HOST` | `beta.mutqin.ai` |
| `MUTQIN_APP_HOST` | `beta.mutqin.ai` |
| `SANCTUM_STATEFUL_DOMAINS` | `beta.mutqin.ai` |
| `SESSION_DRIVER` | `database` (or attached shared `redis`; never ephemeral `file`/`array`) |
| `SESSION_DOMAIN` | unset / `null` (host-only beta cookie) |
| `SESSION_PATH` | `/` |
| `SESSION_SECURE_COOKIE` | `true` |
| `SESSION_HTTP_ONLY` | `true` |
| `SESSION_SAME_SITE` | `lax` |
| `AUTH_GUARD` | `web` |
| `MUTQIN_TEACHER_BETA_ENABLED` | `true` |
| `MUTQIN_TEACHER_BETA_HOST` | `beta.mutqin.ai` |
| `MUTQIN_TEACHER_FEATURES_ENABLED` | `true` |
| `MUTQIN_PARENT_FEATURES_ENABLED` | `false` |
| `MUTQIN_TEACHER_BETA_BILLING_DISABLED` | `true` |
| `MUTQIN_ADMIN_EMAILS` | Operator mailboxes (comma-separated) |
| `MUTQIN_TEACHER_BETA_ADMIN_EMAILS` | Optional narrower admin list |
| `GOOGLE_REDIRECT_URI` | `https://beta.mutqin.ai/auth/google/callback` (if Google login is used) |
| `SHOW_DEMO_ACCOUNTS` | `false` (hide one-click demo on `/login`) |
| `GOOGLE_CLIENT_ID` / `GOOGLE_CLIENT_SECRET` | Optional; omit both to hide **Continue with Google** on `/login` |

Leave `MUTQIN_TEACHER_BETA_ENABLED=false` on **production** `mutqin.ai`.

**Runtime:** PHP **8.3 or later** and Node **22** (Settings → General → Runtime).
The locked backup and spreadsheet dependencies require PHP 8.3; PHP 8.2 fails
during Composer installation before the release can deploy. Build commands:

```bash
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

npm ci --audit false
npm run build
```

**Deploy command** (optional):

```bash
php artisan migrate --force
php artisan mutqin:seed-teacher-beta
```

Optional on beta only: set `MUTQIN_TEACHER_BETA_OPERATOR_PASSWORD` (8+ characters) before
`mutqin:seed-teacher-beta` so allowlisted operators (`MUTQIN_ADMIN_EMAILS` / optional
`MUTQIN_TEACHER_BETA_ADMIN_EMAILS`) are created or refreshed with that password and receive
the full private-beta demo classroom (10 sample students, homework, plans, attendance).
The password is never logged or printed.

## 3. Verify after deploy

```bash
php artisan mutqin:verify-teacher-beta-deploy
```

Check that the beta environment deploys `main` from the intended repository and
that the latest successful Cloud deployment contains the intended commit.
A GitHub push or passing local tests does not confirm deployment. If the public
login page still has the previous `mutqin-build` marker and `app.js?id=` hash,
inspect the Cloud build/deploy log before retrying; clearing browser storage
cannot replace an old release. GitHub Actions in this repository run tests and
do not deploy to Cloud.

Smoke as a guest on `https://beta.mutqin.ai`:

- `/` → register (not the marketing homepage)
- `/register` → teacher account form
- `/robots.txt` → `Disallow: /`

Optional capacity invite email (points teachers to `/register`):

```bash
php artisan mutqin:invite-teacher teacher@school.test --name="Teacher"
```

## 4. Production safety

Production stays public multi-role even if someone copies beta env vars, because enforcement requires the **request host** to equal `MUTQIN_TEACHER_BETA_HOST`.
## Authentication release verification

Deploy PHP and the rebuilt frontend together. Keep APP_KEY stable across releases
and instances, and use the same persistent session store on every instance. Changing
the key or session driver invalidates existing sessions. Avoid a production cookie
with the same name scoped to `.mutqin.ai`; beta should use a distinct SESSION_COOKIE
if production must share cookies across subdomains (changing the name logs users out once).

Run `php artisan config:cache` and `php artisan mutqin:verify-teacher-beta-deploy`
in the beta runtime after deployment. The verifier reads effective cached settings;
a local pass does not verify Cloud settings. Confirm the sessions table exists for
the database driver (normal migrations create it), or that the configured Redis
connection is available. Never include cookie values or APP_KEY in diagnostic output.

With an invited teacher, register/login, finish setup, refresh `/teacher`, open a
direct section URL, and inspect one successful `/api/teacher/overview?days=30`
request. Repeat without a Referer. A revoked account must remain denied and student
and parent routes must remain unavailable. Check the served build ID and manifest
against the release; no-store HTML alone cannot update an old deployed application.

## Missing Admin link or beta analytics 404

Beta uses its own database. A production admin account does not prove that the
same mailbox has admin access in beta. Both the navbar and `/admin/teacher-beta`
require the beta account's persisted admin flag, verified email, and membership
in `MUTQIN_ADMIN_EMAILS` and the optional `MUTQIN_TEACHER_BETA_ADMIN_EMAILS` subset.
The beta middleware checks these before the page controller runs.

Existing sessions for the primary operator (`menacer72@gmail.com`) can predate
owner provisioning at login. On beta, account synchronization now restores that
operator's missing admin flag only when the stored mailbox is already verified
and still authorized by both lists. It does not change passwords or grant other
teachers admin access. The navbar uses the same beta authorization policy.

Until that PHP change is deployed, signing out and signing back in runs the
existing owner provisioning step. If access remains blocked, inspect the beta
runtime's cached allowlists and account record through Laravel Cloud. A public
asset containing “Beta Analytics” confirms the label was deployed, but cannot
confirm the authenticated account's permissions or the deployed PHP revision.

The owner navbar on both hosts includes **Admin**. On `mutqin.ai`, that opens
the production admin console. **Beta Analytics** stays on `mutqin.ai` when both
apps share `MUTQIN_TEACHER_BETA_ANALYTICS_TOKEN`. Without that token, the
production link opens `https://beta.mutqin.ai/admin/teacher-beta`, because the
beta teacher data lives in the beta database.

### Read-only live account check

Run this in **Laravel Cloud → beta environment → Commands**, not a local terminal.
It reports only deployment and authorization booleans for the primary operator;
it does not update accounts, reset passwords, or print keys or session cookies.

```bash
php artisan tinker --execute='
$email = "menacer72@gmail.com";
$user = App\Models\User::query()->whereRaw("LOWER(email) = ?", [$email])->first();
dump([
    "app_url" => config("app.url"),
    "beta_enabled" => App\Support\TeacherBeta::enabled(),
    "owner_session_fix_present" => str_contains(file_get_contents(app_path("Services/Auth/TeacherBetaAccountService.php")), "SuperAdminProvisioner::EMAIL"),
    "account_exists" => $user !== null,
    "persisted_admin" => $user?->hasPersistedAdminRole() ?? false,
    "email_verified" => $user?->email_verified_at !== null,
    "global_allowlist_matches" => App\Support\AdminEmails::isAllowlisted($email),
    "beta_allowlists_match" => App\Support\TeacherBeta::emailIsAuthorisedAdministrator($email),
    "can_access_beta_admin" => $user !== null && App\Support\TeacherBeta::isBetaAdministrator($user),
]);'
```

Confirm `app_url` identifies beta before interpreting the result. A false
`owner_session_fix_present` means the session-repair change is absent from that
runtime; it is not a general commit identifier. If a list does not match, check
the beta environment's effective configuration. If the account or its verified
status is missing, investigate that account before granting access. Do not make
the Admin link public or bypass the server authorization checks.

If Composer fails with `MissingAppKeyException` at
`SeoLaunchPages::tutorialTryHref`, deploy the startup fix that avoids resolving
authentication before a request has a session. Do **not** regenerate an existing
runtime's `APP_KEY` to work around this build-time failure.
