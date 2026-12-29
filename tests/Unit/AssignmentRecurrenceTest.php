<?php

namespace Tests\Unit;

use App\Support\AssignmentRecurrence;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AssignmentRecurrenceTest extends TestCase
{
    public function test_daily_and_weekly_dates_stay_on_calendar_days_across_dst(): void
    {
        $this->assertSame(
            ['2026-03-07', '2026-03-08', '2026-03-09'],
            AssignmentRecurrence::plannedDates('daily', [], '2026-03-07', '2026-03-09'),
        );

        $this->assertSame(
            ['2026-03-09', '2026-03-16'],
            AssignmentRecurrence::plannedDates('weekly', [1], '2026-03-09', '2026-03-16'),
        );
        $this->assertSame(1, AssignmentRecurrence::isoWeekday('2026-03-09'));
        $this->assertSame('2026-11-02', AssignmentRecurrence::nextAfter('weekly', [1], '2026-10-26'));
    }

    public function test_weekly_requires_matching_first_due_date_and_end_date(): void
    {
        $this->expectException(ValidationException::class);
        AssignmentRecurrence::validated([
            'repeat' => 'weekly',
            'repeat_weekdays' => [1],
            'repeat_ends_on' => '2026-12-20',
        ], '2026-12-28');
    }

    public function test_end_date_stops_planned_dates(): void
    {
        $this->assertSame(
            ['2026-12-28', '2026-12-29'],
            AssignmentRecurrence::plannedDates('daily', [], '2026-12-28', '2026-12-31', '2026-12-29'),
        );
        $this->assertNull(AssignmentRecurrence::nextAfter('daily', [], '2026-12-29', '2026-12-29'));
    }
}
