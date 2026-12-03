<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Carbon;

/** Count local calendar dates, independently of elapsed hours and DST. */
final class CalendarDaySpan
{
    public static function inclusive(Carbon $from, Carbon $to): int
    {
        $utc = new DateTimeZone('UTC');
        $start = DateTimeImmutable::createFromFormat('!Y-m-d', $from->toDateString(), $utc);
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $to->toDateString(), $utc);

        return $start->diff($end)->days + 1;
    }
}
