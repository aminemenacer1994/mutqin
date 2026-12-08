# Teacher beta on `beta.mutqin.ai` (Laravel Cloud)

Separate Laravel Cloud **application** and **MySQL database** from production `mutqin.ai`. Do not reuse the production database.

## 1. Domain (Option B)

1. In the beta environment diagram, **Add domain** → `beta.mutqin.ai`.
2. Add the DNS records Laravel Cloud shows (usually CNAME or A) at your registrar.
3. Wait until the domain shows **Active** (not Pending).
4. Use **`https://beta.mutqin.ai`** in the browser. While `MUTQIN_TEACHER_BETA_ENABLED=true`, the `*.laravel.cloud` hostname redirects there so the public marketing page is not shown.

## 2. Environment variables (override injected values)

Set these on the **beta** app only, then **Deploy** (config is cached at deploy):

| Variable | Value |
| --- | --- |
| `APP_URL` | `https://beta.mutqin.ai` |
| `MUTQIN_MARKETING_HOST` | `beta.mutqin.ai` |
| `MUTQIN_APP_HOST` | `beta.mutqin.ai` |
| `SANCTUM_STATEFUL_DOMAINS` | `beta.mutqin.ai` |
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

**Runtime:** Node **22** (Settings → General → Runtime). Build commands:

```bash
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

npm ci --audit false
npm run build
```

**Deploy command** (optional):

```bash
php artisan migrate --force
```

## 3. Verify after deploy

```bash
php artisan mutqin:verify-teacher-beta-deploy
```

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