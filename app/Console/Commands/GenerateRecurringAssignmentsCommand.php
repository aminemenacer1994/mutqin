<?php

namespace App\Console\Commands;

use App\Services\Teacher\TeacherAssignmentScheduleService;
use Illuminate\Console\Command;

class GenerateRecurringAssignmentsCommand extends Command
{
    protected $signature = 'mutqin:generate-recurring-assignments
        {--limit= : Maximum active schedules to consider this run}';

    protected $description = 'Create due recurring assignment occurrences without duplicating existing tasks.';

    public function handle(TeacherAssignmentScheduleService $schedules): int
    {
        $limit = $this->option('limit');
        $result = $schedules->generateDue($limit !== null && $limit !== '' ? (int) $limit : null);

        $this->line(
            'Schedules '.$result['schedules']
            .'; generated '.$result['generated']
            .'; skipped '.$result['skipped']
            .'; failed '.$result['failed'].'.'
        );

        return self::SUCCESS;
    }
}
