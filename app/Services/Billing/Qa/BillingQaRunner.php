<?php

namespace App\Services\Billing\Qa;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;

class BillingQaRunner
{
    public function __construct(
        private readonly BillingQaModeGuard $guard,
        private readonly BillingQaEvidence $evidence,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function run(array $input): array
    {
        $ready = $this->guard->assertReady($input);
        $runId = $ready['run_id'];
        $mode = $ready['mode'];
        $commit = trim((string) shell_exec('git rev-parse HEAD')) ?: 'unknown';

        $manifest = [
            'run_id' => $runId,
            'mode' => $mode,
            'account' => $ready['account'],
            'host' => $ready['host'],
            'commit' => $commit,
            'policy_revision' => $ready['policy_revision'],
            'started_at' => now()->toIso8601String(),
            'environment' => app()->environment(),
            'resume' => (bool) ($input['resume'] ?? false),
        ];
        $this->evidence->writeManifest($runId, $manifest);
        $this->evidence->journal($runId, ['at' => now()->toIso8601String(), 'event' => 'start', 'mode' => $mode]);

        $cases = [];
        $cases[] = $this->case('ENV-GUARD', 'PASS', 'Mode, account, host, run ID and price checks passed.');

        if ($mode === 'sandbox') {
            $cases = array_merge($cases, $this->runSandbox($runId, $ready));
        } elseif ($mode === 'live-readonly') {
            $cases = array_merge($cases, $this->runLiveReadonly($runId, $ready));
        } else {
            $cases[] = $this->case('CANARY', 'BLOCKED', 'Live-canary requires explicit approval and is not executed from this runner without it.');
        }

        $failed = collect($cases)->contains(fn (array $case) => $case['status'] === 'FAIL');
        $blocked = collect($cases)->contains(fn (array $case) => in_array($case['status'], ['BLOCKED', 'NOT EXERCISED', 'NOT IMPLEMENTED'], true));
        $verdict = $failed ? 'FAIL' : ($blocked ? 'INCOMPLETE' : 'PASS');

        $expected = require base_path('tests/Fixtures/Billing/Phase9ExpectedAccess.php');
        $report = [
            'run_id' => $runId,
            'mode' => $mode,
            'environment' => $mode === 'sandbox' ? 'mocked-or-sandbox' : $mode,
            'commit' => $commit,
            'policy_revision' => $ready['policy_revision'],
            'verdict' => $verdict,
            'cases' => $cases,
            'missing_features' => $expected['not_implemented'],
            'blocked_unresolved' => $expected['blocked_unresolved'],
            'pending_approvals' => [
                'Phase 8 live rollout remains unapproved and undeployed.',
                'Live-canary stays disabled without an approval file.',
                'Live Stripe configuration changes remain unapproved.',
            ],
            'exclusions' => [
                'Future renewal evidence stays pending.',
                'Ordinary customer accounts are never targeted.',
                'Production write credentials are not used by this runner.',
            ],
        ];
        $this->evidence->writeReport($runId, $report);
        $this->evidence->journal($runId, ['at' => now()->toIso8601String(), 'event' => 'finish', 'verdict' => $verdict]);

        return $report;
    }

    /**
     * @param  array<string, mixed>  $ready
     * @return list<array<string, string>>
     */
    private function runSandbox(string $runId, array $ready): array
    {
        $this->guard->assertOperation('sandbox', 'phpunit.run');
        $filter = 'BillingQaModeGuardTest|BillingQaCapabilityPhase9Test|BillingMigrationRegressionPhase6Test|IndividualPlanAccessMatrixPhase35Test|BillingCheckoutWebhookPhase4Test|BillingLifecyclePhase3Test|BillingCheckoutTest|BillingWebhookTest|BillingUiPhase5Test';
        $process = new Process(
            [PHP_BINARY, '-d', 'memory_limit=512M', 'vendor/bin/phpunit', '--filter', $filter],
            base_path(),
            $this->isolatedTestingEnv()
        );
        $process->setTimeout(600);
        $process->run();
        $output = $process->getOutput()."\n".$process->getErrorOutput();
        file_put_contents($this->evidence->directory($runId).'/phpunit.txt', $output);
        $this->evidence->journal($runId, [
            'at' => now()->toIso8601String(),
            'event' => 'phpunit',
            'exit_code' => $process->getExitCode(),
            'php_binary' => PHP_BINARY,
            'output_tail' => substr($output, -1500),
        ]);

        $cases = [];
        $cases[] = $this->case(
            'SANDBOX-PHPUNIT',
            $process->isSuccessful() ? 'PASS' : 'FAIL',
            $process->isSuccessful() ? 'Mocked sandbox PHPUnit suite passed.' : 'Mocked sandbox PHPUnit suite failed.'
        );

        $secret = (string) config('services.stripe.secret_key', '');
        if (! str_starts_with($secret, 'sk_test_') || $ready['account'] === 'acct_phpunit') {
            $cases[] = $this->case('SANDBOX-STRIPE-E2E', 'BLOCKED', 'Verified sandbox Stripe credentials are not loaded in this process. Mocked evidence is separate.');
            $cases[] = $this->case('SANDBOX-TEST-CLOCK', 'NOT EXERCISED', 'Test-clock renewal was not run.');
            $cases[] = $this->case('SANDBOX-WEBHOOK-DELIVERY', 'NOT EXERCISED', 'No isolated sandbox webhook delivery was run.');
        } else {
            $cases[] = $this->case('SANDBOX-STRIPE-E2E', 'NOT EXERCISED', 'Sandbox credentials are present; hosted Checkout was not started by this runner pass.');
        }

        if (preg_match('/FAIL|ERROR/', $output) && ! $process->isSuccessful()) {
            $cases[] = $this->case('SANDBOX-PHPUNIT-DETAIL', 'FAIL', 'See artisan test output. Assertions were not weakened.');
        }

        return $cases;
    }

    /**
     * @param  array<string, mixed>  $ready
     * @return list<array<string, string>>
     */
    private function runLiveReadonly(string $runId, array $ready): array
    {
        $host = $ready['host'];
        $base = 'https://'.$host;
        $cases = [];

        $this->guard->assertOperation('live-readonly', 'http.get');
        $health = Http::timeout(15)->get($base.'/health');
        $cases[] = $this->case(
            'LIVE-HEALTH',
            $health->successful() ? 'PASS' : 'FAIL',
            'HTTP '.$health->status().' body='.substr((string) $health->body(), 0, 80)
        );

        $pricing = Http::timeout(20)->get($base.'/pricing');
        $html = (string) $pricing->body();
        $cases[] = $this->case(
            'LIVE-PRICING',
            $pricing->successful() ? 'PASS' : 'FAIL',
            $pricing->successful() ? 'Pricing page fetched read-only.' : 'Pricing page fetch failed.'
        );
        $cases[] = $this->case(
            'LIVE-PRICING-REVISION',
            str_contains($html, 'Premium Plus') && ! str_contains($html, 'Start free trial') ? 'PASS' : 'FAIL',
            'Production pricing must match the local Phase 3.5 revision. Guest trial CTA or missing Plus copy is a live mismatch.'
        );

        $this->guard->assertOperation('live-readonly', 'webhook.unsigned_reject');
        $webhook = Http::timeout(15)->post('https://app.mutqin.ai/api/stripe/webhook', ['id' => 'evt_readonly_probe']);
        $cases[] = $this->case(
            'LIVE-WEBHOOK-UNSIGNED',
            $webhook->status() === 400 ? 'PASS' : 'FAIL',
            'Unsigned webhook POST returned HTTP '.$webhook->status()
        );

        try {
            $this->guard->assertOperation('live-readonly', 'checkout.create');
            $cases[] = $this->case('LIVE-GUARD-CHECKOUT', 'FAIL', 'Guard allowed a forbidden live-readonly checkout.');
        } catch (\RuntimeException) {
            $cases[] = $this->case('LIVE-GUARD-CHECKOUT', 'PASS', 'Checkout creation is blocked in live-readonly mode.');
        }

        if (! $this->guard->stripeReadsAllowed('live-readonly')) {
            $cases[] = $this->case('LIVE-STRIPE-READ', 'BLOCKED', 'Production write credentials are kept outside the runner; restricted live read keys are not configured.');
        }

        $cases[] = $this->case('LIVE-SIGNED-IN-SNAPSHOT', 'NOT EXERCISED', 'Live-readonly does not create sessions or sign in.');
        $cases[] = $this->case('LIVE-DEPLOYED-REVISION', 'BLOCKED', 'Phase 8 did not deploy this policy revision.');

        $this->evidence->journal($runId, ['at' => now()->toIso8601String(), 'event' => 'live-readonly-complete']);

        return $cases;
    }

    /**
     * @return array{id: string, status: string, notes: string}
     */
    private function case(string $id, string $status, string $notes): array
    {
        return ['id' => $id, 'status' => $status, 'notes' => $notes];
    }

    /**
     * PHPUnit must not inherit live Stripe secrets from the parent process.
     *
     * @return array<string, string>
     */
    private function isolatedTestingEnv(): array
    {
        $keep = ['PATH', 'HOME', 'TMPDIR', 'USER', 'LANG', 'LC_ALL', 'TERM', 'PWD'];
        $env = [];
        foreach ($keep as $key) {
            $value = getenv($key);
            if (is_string($value) && $value !== '') {
                $env[$key] = $value;
            }
        }

        return array_merge($env, [
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'CACHE_STORE' => 'array',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'DB_URL' => '',
            'MAIL_MAILER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'SESSION_DRIVER' => 'array',
            'STRIPE_SECRET_KEY' => 'sk_test_phpunit',
            'STRIPE_PUBLISHABLE_KEY' => 'pk_test_phpunit',
            'STRIPE_WEBHOOK_SECRET' => '',
            // Symfony Process merges missing keys from the parent artisan env.
            // Local sandbox checkout must not leak into mocked PHPUnit.
            'BILLING_SANDBOX_CHECKOUT' => 'false',
            'STRIPE_SANDBOX_SECRET_KEY' => '',
            'STRIPE_SANDBOX_PUBLISHABLE_KEY' => '',
            'STRIPE_SANDBOX_WEBHOOK_SECRET' => '',
            'MUTQIN_UNRESTRICTED_SUBSCRIPTION' => 'false',
        ]);
    }
}
