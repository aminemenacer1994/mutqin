<?php

namespace App\Console\Commands;

use App\Services\WaitingListRecoveryService;
use App\Support\WaitingListDatabase;
use Illuminate\Console\Command;

class WaitingListSyncCommand extends Command
{
    protected $signature = 'mutqin:waiting-list-sync
                            {--from= : Source database connection name}
                            {--from-alternate : Copy from the alternate connection detected by the doctor}
                            {--skip-archived : Do not copy soft-deleted signups}
                            {--dry-run : Count rows without writing}';

    protected $description = 'Copy waiting-list signups from another database connection into the configured one (case: connection mismatch).';

    public function handle(WaitingListRecoveryService $recovery): int
    {
        $fromAlternate = (bool) $this->option('from-alternate');
        $from = trim((string) $this->option('from'));
        $includeArchived = ! (bool) $this->option('skip-archived');
        $dryRun = (bool) $this->option('dry-run');

        if ($fromAlternate && $from !== '') {
            $this->error('Use either --from=connection or --from-alternate, not both.');

            return self::FAILURE;
        }

        if (! $fromAlternate && $from === '') {
            $meta = WaitingListDatabase::storageMeta();
            if ($meta['can_sync_alternate'] ?? false) {
                $fromAlternate = true;
                $this->warn('No --from connection supplied; using detected alternate connection.');
            } else {
                $this->error('Specify --from=connection or --from-alternate. Run php artisan mutqin:waiting-list-doctor first.');

                return self::FAILURE;
            }
        }

        if ($dryRun) {
            $this->warn('Dry run — no database changes.');
        }

        try {
            $result = $fromAlternate
                ? $recovery->syncFromAlternate($includeArchived, $dryRun)
                : $recovery->syncFromConnection($from, $includeArchived, $dryRun);
        } catch (\InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            '%s [%s] → [%s] — imported: %d, updated: %d, skipped: %d',
            $dryRun ? 'Would sync' : 'Synced',
            $result['source_connection'],
            $result['target_connection'],
            $result['imported'],
            $result['updated'],
            $result['skipped']
        ));

        return self::SUCCESS;
    }
}