<?php

namespace App\Console\Commands;

use App\Support\DatabaseDeploySafety;
use App\Support\ProductionDatabaseEnv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

class DeployPreflightCommand extends Command
{
    protected $signature = 'mutqin:deploy-preflight
                            {--require-backup : Fail unless MUTQIN_BACKUP_CONFIRMED=1 (use before destructive ops)}
                            {--json : Emit machine-readable JSON}';

    protected $description = 'Preflight checks before production migrate/deploy (pending migrations, demo flags, backup gate).';

    public function handle(): int
    {
        $checks = [];
        $failed = false;

        $env = (string) app()->environment();
        $checks[] = $this->check(
            'environment',
            true,
            "APP_ENV={$env}",
            DatabaseDeploySafety::isProtectedEnvironment($env)
                ? 'Production: only php artisan migrate --force (never migrate:fresh / db:wipe / seed).'
                : 'Non-production: migrate:fresh and seeders are allowed for local/test resets.'
        );

        $protected = DatabaseDeploySafety::isProtectedEnvironment($env);

        $dbDriver = strtolower(trim((string) env('DB_CONNECTION', config('database.default', 'sqlite'))));
        $dbOk = ! $protected || $dbDriver !== 'sqlite';
        $checks[] = $this->check(
            'database_driver',
            $dbOk,
            $dbDriver !== '' ? "DB_CONNECTION={$dbDriver}" : 'DB_CONNECTION is empty.',
            $dbOk
                ? null
                : 'Refusing deploy: production must use Laravel Cloud MySQL (DB_CONNECTION=mysql), not sqlite.'
        );
        if (! $dbOk) {
            $failed = true;
        }

        $dbHost = trim((string) config('database.connections.mysql.host', ''));
        $dbName = trim((string) config('database.connections.mysql.database', ''));
        $mysqlLinked = ! $protected || ! ProductionDatabaseEnv::usesDefaultLocalMysqlCredentials();
        $checks[] = $this->check(
            'database_mysql_secrets',
            $mysqlLinked,
            $dbDriver === 'mysql'
                ? ('DB_HOST='.$dbHost.'; DB_DATABASE='.$dbName)
                : 'Skipped (not mysql).',
            $mysqlLinked
                ? null
                : 'Refusing deploy: '.ProductionDatabaseEnv::cloudMysqlLinkMessage()
        );
        if (! $mysqlLinked) {
            $failed = true;
        }

        $databaseOperational = ! $protected || ($dbOk && $mysqlLinked);

        if ($databaseOperational) {
            $pending = $this->pendingMigrationFiles();
            $pendingCount = count($pending);
        } else {
            $pending = [];
            $pendingCount = 0;
        }
        $checks[] = $this->check(
            'pending_migrations',
            true,
            ! $databaseOperational
                ? 'Skipped (database not configured).'
                : ($pendingCount === 0
                    ? 'No pending migrations.'
                    : "{$pendingCount} pending migration(s): ".implode(', ', $pending)),
            $databaseOperational && $pendingCount > 0
                ? 'Review each migration for locks, backfills, and rollback limits before release.'
                : null
        );

        $demoEnabled = (bool) config('app.show_demo_accounts');
        $checks[] = $this->check(
            'demo_accounts',
            true,
            $demoEnabled ? 'SHOW_DEMO_ACCOUNTS is enabled.' : 'SHOW_DEMO_ACCOUNTS is disabled.',
            $demoEnabled
                ? ($protected
                    ? 'Demo login is visible on /login. Uses a reserved @mutqin.test mailbox only.'
                    : 'Demo login is visible on /login.')
                : 'Set SHOW_DEMO_ACCOUNTS=true to show one-click demo login after deploy.'
        );

        $debugOn = (bool) config('app.debug');
        $debugOk = ! $protected || ! $debugOn;
        $checks[] = $this->check(
            'app_debug',
            $debugOk,
            $debugOn ? 'APP_DEBUG=true' : 'APP_DEBUG=false',
            $debugOk
                ? null
                : 'Refusing deploy: APP_DEBUG must be false in production.'
        );
        if (! $debugOk) {
            $failed = true;
        }

        $capEnabled = (bool) config('services.speechmatics.usage_cap.enabled', false);
        $userMints = (int) config('services.speechmatics.usage_cap.daily_user_token_mints', 0);
        $globalMints = (int) config('services.speechmatics.usage_cap.daily_global_token_mints', 0);
        $checks[] = $this->check(
            'speechmatics_caps',
            true,
            $capEnabled
                ? "Usage cap on (user={$userMints}, global={$globalMints})."
                : 'SPEECHMATICS_USAGE_CAP_ENABLED is off.',
            $capEnabled
                ? null
                : 'Daily mint caps are unused while the switch is off. Per-minute rate limits still apply.'
        );

        $stripeSecret = trim((string) config('services.stripe.secret_key'));
        $webhookSecret = trim((string) config('services.stripe.webhook_secret'));
        $premiumMonthly = trim((string) (config('billing.plans.premium_monthly.price_id') ?? ''));
        $premiumYearly = trim((string) (config('billing.plans.premium_yearly.price_id') ?? ''));
        $premiumPlusMonthly = trim((string) (config('billing.plans.premium_plus_monthly.price_id') ?? ''));
        $premiumPlusYearly = trim((string) (config('billing.plans.premium_plus_yearly.price_id') ?? ''));
        $stripeLive = str_starts_with($stripeSecret, 'sk_live_');
        $catalogPricesOk = $premiumMonthly !== ''
            && $premiumYearly !== ''
            && $premiumPlusMonthly !== ''
            && $premiumPlusYearly !== '';
        $stripeOk = ! $protected || ($stripeSecret !== '' && $webhookSecret !== '' && $catalogPricesOk && $stripeLive);
        $checks[] = $this->check(
            'stripe_billing',
            $stripeOk,
            $stripeSecret === ''
                ? 'STRIPE_SECRET_KEY is empty.'
                : (! $stripeLive && $protected
                    ? 'STRIPE_SECRET_KEY is still test mode (sk_test_). Use Live keys from Stripe Dashboard.'
                    : ($webhookSecret === ''
                        ? 'STRIPE_WEBHOOK_SECRET is empty.'
                        : (! $catalogPricesOk
                            ? 'Stripe is set, but Premium / Premium Plus price ids are missing.'
                            : 'Stripe live secret, webhook, and catalogue price ids are set.'))),
            $stripeOk
                ? null
                : 'Refusing deploy: set sk_live_ STRIPE_SECRET_KEY, STRIPE_WEBHOOK_SECRET, and live STRIPE_PRICE_PREMIUM_* / STRIPE_PRICE_PREMIUM_PLUS_* ids from Live mode.'
        );
        if (! $stripeOk) {
            $failed = true;
        }

        $sandboxMisconfigured = (bool) config('services.stripe.billing_sandbox_checkout_misconfigured', false);
        $checks[] = $this->check(
            'billing_sandbox_checkout',
            ! $protected || ! $sandboxMisconfigured,
            $sandboxMisconfigured
                ? 'BILLING_SANDBOX_CHECKOUT=true without STRIPE_SANDBOX_SECRET_KEY (or enabled in production).'
                : 'Billing sandbox checkout is off or correctly configured.',
            $sandboxMisconfigured
                ? 'Refusing deploy: unset BILLING_SANDBOX_CHECKOUT on production or set STRIPE_SANDBOX_SECRET_KEY=sk_test_… for isolated local QA only.'
                : null
        );
        if ($sandboxMisconfigured && $protected) {
            $failed = true;
        }

        $lifetimeEnabled = (bool) config('billing.lifetime_billing_enabled');
        $checks[] = $this->check(
            'billing_lifetime_checkout',
            true,
            $lifetimeEnabled
                ? 'BILLING_LIFETIME_ENABLED=true (lifetime checkout visible).'
                : 'BILLING_LIFETIME_ENABLED=false (lifetime hidden on /pricing).',
            $lifetimeEnabled && $protected
                ? 'Production rollout keeps lifetime checkout off until product reopens it (see docs/billing-commercial-decisions.md B5).'
                : null
        );

        $unrestricted = (bool) config('mutqin.unrestricted_subscription');
        $unrestrictedOk = ! $protected || ! $unrestricted;
        $checks[] = $this->check(
            'unrestricted_subscription',
            $unrestrictedOk,
            $unrestricted
                ? 'MUTQIN_UNRESTRICTED_SUBSCRIPTION=true'
                : 'MUTQIN_UNRESTRICTED_SUBSCRIPTION=false',
            $unrestrictedOk
                ? null
                : 'Refusing deploy: unrestricted subscription bypasses paid gates — set MUTQIN_UNRESTRICTED_SUBSCRIPTION=false on Laravel Cloud.'
        );
        if (! $unrestrictedOk) {
            $failed = true;
        }

        $adminEmails = (array) config('mutqin.admin_emails', []);
        $adminOk = ! $protected || $adminEmails !== [];
        $checks[] = $this->check(
            'admin_emails',
            $adminOk,
            $adminEmails !== []
                ? 'MUTQIN_ADMIN_EMAILS has '.count($adminEmails).' allowlisted mailbox(es).'
                : 'MUTQIN_ADMIN_EMAILS is empty.',
            $adminOk
                ? null
                : 'Refusing deploy: set MUTQIN_ADMIN_EMAILS to comma-separated operator addresses.'
        );
        if (! $adminOk) {
            $failed = true;
        }

        $demoFailProduction = $protected && $demoEnabled;
        if ($demoFailProduction) {
            $failed = true;
        }
        if ($protected && $demoEnabled) {
            foreach ($checks as $index => $check) {
                if (($check['name'] ?? '') === 'demo_accounts') {
                    $checks[$index]['ok'] = false;
                    $checks[$index]['advice'] = 'Refusing deploy: set SHOW_DEMO_ACCOUNTS=false on production.';
                }
            }
        }

        $mailer = strtolower(trim((string) config('mail.default', 'log')));
        $resendKey = trim((string) config('services.resend.key', ''));
        $fromAddress = strtolower(trim((string) config('mail.from.address', '')));
        $fromIsPlaceholder = $fromAddress === ''
            || str_ends_with($fromAddress, '@example.com')
            || $fromAddress === 'hello@example.com';
        $mailTransportOk = ! $protected || (
            in_array($mailer, ['resend', 'smtp'], true)
            && ! $fromIsPlaceholder
            && ($mailer !== 'resend' || $resendKey !== '')
        );
        $checks[] = $this->check(
            'transactional_mail',
            $mailTransportOk,
            $mailer === ''
                ? 'MAIL_MAILER is empty.'
                : ('MAIL_MAILER='.$mailer
                    .($mailer === 'resend'
                        ? ($resendKey !== '' ? ' (RESEND key set).' : ' (RESEND_KEY / RESEND_API_KEY missing).')
                        : '.')
                    .' From: '.($fromAddress !== '' ? $fromAddress : '(empty)')),
            $mailTransportOk
                ? null
                : 'Refusing deploy: password reset and verification need MAIL_MAILER=resend, RESEND_KEY (or RESEND_API_KEY), and MAIL_FROM_ADDRESS=hello@mutqin.ai. See docs/email-verification-resend.md.'
        );
        if (! $mailTransportOk) {
            $failed = true;
        }

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST) ?: '';
        $googleRedirect = trim((string) config('services.google.redirect'));
        $googleClient = trim((string) config('services.google.client_id'));
        $googleOk = ! $protected || $googleClient === '' || (
            $googleRedirect !== ''
            && $appHost !== ''
            && str_contains($googleRedirect, $appHost)
            && str_ends_with($googleRedirect, '/auth/google/callback')
        );
        $checks[] = $this->check(
            'google_redirect',
            $googleOk,
            $googleRedirect !== '' ? "GOOGLE_REDIRECT_URI={$googleRedirect}" : 'GOOGLE_REDIRECT_URI is empty.',
            $googleOk
                ? null
                : 'Refusing deploy: GOOGLE_REDIRECT_URI must be the exact https://'.$appHost.'/auth/google/callback value registered in Google Cloud.'
        );
        if (! $googleOk) {
            $failed = true;
        }

        $backupConfirmed = filter_var(env('MUTQIN_BACKUP_CONFIRMED', false), FILTER_VALIDATE_BOOL);
        $requireBackup = (bool) $this->option('require-backup');
        $backupOk = ! $requireBackup || $backupConfirmed;
        $checks[] = $this->check(
            'backup',
            $backupOk,
            $backupConfirmed
                ? 'MUTQIN_BACKUP_CONFIRMED=1'
                : 'MUTQIN_BACKUP_CONFIRMED is not set.',
            $backupOk
                ? ($requireBackup ? null : 'Set MUTQIN_BACKUP_CONFIRMED=1 (and take a real backup) before explicitly destructive production changes. See docs/backups.md.')
                : 'Refusing deploy: confirm a fresh production backup before destructive schema work.'
        );
        if (! $backupOk) {
            $failed = true;
        }

        $appBackupEnabled = (bool) config('mutqin.backup.enabled');
        $checks[] = $this->check(
            'app_backup_schedule',
            true,
            $appBackupEnabled
                ? 'MUTQIN_BACKUP_ENABLED=true (scheduler will run mutqin:backup / backup:clean / backup:monitor).'
                : 'MUTQIN_BACKUP_ENABLED=false — app-level Spatie archives are idle; rely on Laravel Cloud MySQL snapshots until configured.',
            'Run php artisan mutqin:backup-health after setting destination credentials. Enable the Laravel Cloud scheduler.'
        );

        $queue = (string) config('queue.default');
        $checks[] = $this->check(
            'queue_restart',
            true,
            "Default queue connection: {$queue}",
            'After migrate --force, run php artisan queue:restart so workers pick up schema-compatible code.'
        );

        $usersReady = $databaseOperational && Schema::hasTable('users');
        $checks[] = $this->check(
            'users_table',
            ! $databaseOperational || $usersReady,
            ! $databaseOperational
                ? 'Skipped (database not configured).'
                : ($usersReady ? 'users table is present.' : 'users table is missing — run migrations on a fresh environment first.'),
            null
        );
        if ($databaseOperational && ! $usersReady) {
            $failed = true;
        }

        $lastLogin = $usersReady && Schema::hasColumn('users', 'last_login_at');
        $checks[] = $this->check(
            'last_login_at',
            true,
            ! $databaseOperational
                ? 'Skipped (database not configured).'
                : ($lastLogin
                    ? 'users.last_login_at exists (nullable expand column).'
                    : 'users.last_login_at not yet applied — expected from pending/recent migrations.'),
            null
        );

        if ($this->option('json')) {
            $this->line(json_encode([
                'ok' => ! $failed,
                'environment' => $env,
                'pending_migrations' => $pending,
                'checks' => $checks,
            ], JSON_PRETTY_PRINT));
        } else {
            $this->info('Mutqin deploy preflight');
            foreach ($checks as $check) {
                $mark = $check['ok'] ? '[ok]' : '[fail]';
                $this->line("{$mark} {$check['name']}: {$check['summary']}");
                if (! empty($check['advice'])) {
                    $this->comment('     '.$check['advice']);
                }
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function pendingMigrationFiles(): array
    {
        $pending = [];

        Artisan::call('migrate:status');
        $output = Artisan::output();

        foreach (preg_split("/\r\n|\n|\r/", $output) as $line) {
            if (! str_contains($line, 'Pending')) {
                continue;
            }
            if (preg_match('/\d{4}_\d{2}_\d{2}_\d{6}_\S+/', $line, $matches)) {
                $pending[] = $matches[0];
            }
        }

        return $pending;
    }

    /**
     * @return array{name: string, ok: bool, summary: string, advice: ?string}
     */
    private function check(string $name, bool $ok, string $summary, ?string $advice): array
    {
        return [
            'name' => $name,
            'ok' => $ok,
            'summary' => $summary,
            'advice' => $advice,
        ];
    }
}
