<?php

namespace App\Services\Billing\Qa;

use RuntimeException;

/**
 * Fail-closed environment and operation guard for billing QA.
 */
class BillingQaModeGuard
{
    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function assertReady(array $input): array
    {
        $mode = strtolower(trim((string) ($input['mode'] ?? '')));
        $account = trim((string) ($input['account'] ?? ''));
        $host = strtolower(trim((string) ($input['host'] ?? '')));
        $runId = trim((string) ($input['run_id'] ?? ''));

        if ($mode === '' || $account === '' || $host === '' || $runId === '') {
            throw new RuntimeException('billing:qa requires --mode, --account, --host and --run-id.');
        }

        if (! in_array($mode, config('billing_qa.modes', []), true)) {
            throw new RuntimeException('Unknown billing QA mode.');
        }

        if ($this->killSwitchEngaged()) {
            throw new RuntimeException('Billing QA kill switch is engaged.');
        }

        $expectedAccount = $this->expectedAccount($mode, $account);
        if ($account !== $expectedAccount) {
            throw new RuntimeException('Stripe account does not match the selected mode.');
        }

        $allowedHosts = $this->allowedHosts($mode, $account);
        if (! in_array($host, $allowedHosts, true)) {
            throw new RuntimeException('Host is not allowlisted for this mode.');
        }

        $this->assertCredentials($mode, $account);
        $this->assertPriceIds($mode, $account, $input);

        if ($mode === 'live-canary') {
            $this->assertCanaryApproval($input);
        }

        return [
            'mode' => $mode,
            'account' => $account,
            'host' => $host,
            'run_id' => $runId,
            'policy_revision' => (string) config('billing_qa.policy_revision'),
        ];
    }

    public function assertOperation(string $mode, string $operation): void
    {
        $mode = strtolower(trim($mode));
        $operation = strtolower(trim($operation));

        if ($this->killSwitchEngaged()) {
            throw new RuntimeException('Billing QA kill switch is engaged.');
        }

        if ($mode === 'live-readonly') {
            $allowed = config('billing_qa.live_readonly_operations', []);
            $forbidden = config('billing_qa.forbidden_live_readonly', []);
            if (in_array($operation, $forbidden, true) || ! in_array($operation, $allowed, true)) {
                throw new RuntimeException('Operation '.$operation.' is blocked in live-readonly mode.');
            }
        }

        if ($mode === 'live-canary') {
            $this->assertCanaryApproval([]);
        }

        if ($mode === 'sandbox' && str_starts_with($operation, 'live.')) {
            throw new RuntimeException('Live operations are blocked in sandbox mode.');
        }
    }

    public function killSwitchEngaged(): bool
    {
        $path = (string) config('billing_qa.kill_switch_path');

        return $path !== '' && is_file($path);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function assertCanaryApproval(array $input): void
    {
        $path = (string) config('billing_qa.canary_approval_path');
        if ($path === '' || ! is_file($path)) {
            throw new RuntimeException('Live-canary is disabled until an explicit approval file exists.');
        }

        $approval = json_decode((string) file_get_contents($path), true);
        if (! is_array($approval)) {
            throw new RuntimeException('Live-canary approval file is unreadable.');
        }

        foreach (['operator_accounts', 'actions', 'cost_ceiling_pence', 'duration_minutes', 'cleanup'] as $key) {
            if (! array_key_exists($key, $approval) || $approval[$key] === '' || $approval[$key] === []) {
                throw new RuntimeException('Live-canary approval is missing '.$key.'.');
            }
        }
    }

    private function expectedAccount(string $mode, string $account): string
    {
        if ($account === (string) config('billing_qa.accounts.testing')) {
            return (string) config('billing_qa.accounts.testing');
        }

        return match ($mode) {
            'sandbox' => (string) config('billing_qa.accounts.sandbox'),
            default => (string) config('billing_qa.accounts.live'),
        };
    }

    /**
     * @return list<string>
     */
    private function allowedHosts(string $mode, string $account): array
    {
        if ($account === (string) config('billing_qa.accounts.testing')) {
            return array_values(config('billing_qa.hosts.testing', []));
        }

        return array_values(config("billing_qa.hosts.$mode", []));
    }

    private function assertCredentials(string $mode, string $account): void
    {
        if ($account === (string) config('billing_qa.accounts.testing') || app()->environment('testing')) {
            $secret = (string) config('services.stripe.secret_key', '');
            if ($secret !== '' && str_starts_with($secret, 'sk_live_')) {
                throw new RuntimeException('Live Stripe credentials cannot be used for testing QA.');
            }

            return;
        }

        $secret = (string) config('services.stripe.secret_key', '');
        if ($secret === '') {
            if ($mode === 'live-readonly') {
                return;
            }
            throw new RuntimeException('Stripe credentials are required for this mode.');
        }

        if ($mode === 'sandbox' && ! str_starts_with($secret, 'sk_test_')) {
            throw new RuntimeException('Sandbox mode requires test-mode Stripe credentials.');
        }

        if (in_array($mode, ['live-readonly', 'live-canary'], true) && str_starts_with($secret, 'sk_test_')) {
            throw new RuntimeException('Live modes cannot use test-mode Stripe credentials.');
        }

        if ($mode === 'live-canary' && str_starts_with($secret, 'sk_live_')) {
            throw new RuntimeException('Live-canary must not load production write credentials into the repair runner.');
        }
    }

    public function stripeReadsAllowed(string $mode): bool
    {
        $secret = (string) config('services.stripe.secret_key', '');
        if ($mode === 'live-readonly') {
            return $secret !== '' && ! str_starts_with($secret, 'sk_live_') && str_starts_with($secret, 'rk_');
        }

        return $secret !== '';
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function assertPriceIds(string $mode, string $account, array $input): void
    {
        if ($account === (string) config('billing_qa.accounts.testing')) {
            return;
        }

        $bucket = $mode === 'sandbox' ? 'sandbox' : 'live';
        $expected = config("billing_qa.prices.$bucket", []);
        foreach (['premium_monthly', 'premium_yearly', 'premium_plus_monthly', 'premium_plus_yearly'] as $key) {
            $provided = trim((string) ($input[$key] ?? $input[str_replace('_', '-', $key)] ?? ''));
            if ($provided === '') {
                throw new RuntimeException('Price ID '.$key.' is required.');
            }
            if ($provided !== (string) ($expected[$key] ?? '')) {
                throw new RuntimeException('Price ID '.$key.' does not match the verified '.$bucket.' catalogue.');
            }
            if ($mode === 'sandbox' && in_array($provided, config('billing_qa.prices.live', []), true)) {
                throw new RuntimeException('Live price IDs cannot be used in sandbox mode.');
            }
        }
    }
}
