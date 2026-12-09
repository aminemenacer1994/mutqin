<?php

namespace App\Console\Commands;

use App\Services\WaitingListRecoveryService;
use App\Support\WaitingListDatabase;
use Illuminate\Console\Command;

class WaitingListImportCommand extends Command
{
    protected $signature = 'mutqin:waiting-list-import
                            {path : Path to a waiting-list CSV export}
                            {--dry-run : Parse the file without writing rows}';

    protected $description = 'Import waiting-list signups from an admin CSV export (case: empty database after migrate:fresh).';

    public function handle(WaitingListRecoveryService $recovery): int
    {
        if (! WaitingListDatabase::hasTable()) {
            $this->error('Table waiting_list_entries does not exist on connection ['.WaitingListDatabase::connectionName().']. Run php artisan migrate.');

            return self::FAILURE;
        }

        $path = (string) $this->argument('path');
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('Dry run — no database changes.');
        }

        $result = $recovery->importFromCsv($path, $dryRun);

        foreach ($result['errors'] as $error) {
            $this->error($error);
        }

        $this->info(sprintf(
            'Import %s — new: %d, restored from archive: %d, skipped: %d, invalid rows: %d',
            $dryRun ? 'preview' : 'complete',
            $result['imported'],
            $result['restored'],
            $result['skipped'],
            $result['invalid']
        ));

        return $result['errors'] !== [] && $result['imported'] === 0 && $result['restored'] === 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}