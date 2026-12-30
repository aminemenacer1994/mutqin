<?php

namespace Tests\Feature;

use App\Services\Billing\Qa\BillingQaModeGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class BillingQaModeGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_missing_mode_account_host_or_run_id_fails_closed(): void
    {
        $this->expectException(RuntimeException::class);
        app(BillingQaModeGuard::class)->assertReady([
            'mode' => 'sandbox',
            'account' => 'acct_phpunit',
            'host' => 'localhost',
        ]);
    }

    public function test_sandbox_rejects_live_account_and_live_host(): void
    {
        $guard = app(BillingQaModeGuard::class);

        try {
            $guard->assertReady([
                'mode' => 'sandbox',
                'account' => 'acct_1TffhwGnjnR8GCMX',
                'host' => 'localhost',
                'run_id' => 'guard-1',
                'premium_monthly' => 'price_1UsBibKHwZ9fhmRp6VtMLyKK',
                'premium_yearly' => 'price_1UsBibKHwZ9fhmRpfRtd6Fbw',
                'premium_plus_monthly' => 'price_1UsBicKHwZ9fhmRpNuEKvimW',
                'premium_plus_yearly' => 'price_1UsBicKHwZ9fhmRpZMO8yN9a',
            ]);
            $this->fail('Live account must be rejected in sandbox mode.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('account', strtolower($e->getMessage()));
        }

        $this->expectException(RuntimeException::class);
        $guard->assertReady([
            'mode' => 'live-readonly',
            'account' => 'acct_1TffhwGnjnR8GCMX',
            'host' => 'localhost',
            'run_id' => 'guard-2',
            'premium_monthly' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql',
            'premium_yearly' => 'price_1UZslNGnjnR8GCMX8laCHfmS',
            'premium_plus_monthly' => 'price_1UkS0BGnjnR8GCMXaOcWCS45',
            'premium_plus_yearly' => 'price_1UkS0CGnjnR8GCMXpTTT8jqy',
        ]);
    }

    public function test_live_readonly_blocks_writes_sessions_and_checkout(): void
    {
        $guard = app(BillingQaModeGuard::class);
        $guard->assertOperation('live-readonly', 'http.get');
        $guard->assertOperation('live-readonly', 'webhook.unsigned_reject');

        foreach (['checkout.create', 'session.create', 'quota.consume', 'stripe.write', 'customer.write', 'browser.mutate'] as $operation) {
            try {
                $guard->assertOperation('live-readonly', $operation);
                $this->fail($operation.' must be blocked.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('blocked', strtolower($e->getMessage()));
            }
        }
    }

    public function test_live_canary_is_disabled_without_approval(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Live-canary is disabled');
        app(BillingQaModeGuard::class)->assertCanaryApproval([]);
    }

    public function test_testing_account_is_accepted_for_isolated_phpunit(): void
    {
        $ready = app(BillingQaModeGuard::class)->assertReady([
            'mode' => 'sandbox',
            'account' => 'acct_phpunit',
            'host' => 'localhost',
            'run_id' => 'phpunit-guard',
        ]);

        $this->assertSame('sandbox', $ready['mode']);
        $this->assertSame('acct_phpunit', $ready['account']);
    }

    public function test_command_requires_explicit_mode(): void
    {
        $this->artisan('billing:qa', [
            '--account' => 'acct_phpunit',
            '--host' => 'localhost',
            '--run-id' => 'missing-mode',
        ])->assertFailed();
    }
}
