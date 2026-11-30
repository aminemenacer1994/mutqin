<?php

namespace App\Console\Commands;

use App\Services\Learning\HomeworkReminderService;
use Illuminate\Console\Command;

class DispatchHomeworkRemindersCommand extends Command
{
    protected $signature = 'mutqin:dispatch-homework-reminders {--limit=200 : Maximum tasks and lessons to consider}';

    protected $description = 'Send homework, revision and upcoming-lesson reminders without changing learning plans.';

    public function handle(HomeworkReminderService $reminders): int
    {
        $result = $reminders->dispatch(max(1, (int) $this->option('limit')));
        $this->line('Homework reminders sent='.$result['sent'].', skipped='.$result['skipped'].'.');

        return self::SUCCESS;
    }
}
