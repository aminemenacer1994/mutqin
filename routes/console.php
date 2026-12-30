<?php

use App\Support\MutqinLog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Scheduler + queue-worker freshness heartbeats (see docs/monitoring.md).
Schedule::command('mutqin:health-heartbeat')->everyMinute();

Schedule::command('mutqin:stripe-webhook-drain')
    ->everyMinute()
    ->withoutOverlapping(2);

Schedule::command('mutqin:stripe-reconcile')
    ->hourly()
    ->withoutOverlapping(15);

Schedule::command('mutqin:preview-sandbox-cleanup')
    ->hourly()
    ->withoutOverlapping(5);

Schedule::command('mutqin:student-import-cleanup')
    ->hourly()
    ->withoutOverlapping(10);

Schedule::command('mutqin:sync-revision-reminders')
    ->hourly()
    ->withoutOverlapping(10);

Schedule::command('mutqin:generate-recurring-assignments')
    ->hourly()
    ->withoutOverlapping(10);

Schedule::command('mutqin:dispatch-revision-reminders')
    ->everyFifteenMinutes()
    ->withoutOverlapping(5);

Schedule::command('mutqin:notify-parent-deadlines')
    ->dailyAt('08:00')
    ->timezone('UTC')
    ->withoutOverlapping(15);

Schedule::command('mutqin:dispatch-homework-reminders')
    ->dailyAt('08:05')
    ->timezone('UTC')
    ->withoutOverlapping(15);

Schedule::command('mutqin:notify-parent-weekly-summaries')
    ->weeklyOn(1, '08:15')
    ->timezone('UTC')
    ->withoutOverlapping(30);

// Generate in the scheduler process. The default queue is database, and a
// worker is not guaranteed to be running (see the campaign-email note above).
Schedule::command('mutqin:generate-parent-reports --cadence=week --sync')
    ->weeklyOn(1, '08:30')
    ->timezone('UTC')
    ->withoutOverlapping(30);

Schedule::command('mutqin:generate-parent-reports --cadence=month --sync')
    ->monthlyOn(1, '08:45')
    ->timezone('UTC')
    ->withoutOverlapping(60);

// Drain campaign deliveries even when no long-running queue worker is attached.
// Each run is capped; pending rows stay claimed so a worker and this command cannot double-send.
Schedule::command('mutqin:deliver-campaign-email')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->onFailure(static function (): void {
        MutqinLog::error('mail.campaign_deliver_schedule_failed');
    });

Schedule::command('mutqin:health-evaluate')
    ->everyFiveMinutes()
    ->when(fn () => filter_var(config('monitoring.evaluate_enabled', true), FILTER_VALIDATE_BOOL));

Schedule::command('mutqin:purge-learning-history --soft-delete-assessments')
    ->daily()
    ->when(fn () => (int) config('mutqin.learning_history.assessment_soft_delete_days', 0) > 0);

// Always run temp-audio + sync scrub so temporary recordings cannot linger indefinitely.
Schedule::command('mutqin:purge-learning-history --purge-temp-audio --strip-sync-audio')
    ->hourly();

// Database cache/session drivers leave expired rows in MySQL until pruned.
Schedule::command('mutqin:prune-db-ephemera --sessions')
    ->hourly()
    ->when(fn () => in_array(config('cache.default'), ['database'], true)
        || in_array(config('session.driver'), ['database'], true));

Schedule::command('mutqin:speechmatics-usage-report')
    ->dailyAt('23:50')
    ->timezone('UTC')
    ->when(fn () => filter_var(config('services.speechmatics.usage_cap.enabled', true), FILTER_VALIDATE_BOOL));

// App-level encrypted backups (spatie). Gated until MUTQIN_BACKUP_ENABLED=true in the host env.
// Laravel Cloud MySQL snapshots remain the primary DB recovery path — see docs/backups.md.
$backupEnabled = static fn () => filter_var(config('mutqin.backup.enabled'), FILTER_VALIDATE_BOOL);

Schedule::command('backup:clean')
    ->dailyAt((string) config('mutqin.backup.clean_at', '01:00'))
    ->timezone('UTC')
    ->when($backupEnabled)
    ->onFailure(static function (): void {
        MutqinLog::error('backup.schedule.clean_failed');
    });

Schedule::command('mutqin:backup')
    ->dailyAt((string) config('mutqin.backup.run_at', '01:30'))
    ->timezone('UTC')
    ->when($backupEnabled)
    ->onFailure(static function (): void {
        MutqinLog::error('backup.schedule.run_failed');
    });

Schedule::command('backup:monitor')
    ->dailyAt((string) config('mutqin.backup.monitor_at', '02:00'))
    ->timezone('UTC')
    ->when($backupEnabled)
    ->onFailure(static function (): void {
        MutqinLog::error('backup.schedule.monitor_failed');
    });
