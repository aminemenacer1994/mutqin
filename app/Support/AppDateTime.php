<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Calendar deadlines, attendance dates, and display formatting shared across API and reports.
 */
final class AppDateTime
{
    public static function isDateOnlyString(?string $value): bool
    {
        return $value !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1;
    }

    public static function parseDateOnly(string $ymd, ?string $timezone = null): Carbon
    {
        $tz = $timezone ?? (string) config('app.timezone', 'UTC');

        return Carbon::parse($ymd, $tz)->startOfDay();
    }

    /** @return array{y: int, m: int, d: int}|null */
    public static function calendarPartsFromDue(CarbonInterface|string|null $due, string $timezone): ?array
    {
        if ($due === null || $due === '') {
            return null;
        }

        if (is_string($due) && self::isDateOnlyString($due)) {
            [$y, $m, $d] = array_map('intval', explode('-', trim($due)));

            return ['y' => $y, 'm' => $m, 'd' => $d];
        }

        $moment = $due instanceof CarbonInterface
            ? $due->copy()->timezone($timezone)
            : Carbon::parse((string) $due)->timezone($timezone);

        return [
            'y' => (int) $moment->year,
            'm' => (int) $moment->month,
            'd' => (int) $moment->day,
        ];
    }

  /** @return array{y: int, m: int, d: int} */
    public static function calendarPartsNow(string $timezone, ?CarbonInterface $now = null): array
    {
        $moment = ($now ?? now())->copy()->timezone($timezone);

        return [
            'y' => (int) $moment->year,
            'm' => (int) $moment->month,
            'd' => (int) $moment->day,
        ];
    }

    /**
     * Due through end of the due calendar day in the viewer timezone (deadline semantics).
     */
    public static function isPastDueCalendarDay(CarbonInterface|string|null $due, string $timezone, ?CarbonInterface $now = null): bool
    {
        $dueParts = self::calendarPartsFromDue($due, $timezone);
        if ($dueParts === null) {
            return false;
        }

        return self::compareYmd($dueParts, self::calendarPartsNow($timezone, $now)) < 0;
    }

    public static function daysUntilDueCalendarDay(CarbonInterface|string|null $due, string $timezone, ?CarbonInterface $now = null): ?int
    {
        $dueParts = self::calendarPartsFromDue($due, $timezone);
        if ($dueParts === null) {
            return null;
        }

        return self::daysBetweenYmd(self::calendarPartsNow($timezone, $now), $dueParts);
    }

    /** Unambiguous display, e.g. 1 Dec 2026 */
    public static function formatDisplayDate(CarbonInterface|string|null $value, string $locale = 'en_GB'): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        try {
            if (is_string($value) && self::isDateOnlyString($value)) {
                return self::parseDateOnly($value)->locale($locale)->isoFormat('D MMM YYYY');
            }

            $moment = $value instanceof CarbonInterface ? $value : Carbon::parse((string) $value);

            return $moment->copy()->locale($locale)->isoFormat('D MMM YYYY');
        } catch (\Throwable) {
            return '';
        }
    }

    public static function toIsoInstant(?CarbonInterface $value): ?string
    {
        return $value?->toIso8601String();
    }

    public static function attendanceDateString(CarbonInterface $date): string
    {
        return $date->toDateString();
    }

    public static function resolveTimezone(?string $timezone): string
    {
        $timezone = trim((string) ($timezone ?? ''));

        try {
            if ($timezone !== '') {
                new \DateTimeZone($timezone);

                return $timezone;
            }
        } catch (\Throwable) {
        }

        return (string) config('app.timezone', 'UTC');
    }

    /**
     * @param  array{y: int, m: int, d: int}  $a
     * @param  array{y: int, m: int, d: int}  $b
     */
    public static function compareYmd(array $a, array $b): int
    {
        return self::ymdOrdinal($a) <=> self::ymdOrdinal($b);
    }

    /**
     * Whole days from $from to $to (positive when $to is later).
     *
     * @param  array{y: int, m: int, d: int}  $from
     * @param  array{y: int, m: int, d: int}  $to
     */
    public static function daysBetweenYmd(array $from, array $to): int
    {
        $start = Carbon::createFromDate($from['y'], $from['m'], $from['d'], 'UTC')->startOfDay();
        $end = Carbon::createFromDate($to['y'], $to['m'], $to['d'], 'UTC')->startOfDay();

        return (int) $start->diffInDays($end, false);
    }

    /** @param  array{y: int, m: int, d: int}  $parts */
    private static function ymdOrdinal(array $parts): int
    {
        return $parts['y'] * 10000 + $parts['m'] * 100 + $parts['d'];
    }
}