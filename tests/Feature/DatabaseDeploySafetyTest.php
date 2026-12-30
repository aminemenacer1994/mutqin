<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\EnsureDemoLoginAccount;
use App\Support\DatabaseDeploySafety;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class DatabaseDeploySafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // FreshCommand::prohibit() is static — restore testing defaults so
        // RefreshDatabase (migrate:fresh) keeps working for later tests.
        DB::prohibitDestructiveCommands(false);
        $this->app->detectEnvironment(fn () => 'testing');

        parent::tearDown();
    }

    public function test_last_login_at_is_nullable_and_touch_updates_it(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'last_login_at'));

        $user = User::factory()->create();
        $this->assertNull($user->fresh()->last_login_at);

        $user->touchLastLogin();

        $this->assertNotNull($user->fresh()->last_login_at);
    }

    public function test_users_last_login_at_index_exists(): void
    {
        $this->assertTrue(
            Schema::hasIndex('users', 'users_last_login_at_index'),
            'Admin activity filters expect users_last_login_at_index before hot queries rely on last_login_at.'
        );
    }

    public function test_user_sessions_status_activity_indexes_exist(): void
    {
        $this->assertTrue(
            Schema::hasIndex('user_sessions', 'user_sessions_user_status_activity_idx'),
            'Dashboard activity expects user_sessions_user_status_activity_idx.'
        );
        $this->assertTrue(
            Schema::hasIndex('user_sessions', 'user_sessions_user_status_ended_idx'),
            'Session history expects user_sessions_user_status_ended_idx.'
        );
    }

    public function test_destructive_migrate_fresh_is_prohibited_in_production(): void
    {
        DB::prohibitDestructiveCommands(true);

        $this->artisan('migrate:fresh')
            ->expectsOutputToContain('prohibited')
            ->assertFailed();
    }

    public function test_demo_seeder_aborts_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('production');

        // Call the seeder directly — db:seed's ConfirmableTrait prompts first.
        $this->app->make(DemoDataSeeder::class)->run();
    }

    public function test_demo_seeder_does_not_overwrite_real_user_mailboxes(): void
    {
        $real = User::factory()->create([
            'email' => 'learner@gmail.com',
            'name' => 'Real Learner',
            'password' => Hash::make('KeepMeSafe1!'),
        ]);

        // Seeder only upserts reserved demo domains; real users must remain untouched.
        $this->seed(DemoDataSeeder::class);

        $fresh = $real->fresh();
        $this->assertSame('Real Learner', $fresh->name);
        $this->assertSame('learner@gmail.com', $fresh->email);
        $this->assertTrue(Hash::check('KeepMeSafe1!', $fresh->password));
        $this->assertDatabaseMissing('users', ['email' => 'learner@gmail.com', 'name' => 'Tester — Beginner (EN)']);
    }

    public function test_demo_email_guard_rejects_real_domains(): void
    {
        $this->assertTrue(DatabaseDeploySafety::isDemoEmail('layla.beginner@mutqin.test'));
        $this->assertTrue(DatabaseDeploySafety::isDemoEmail('practice01@example.com'));
        $this->assertFalse(DatabaseDeploySafety::isDemoEmail('learner@gmail.com'));

        $this->expectException(InvalidArgumentException::class);
        DatabaseDeploySafety::assertDemoEmail('learner@gmail.com');
    }

    public function test_ensure_demo_login_creates_reserved_demo_account_in_production(): void
    {
        config(['app.show_demo_accounts' => true]);
        $this->app->detectEnvironment(fn () => 'production');

        $user = app(EnsureDemoLoginAccount::class)->ensure();

        $this->assertSame(EnsureDemoLoginAccount::DEFAULT_EMAIL, $user->email);
        $this->assertTrue(Hash::check(EnsureDemoLoginAccount::DEFAULT_PASSWORD, $user->password));
    }

    public function test_ensure_demo_login_refuses_non_demo_email(): void
    {
        config([
            'app.show_demo_accounts' => true,
            'app.demo_login.email' => 'real.user@gmail.com',
            'app.demo_login.password' => 'DemoPass1!',
        ]);

        $victim = User::factory()->create([
            'email' => 'real.user@gmail.com',
            'password' => Hash::make('OriginalPass1!'),
            'name' => 'Victim',
        ]);

        try {
            app(EnsureDemoLoginAccount::class)->ensure();
            $this->fail('Expected non-demo email to be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('non-demo email', $e->getMessage());
        }

        $fresh = $victim->fresh();
        $this->assertSame('Victim', $fresh->name);
        $this->assertTrue(Hash::check('OriginalPass1!', $fresh->password));
    }

    public function test_ensure_demo_login_creates_reserved_demo_account_locally(): void
    {
        config([
            'app.show_demo_accounts' => true,
            'app.demo_login.email' => EnsureDemoLoginAccount::DEFAULT_EMAIL,
            'app.demo_login.password' => EnsureDemoLoginAccount::DEFAULT_PASSWORD,
            'app.demo_login.name' => EnsureDemoLoginAccount::DEFAULT_NAME,
        ]);

        $user = app(EnsureDemoLoginAccount::class)->ensure();

        $this->assertSame(EnsureDemoLoginAccount::DEFAULT_EMAIL, $user->email);
        $this->assertTrue(Hash::check(EnsureDemoLoginAccount::DEFAULT_PASSWORD, $user->password));
    }

    public function test_deploy_preflight_passes_in_testing(): void
    {
        $this->artisan('mutqin:deploy-preflight')
            ->assertSuccessful();
    }

    public function test_deploy_preflight_requires_backup_confirmation_when_requested(): void
    {
        $this->artisan('mutqin:deploy-preflight', ['--require-backup' => true])
            ->assertFailed();
    }

    public function test_show_demo_accounts_forced_off_in_production_config_shape(): void
    {
        $this->assertTrue(DatabaseDeploySafety::isProtectedEnvironment('production'));
        $this->assertFalse(DatabaseDeploySafety::isProtectedEnvironment('local'));
        $this->assertTrue(DatabaseDeploySafety::allowsForcedMigrate('production'));
        $this->assertFalse(DatabaseDeploySafety::allowsForcedMigrate('local'));
    }

    public function test_deploy_preflight_fails_when_billing_sandbox_checkout_misconfigured_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->runWithDbConnectionEnv('mysql', function (): void {
            config([
                'app.debug' => false,
                'app.show_demo_accounts' => false,
                'services.google.client_id' => '',
                ...$this->productionStripePreflightConfig(),
                'mail.default' => 'resend',
                'services.resend.key' => 're_test',
                'mail.from.address' => 'noreply@mutqin.ai',
                'mutqin.unrestricted_subscription' => false,
                'mutqin.admin_emails' => ['ops@mutqin.ai'],
                'services.stripe.billing_sandbox_checkout_misconfigured' => true,
            ]);

            $this->artisan('mutqin:deploy-preflight')
                ->expectsOutputToContain('BILLING_SANDBOX_CHECKOUT=true')
                ->assertFailed();
        });
    }

    public function test_deploy_preflight_fails_when_demo_login_enabled_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->runWithDbConnectionEnv('mysql', function (): void {
            config([
                'app.debug' => false,
                'app.show_demo_accounts' => true,
                'services.speechmatics.usage_cap.enabled' => true,
                'services.speechmatics.usage_cap.daily_user_token_mints' => 30,
                'services.speechmatics.usage_cap.daily_global_token_mints' => 200,
                'services.google.client_id' => '',
                ...$this->productionStripePreflightConfig(),
                'mail.default' => 'resend',
                'services.resend.key' => 're_test',
                'mail.from.address' => 'noreply@mutqin.ai',
                'mutqin.unrestricted_subscription' => false,
                'mutqin.admin_emails' => ['ops@mutqin.ai'],
                'services.stripe.billing_sandbox_checkout_misconfigured' => false,
            ]);

            $this->artisan('mutqin:deploy-preflight')
                ->expectsOutputToContain('SHOW_DEMO_ACCOUNTS is enabled.')
                ->expectsOutputToContain('SHOW_DEMO_ACCOUNTS=false on production.')
                ->assertFailed();
        });
    }

    public function test_deploy_preflight_fails_when_sqlite_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->runWithDbConnectionEnv('sqlite', function (): void {
            config([
                'app.debug' => false,
                'app.show_demo_accounts' => false,
                'services.google.client_id' => '',
                'services.stripe.secret_key' => 'sk_test',
                'billing.plans.pro_monthly.price_id' => 'price_pro_monthly',
                'billing.plans.pro_yearly.price_id' => 'price_pro_yearly',
                'billing.plans.pro_lifetime.price_id' => 'price_pro_lifetime',
                'mail.default' => 'resend',
                'services.resend.key' => 're_test',
                'mail.from.address' => 'noreply@mutqin.ai',
            ]);

            $this->artisan('mutqin:deploy-preflight')
                ->expectsOutputToContain('DB_CONNECTION=sqlite')
                ->assertFailed();
        });
    }

    public function test_deploy_preflight_fails_when_mysql_secrets_not_linked_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->runWithDbConnectionEnv('mysql', function (): void {
            config([
                'database.default' => 'mysql',
                'database.connections.mysql.host' => '127.0.0.1',
                'database.connections.mysql.database' => 'laravel',
                'app.debug' => false,
                'app.show_demo_accounts' => false,
                'services.google.client_id' => '',
                'services.stripe.secret_key' => 'sk_test',
                'billing.plans.pro_monthly.price_id' => 'price_pro_monthly',
                'billing.plans.pro_yearly.price_id' => 'price_pro_yearly',
                'billing.plans.pro_lifetime.price_id' => 'price_pro_lifetime',
                'mail.default' => 'resend',
                'services.resend.key' => 're_test',
                'mail.from.address' => 'noreply@mutqin.ai',
            ]);

            $this->artisan('mutqin:deploy-preflight')
                ->expectsOutputToContain('DB_HOST=127.0.0.1')
                ->expectsOutputToContain('Link secrets')
                ->assertFailed();

            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => ':memory:',
            ]);
        });
    }

    public function test_deploy_preflight_fails_when_stripe_is_missing_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'app.debug' => false,
            'app.show_demo_accounts' => false,
            'services.google.client_id' => '',
            ...$this->productionStripePreflightConfig(valid: false),
            'mail.default' => 'resend',
            'services.resend.key' => 're_test',
            'mail.from.address' => 'noreply@mutqin.ai',
        ]);

        $this->artisan('mutqin:deploy-preflight')
            ->assertFailed();
    }

    public function test_deploy_preflight_fails_when_mail_transport_is_log_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'app.debug' => false,
            'app.show_demo_accounts' => false,
            'services.google.client_id' => '',
            ...$this->productionStripePreflightConfig(),
            'mail.default' => 'log',
            'services.resend.key' => 're_test',
            'mail.from.address' => 'noreply@mutqin.ai',
        ]);

        $this->artisan('mutqin:deploy-preflight')
            ->expectsOutputToContain('MAIL_MAILER=log')
            ->assertFailed();
    }

    public function test_deploy_preflight_fails_when_resend_key_missing_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config([
            'app.debug' => false,
            'app.show_demo_accounts' => false,
            'services.google.client_id' => '',
            ...$this->productionStripePreflightConfig(),
            'mail.default' => 'resend',
            'services.resend.key' => '',
            'mail.from.address' => 'noreply@mutqin.ai',
        ]);

        $this->artisan('mutqin:deploy-preflight')
            ->expectsOutputToContain('RESEND_KEY / RESEND_API_KEY missing')
            ->assertFailed();
    }

    /**
     * @return array<string, mixed>
     */
    private function productionStripePreflightConfig(bool $valid = true): array
    {
        if (! $valid) {
            return [
                'services.stripe.secret_key' => '',
                'services.stripe.webhook_secret' => '',
                'billing.plans.premium_monthly.price_id' => null,
                'billing.plans.premium_yearly.price_id' => null,
                'billing.plans.premium_plus_monthly.price_id' => null,
                'billing.plans.premium_plus_yearly.price_id' => null,
            ];
        }

        return [
            'services.stripe.secret_key' => 'sk_live_test',
            'services.stripe.webhook_secret' => 'whsec_test',
            'billing.plans.premium_monthly.price_id' => 'price_premium_monthly',
            'billing.plans.premium_yearly.price_id' => 'price_premium_yearly',
            'billing.plans.premium_plus_monthly.price_id' => 'price_premium_plus_monthly',
            'billing.plans.premium_plus_yearly.price_id' => 'price_premium_plus_yearly',
        ];
    }

    /**
     * @param  callable(): void  $callback
     */
    private function runWithDbConnectionEnv(string $connection, callable $callback): void
    {
        $previousEnv = $_ENV['DB_CONNECTION'] ?? null;
        $previousServer = $_SERVER['DB_CONNECTION'] ?? null;
        $previousGetenv = getenv('DB_CONNECTION');

        $_ENV['DB_CONNECTION'] = $connection;
        $_SERVER['DB_CONNECTION'] = $connection;
        putenv('DB_CONNECTION='.$connection);

        try {
            $callback();
        } finally {
            if ($previousEnv === null) {
                unset($_ENV['DB_CONNECTION']);
            } else {
                $_ENV['DB_CONNECTION'] = $previousEnv;
            }

            if ($previousServer === null) {
                unset($_SERVER['DB_CONNECTION']);
            } else {
                $_SERVER['DB_CONNECTION'] = $previousServer;
            }

            if ($previousGetenv === false) {
                putenv('DB_CONNECTION');
            } else {
                putenv('DB_CONNECTION='.$previousGetenv);
            }
        }
    }
}
