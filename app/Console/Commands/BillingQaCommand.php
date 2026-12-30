<?php

namespace App\Console\Commands;

use App\Services\Billing\Qa\BillingQaRunner;
use Illuminate\Console\Command;
use RuntimeException;

class BillingQaCommand extends Command
{
    protected $signature = 'billing:qa
                            {--mode= : sandbox, live-readonly or live-canary}
                            {--account= : Stripe account id}
                            {--host= : Allowlisted host}
                            {--run-id= : Stable run identifier}
                            {--price-premium-monthly= : Expected Premium monthly price ID}
                            {--price-premium-yearly= : Expected Premium yearly price ID}
                            {--price-premium-plus-monthly= : Expected Premium Plus monthly price ID}
                            {--price-premium-plus-yearly= : Expected Premium Plus yearly price ID}
                            {--resume : Resume a previous run journal}
                            {--engage-kill-switch : Write the kill switch and stop}';

    protected $description = 'Run billing QA with fail-closed sandbox, live-readonly or live-canary boundaries.';

    public function handle(BillingQaRunner $runner): int
    {
        if ($this->option('engage-kill-switch')) {
            $path = (string) config('billing_qa.kill_switch_path');
            if (! is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }
            file_put_contents($path, now()->toIso8601String().PHP_EOL);
            $this->warn('Kill switch engaged at '.$path);

            return self::FAILURE;
        }

        try {
            $report = $runner->run([
                'mode' => $this->option('mode'),
                'account' => $this->option('account'),
                'host' => $this->option('host'),
                'run_id' => $this->option('run-id'),
                'premium_monthly' => $this->option('price-premium-monthly'),
                'premium_yearly' => $this->option('price-premium-yearly'),
                'premium_plus_monthly' => $this->option('price-premium-plus-monthly'),
                'premium_plus_yearly' => $this->option('price-premium-plus-yearly'),
                'resume' => (bool) $this->option('resume'),
            ]);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Verdict: '.$report['verdict']);
        $this->line('Evidence: storage/app/billing-qa/'.$report['run_id']);
        foreach ($report['cases'] as $case) {
            $this->line($case['id'].' '.$case['status'].' '.$case['notes']);
        }

        $failed = collect($report['cases'])->contains(fn (array $case) => $case['status'] === 'FAIL');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
