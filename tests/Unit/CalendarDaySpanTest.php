<?php

namespace Tests\Unit;

use App\Support\CalendarDaySpan;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

class CalendarDaySpanTest extends TestCase
{
    public function test_inclusive_days_follow_calendar_dates_across_clock_changes(): void
    {
        $this->assertSame(3, CalendarDaySpan::inclusive(
            Carbon::parse('2026-03-28 00:00:00', 'Europe/London'),
            Carbon::parse('2026-03-30 23:59:59', 'Europe/London'),
        ));
        $this->assertSame(3, CalendarDaySpan::inclusive(
            Carbon::parse('2026-10-24 00:00:00', 'Europe/London'),
            Carbon::parse('2026-10-26 23:59:59', 'Europe/London'),
        ));
        $this->assertSame(1, CalendarDaySpan::inclusive(
            Carbon::parse('2026-12-02 00:00:00', 'Europe/London'),
            Carbon::parse('2026-12-02 23:59:59', 'Europe/London'),
        ));
    }
}
