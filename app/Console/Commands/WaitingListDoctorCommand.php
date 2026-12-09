<?php

namespace App\Console\Commands;

use App\Support\MutqinDomains;
use App\Support\WaitingListDatabase;
use Illuminate\Console\Command;

class WaitingListDoctorCommand extends Command
{
    protected $signature = 'mutqin:waiting-list-doctor';

    protected $description = 'Diagnose waiting-list database connection mismatches and empty storage.';

    public function handle(): int
    {
        $meta = WaitingListDatabase::storageMeta();

        $this->line('Waiting-list connection: ['.$meta['connection'].'] database ['.$meta['database'].']');
        $this->line(sprintf(
            'Counts on configured connection — active: %d, archived: %d, table: %s',
            (int) $meta['active_count'],
            (int) $meta['archived_count'],
            $meta['available'] ? 'yes' : 'no'
        ));

        if ($meta['alternate_connection']) {
            $this->line(sprintf(
                'Alternate connection: [%s] database [%s] — active: %d, archived: %d',
                (string) $meta['alternate_connection'],
                (string) ($meta['alternate_database'] ?? ''),
                (int) ($meta['alternate_count'] ?? 0),
                (int) ($meta['alternate_archived_count'] ?? 0)
            ));
        }

        $rows = [];
        foreach ($meta['inventory'] ?? [] as $row) {
            $rows[] = [
                $row['connection'],
                $row['database'],
                $row['has_table'] ? 'yes' : 'no',
                (string) $row['active'],
                (string) $row['archived'],
                $row['is_waiting_list_connection'] ? 'yes' : '',
            ];
        }

        if ($rows !== []) {
            $this->newLine();
            $this->table(
                ['Connection', 'Database', 'Table', 'Active', 'Archived', 'In use'],
                $rows
            );
        }

        if ($meta['misconfigured']) {
            $this->warn('Misconfigured: admin is pointed at an empty waiting-list database while another connection has signups.');
        }

        $hints = WaitingListDatabase::configurationHints();
        if ($hints !== []) {
            $this->newLine();
            $this->info('Suggested next steps:');
            foreach ($hints as $hint) {
                $this->line(' • '.$hint);
            }
        }

        $this->line('Admin UI: '.MutqinDomains::adminUrl('waiting-list'));

        return self::SUCCESS;
    }
}