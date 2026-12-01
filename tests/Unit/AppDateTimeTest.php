<?php

namespace Tests\Unit;

use App\Support\AppDateTime;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AppDateTimeTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_date_only_strings_keep_calendar_day(): void
    {
        $parts = AppDateTime::calendarPartsFromDue('2026-12-01', 'Pacific/Auckland');

        $this->assertSame(2026, $parts['y']);
        $this->assertSame(12, $parts['m']);
        $this->assertSame(1, $parts['d']);
    }

    public function test_overdue_uses_the_viewer_timezone_at_day_boundary(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 08:00:00', 'UTC'));

        $due = Carbon::parse('2026-12-01 00:00:00', 'UTC');

        $this->assertFalse(AppDateTime::isPastDueCalendarDay($due, 'UTC'));
        $this->assertTrue(AppDateTime::isPastDueCalendarDay($due, 'Pacific/Kiritimati'));
    }

    public function test_display_date_is_unambiguous(): void
    {
        $this->assertSame(
            '1 Dec 2026',
            AppDateTime::formatDisplayDate('2026-12-01'),
        );
    }
}