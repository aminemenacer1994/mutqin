<?php

namespace App\Console\Commands;

use App\Services\Billing\LegacyBillingBackfill;
use Illuminate\Console\Command;

class BillingBackfillCommand extends Command
{
    protected $signature = 'mutqin:billing-backfill
                            {--dry-run : Report projections without writing}
                            {--user= : Limit backfill to one user id}';

    protected $description = 'Project legacy user billing columns into billing records and grants without resetting usage or history.';

    public function handle(LegacyBillingBackfill $backfill): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $userId = $this->option('user');
        $report = $backfill->run($dryRun, is_numeric($userId) ? (int) $userId : null);

        $this->info($dryRun ? 'Billing backfill dry-run' : 'Billing backfill');
        foreach (['before', 'after'] as $side) {
            $this->line($side.':');
            foreach ($report[$side] as $key => $value) {
                $this->line('  '.$key.'='.$value);
            }
        }
        $this->line('inspected='.$report['inspected']);
        $this->line('projected='.$report['projected']);
        $this->line('unmapped='.count($report['unmapped']));
        $this->line('conflicts='.count($report['conflicts']));
        $this->line('exceptions='.count($report['exceptions']));
        foreach ($report['preserved'] as $key => $ok) {
            $this->line($key.'='.($ok ? 'yes' : 'NO'));
        }
        foreach ($report['unmapped'] as $row) {
            $this->warn('unmapped user_id='.$row['user_id'].' price_id='.$row['price_id']);
        }
        foreach ($report['conflicts'] as $row) {
            $this->warn('conflict user_id='.$row['user_id'].' code='.$row['code']);
        }

        $preserved = ! in_array(false, $report['preserved'], true);

        return $preserved ? self::SUCCESS : self::FAILURE;
    }
}
