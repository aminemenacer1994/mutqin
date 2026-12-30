<?php

namespace App\Console\Commands;

use App\Services\Billing\StripeReconciler;
use Illuminate\Console\Command;

class StripeReconcileCommand extends Command
{
    protected $signature = 'mutqin:stripe-reconcile
                            {--dry-run : Report differences without writing}
                            {--user= : Limit reconciliation to one user id}';

    protected $description = 'Reconcile Stripe subscriptions with local billing facts and recover missed webhook events.';

    public function handle(StripeReconciler $reconciler): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $userId = $this->option('user');
        $report = $reconciler->run($dryRun, is_numeric($userId) ? (int) $userId : null);

        $this->info($dryRun ? 'Stripe reconciliation dry-run' : 'Stripe reconciliation');
        $this->line('checked='.$report['checked']);
        $this->line('updated='.$report['updated']);
        $this->line('expired='.$report['expired']);
        $this->line('recovered_events='.$report['recovered_events']);
        $this->line('skipped='.$report['skipped']);
        foreach ($report['errors'] as $error) {
            $this->warn($error);
        }

        return $report['errors'] === [] ? self::SUCCESS : self::FAILURE;
    }
}
