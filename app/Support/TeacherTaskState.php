<?php

namespace App\Support;

use App\Enums\AssignmentStatus;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

final class TeacherTaskState
{
    public const NOT_STARTED = 'NOT_STARTED';

    public const IN_PROGRESS = 'IN_PROGRESS';

    public const WAITING_REVIEW = 'WAITING_REVIEW';

    /** The teacher has returned a submitted task to the student. */
    public const NEEDS_CORRECTION = 'NEEDS_CORRECTION';

    public const DONE = 'DONE';

    /** Display overlay when past due and not done. */
    public const OVERDUE = 'OVERDUE';

    public const CANCELLED = 'CANCELLED';

    /**
     * @param  array<string, mixed>|null  $assignment
     */
    public static function resolveBaseState(
        ?string $status,
        ?string $reviewState,
        ?CarbonInterface $startedAt,
        ?CarbonInterface $studentSubmittedAt,
    ): string {
        $status = $status ?? AssignmentStatus::Pending->value;

        if ($status === AssignmentStatus::Cancelled->value) {
            return self::CANCELLED;
        }

        if ($status === AssignmentStatus::Completed->value
            && ($reviewState === 'approved' || $studentSubmittedAt === null)) {
            return self::DONE;
        }

        if ($status === AssignmentStatus::AwaitingConfirmation->value || $reviewState === 'submitted') {
            return self::WAITING_REVIEW;
        }

        if ($reviewState === 'needs_correction') {
            return self::NEEDS_CORRECTION;
        }

        if ($status === AssignmentStatus::InProgress->value) {
            return self::IN_PROGRESS;
        }

        if ($status === AssignmentStatus::Overdue->value) {
            return $startedAt !== null ? self::IN_PROGRESS : self::NOT_STARTED;
        }

        if ($startedAt !== null || $status === AssignmentStatus::InProgress->value) {
            return self::IN_PROGRESS;
        }

        return self::NOT_STARTED;
    }

    public static function isOverdueOverlay(?CarbonInterface $dueAt, string $baseState, ?string $timezone = null): bool
    {
        if ($baseState === self::DONE || $dueAt === null) {
            return false;
        }

        return AppDateTime::isPastDueCalendarDay($dueAt, AppDateTime::resolveTimezone($timezone));
    }

    public static function displayState(
        ?string $status,
        ?string $reviewState,
        ?CarbonInterface $startedAt,
        ?CarbonInterface $studentSubmittedAt,
        ?CarbonInterface $dueAt,
        ?string $timezone = null,
    ): string {
        $base = self::resolveBaseState($status, $reviewState, $startedAt, $studentSubmittedAt);

        if (self::isOverdueOverlay($dueAt, $base, $timezone)) {
            return self::OVERDUE;
        }

        return $base;
    }

    private const DUE_SOON_SECONDS = 48 * 3600;

    public static function dueSoonTone(CarbonInterface $dueAt, int $daysRemaining, CarbonInterface $now): string
    {
        if ($daysRemaining < 0) {
            return 'neutral';
        }

        if ($daysRemaining === 0) {
            return 'warn';
        }

        $secondsUntilDue = $dueAt->getTimestamp() - $now->getTimestamp();

        if ($secondsUntilDue > 0 && $secondsUntilDue <= self::DUE_SOON_SECONDS) {
            return 'warn';
        }

        return 'neutral';
    }

    /**
     * @return array{text: string, tone: string, days_remaining: int|null}
     */
    public static function dueUrgency(
        ?CarbonInterface $dueAt,
        bool $done,
        ?CarbonInterface $now = null,
        ?string $timezone = null,
    ): array {
        if ($done || $dueAt === null) {
            return ['text' => '', 'tone' => 'neutral', 'days_remaining' => null];
        }

        $timezone = AppDateTime::resolveTimezone($timezone);
        $instant = ($now ?? now())->copy();
        $daysRemaining = AppDateTime::daysUntilDueCalendarDay($dueAt, $timezone, $instant);
        $tone = self::dueSoonTone($dueAt, $daysRemaining ?? 0, $instant);

        if ($daysRemaining < 0) {
            return ['text' => 'Overdue', 'tone' => $tone, 'days_remaining' => $daysRemaining];
        }

        if ($daysRemaining === 0) {
            return ['text' => 'Due today', 'tone' => $tone, 'days_remaining' => 0];
        }

        if ($daysRemaining === 1) {
            return ['text' => 'Deadline tomorrow', 'tone' => $tone, 'days_remaining' => 1];
        }

        if ($daysRemaining <= 3) {
            return [
                'text' => "Deadline in {$daysRemaining} days",
                'tone' => $tone,
                'days_remaining' => $daysRemaining,
            ];
        }

        return [
            'text' => 'Due '.AppDateTime::formatDisplayDate($dueAt),
            'tone' => $tone,
            'days_remaining' => $daysRemaining,
        ];
    }

    /**
     * Apply the same desk buckets the assignments filter UI uses.
     *
     * @param  array{pending: int, in_progress: int, completed: int, overdue: int, awaiting_confirmation: int, outstanding: int}  $counts
     */
    public static function applyAssignmentAggregate(
        array &$counts,
        ?string $lifecycleStatus,
        ?string $reviewState,
        ?CarbonInterface $startedAt,
        ?CarbonInterface $studentSubmittedAt,
        ?CarbonInterface $dueAt,
        ?string $timezone = null,
    ): void {
        $lifecycleStatus ??= AssignmentStatus::Pending->value;

        if ($lifecycleStatus === AssignmentStatus::Cancelled->value) {
            return;
        }

        $snapshot = self::snapshot(
            $lifecycleStatus,
            $reviewState,
            $startedAt,
            $studentSubmittedAt,
            $dueAt,
            $timezone,
        );
        $display = $snapshot['display'];
        $base = $snapshot['base'];

        if ($base === self::DONE) {
            if (array_key_exists('completed', $counts)) {
                $counts['completed']++;
            }

            return;
        }

        if (array_key_exists('outstanding', $counts)) {
            $counts['outstanding']++;
        }

        if ($lifecycleStatus === AssignmentStatus::AwaitingConfirmation->value
            && array_key_exists('awaiting_confirmation', $counts)) {
            $counts['awaiting_confirmation']++;
        }

        if ($display === self::OVERDUE) {
            if (array_key_exists('overdue', $counts)) {
                $counts['overdue']++;
            }

            return;
        }

        if ($base === self::IN_PROGRESS || $base === self::NEEDS_CORRECTION) {
            if (array_key_exists('in_progress', $counts)) {
                $counts['in_progress']++;
            }

            return;
        }

        if ($base === self::NOT_STARTED && array_key_exists('pending', $counts)) {
            $counts['pending']++;
        }
    }

    /**
     * @return array{base: string, display: string, overdue_overlay: bool}
     */
    public static function snapshot(
        ?string $status,
        ?string $reviewState,
        ?CarbonInterface $startedAt,
        ?CarbonInterface $studentSubmittedAt,
        ?CarbonInterface $dueAt,
        ?string $timezone = null,
    ): array {
        $base = self::resolveBaseState($status, $reviewState, $startedAt, $studentSubmittedAt);
        $overdue = self::isOverdueOverlay($dueAt, $base, $timezone);

        return [
            'base' => $base,
            'display' => $overdue ? self::OVERDUE : $base,
            'overdue_overlay' => $overdue,
        ];
    }
}
