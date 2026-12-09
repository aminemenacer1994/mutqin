<?php

namespace App\Console\Commands;

use App\Services\WaitingListRecoveryService;
use App\Support\WaitingListDatabase;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;

class WaitingListAutoRecoverCommand extends Command
{
    protected $signature = 'mutqin:waiting-list-auto-recover
                            {--dry-run : Preview import/sync without writing}';

    protected $description = 'Try waiting-list recovery from private storage (CSV import or production DB env file).';

    public function handle(WaitingListRecoveryService $recovery): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $csv = storage_path('app/private/waiting-list.csv');
        $envFile = storage_path('app/private/signup-db.env');

        if (is_readable($envFile)) {
            $this->info('Found signup-db.env — configuring mutqin_signups connection.');
            $this->loadSignupEnv($envFile);
        }

        if (is_readable($csv)) {
            $this->info('Importing '.basename($csv).'…');
            $result = $recovery->importFromCsv($csv, $dryRun);
            $this->line(sprintf(
                'CSV — new: %d, restored: %d, skipped: %d, invalid: %d',
                $result['imported'],
                $result['restored'],
                $result['skipped'],
                $result['invalid']
            ));

            if (($result['imported'] + $result['restored']) > 0) {
                return self::SUCCESS;
            }
        }

        $meta = WaitingListDatabase::storageMeta();
        if ($meta['can_sync_alternate'] ?? false) {
            $this->info('Syncing from alternate connection…');
            $sync = $recovery->syncFromAlternate(true, $dryRun);
            $this->line(sprintf('Sync — imported: %d, updated: %d', $sync['imported'], $sync['updated']));

            if (($sync['imported'] + $sync['updated']) > 0) {
                return self::SUCCESS;
            }
        }

        $archived = WaitingListDatabase::hasTable()
            ? \App\Models\WaitingListEntry::onlyTrashed()->count()
            : 0;
        if ($archived > 0 && ! $dryRun) {
            $this->call('mutqin:waiting-list-restore');

            return self::SUCCESS;
        }

        $this->warn('Nothing to recover automatically.');
        $this->line('Place an admin CSV export at: storage/app/private/waiting-list.csv');
        $this->line('Or copy Laravel Cloud MySQL vars into: storage/app/private/signup-db.env');
        $this->call('mutqin:waiting-list-doctor');

        return self::SUCCESS;
    }

    private function loadSignupEnv(string $path): void
    {
        $lines = file($path, FILE_IGNORE_NEW_LINES) ?: [];
        $map = [
            'MUTQIN_SIGNUP_DB_HOST' => 'host',
            'MUTQIN_SIGNUP_DB_PORT' => 'port',
            'MUTQIN_SIGNUP_DB_DATABASE' => 'database',
            'MUTQIN_SIGNUP_DB_USERNAME' => 'username',
            'MUTQIN_SIGNUP_DB_PASSWORD' => 'password',
        ];

        $values = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (! str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            if (array_key_exists($key, $map)) {
                $values[$map[$key]] = $value;
            }
        }

        if (($values['database'] ?? '') === '') {
            $this->warn('signup-db.env has no MUTQIN_SIGNUP_DB_DATABASE — skipped.');

            return;
        }

        Config::set('database.connections.mutqin_signups', array_merge(
            config('database.connections.mysql', []),
            [
                'driver' => 'mysql',
                'host' => $values['host'] ?? config('database.connections.mysql.host'),
                'port' => $values['port'] ?? config('database.connections.mysql.port'),
                'database' => $values['database'],
                'username' => $values['username'] ?? config('database.connections.mysql.username'),
                'password' => $values['password'] ?? config('database.connections.mysql.password'),
            ]
        ));

        try {
            $sourceHasTable = \Illuminate\Support\Facades\Schema::connection('mutqin_signups')
                ->hasTable((new \App\Models\WaitingListEntry)->getTable());
        } catch (\Throwable) {
            $sourceHasTable = false;
        }

        if (! $sourceHasTable) {
            $this->warn('mutqin_signups is configured but waiting_list_entries is not reachable.');

            return;
        }

        if (! WaitingListDatabase::hasTable()) {
            $this->error('Local waiting_list_entries table is missing. Run php artisan migrate first.');

            return;
        }

        $this->line('Pulling signups from remote cluster into local '.WaitingListDatabase::databaseLabel().'…');
        $result = app(WaitingListRecoveryService::class)->syncFromConnection('mutqin_signups');
        $this->info(sprintf('Pulled — imported: %d, updated: %d', $result['imported'], $result['updated']));
    }
}