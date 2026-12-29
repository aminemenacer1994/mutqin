<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Calendar-date recurrence for teacher assignment schedules.
 * Dates stay YYYY-MM-DD so timezone and DST shifts cannot move a due day.
 */
final class AssignmentRecurrence
{
    public const NEVER = 'never';

    public const DAILY = 'daily';

    public const WEEKLY = 'weekly';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_PAUSED = 'paused';

    /**
     * @return list<string>
     */
    public static function frequencies(): array
    {
        return [self::DAILY, self::WEEKLY];
    }

    public static function isDateOnly(?string $value): bool
    {
        return AppDateTime::isDateOnlyString($value);
    }

    public static function dateOnly(string $ymd): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', trim($ymd), 'UTC')->startOfDay();
    }

    public static function isoWeekday(string $ymd): int
    {
        return (int) self::dateOnly($ymd)->isoWeekday();
    }

    /**
     * @param  list<int|string>|null  $weekdays
     * @return list<int>
     */
    public static function normaliseWeekdays(?array $weekdays): array
    {
        $days = [];
        foreach ($weekdays ?? [] as $day) {
            $value = (int) $day;
            if ($value >= 1 && $value <= 7) {
                $days[$value] = $value;
            }
        }
        ksort($days);

        return array_values($days);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{frequency: string, weekdays: list<int>, starts_on: string, ends_on: string|null}
     */
    public static function validated(array $input, string $firstDueOn): array
    {
        $frequency = strtolower(trim((string) ($input['repeat'] ?? $input['frequency'] ?? self::NEVER)));
        if ($frequency === '' || $frequency === self::NEVER) {
            throw ValidationException::withMessages([
                'repeat' => 'Choose daily or weekly to repeat this assignment.',
            ]);
        }
        if (! in_array($frequency, self::frequencies(), true)) {
            throw ValidationException::withMessages([
                'repeat' => 'Repeat must be never, daily, or weekly.',
            ]);
        }
        if (! self::isDateOnly($firstDueOn)) {
            throw ValidationException::withMessages([
                'due_at' => 'Choose a due date for this assignment.',
            ]);
        }

        $weekdays = $frequency === self::WEEKLY
            ? self::normaliseWeekdays(is_array($input['repeat_weekdays'] ?? null) ? $input['repeat_weekdays'] : ($input['weekdays'] ?? null))
            : [];
        if ($frequency === self::WEEKLY && $weekdays === []) {
            throw ValidationException::withMessages([
                'repeat_weekdays' => 'Choose at least one weekday.',
            ]);
        }
        if ($frequency === self::WEEKLY && ! in_array(self::isoWeekday($firstDueOn), $weekdays, true)) {
            throw ValidationException::withMessages([
                'due_at' => 'The first due date must fall on a selected weekday.',
            ]);
        }

        $endsOn = trim((string) ($input['repeat_ends_on'] ?? $input['ends_on'] ?? ''));
        if ($endsOn !== '' && ! self::isDateOnly($endsOn)) {
            throw ValidationException::withMessages([
                'repeat_ends_on' => 'Choose a valid end date.',
            ]);
        }
        if ($endsOn !== '' && $endsOn < $firstDueOn) {
            throw ValidationException::withMessages([
                'repeat_ends_on' => 'The end date cannot be before the first due date.',
            ]);
        }

        return [
            'frequency' => $frequency,
            'weekdays' => $weekdays,
            'starts_on' => $firstDueOn,
            'ends_on' => $endsOn !== '' ? $endsOn : null,
        ];
    }

    /**
     * @param  list<int>  $weekdays
     */
    public static function matches(string $frequency, array $weekdays, string $ymd): bool
    {
        if ($frequency === self::DAILY) {
            return true;
        }
        if ($frequency !== self::WEEKLY) {
            return false;
        }

        return in_array(self::isoWeekday($ymd), $weekdays, true);
    }

    /**
     * @param  list<int>  $weekdays
     */
    public static function nextOnOrAfter(string $frequency, array $weekdays, string $fromYmd, ?string $endsOn = null): ?string
    {
        $cursor = self::dateOnly($fromYmd);
        for ($i = 0; $i < 370; $i++) {
            $ymd = $cursor->toDateString();
            if ($endsOn !== null && $ymd > $endsOn) {
                return null;
            }
            if (self::matches($frequency, $weekdays, $ymd)) {
                return $ymd;
            }
            $cursor->addDay();
        }

        return null;
    }

    /**
     * @param  list<int>  $weekdays
     */
    public static function nextAfter(string $frequency, array $weekdays, string $afterYmd, ?string $endsOn = null): ?string
    {
        return self::nextOnOrAfter(
            $frequency,
            $weekdays,
            self::dateOnly($afterYmd)->addDay()->toDateString(),
            $endsOn,
        );
    }

    /**
     * Planned occurrence dates from $fromYmd through $throughYmd inclusive.
     *
     * @param  list<int>  $weekdays
     * @return list<string>
     */
    public static function plannedDates(
        string $frequency,
        array $weekdays,
        string $fromYmd,
        string $throughYmd,
        ?string $endsOn = null,
        int $limit = 31,
    ): array {
        $dates = [];
        $cursor = self::nextOnOrAfter($frequency, $weekdays, $fromYmd, $endsOn);
        while ($cursor !== null && $cursor <= $throughYmd && count($dates) < $limit) {
            $dates[] = $cursor;
            $cursor = self::nextAfter($frequency, $weekdays, $cursor, $endsOn);
        }

        return $dates;
    }
}
