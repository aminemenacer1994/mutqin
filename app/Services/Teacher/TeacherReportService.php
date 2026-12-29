<?php

namespace App\Services\Teacher;

use App\Models\User;
use App\Services\Achievements\PracticePreferences;
use App\Services\Performance\StudentPerformanceEngine;
use Illuminate\Support\Carbon;

class TeacherReportService
{
    public function __construct(
        private readonly StudentPerformanceEngine $performance,
        private readonly StudentHifzProgressService $hifz,
        private readonly PracticePreferences $preferences,
    ) {}

    /** @return array<string, mixed> */
    public function summary(User $teacher, User $student, ?string $from, ?string $to): array
    {
        $timezone = $this->preferences->timezone($teacher);
        $summary = $this->performance->teacherPeriodSummary($teacher, $student, $from, $to);
        unset($summary['missing_data'], $summary['teacher_tajweed_count']);
        $summary['hifz'] = $this->hifz->period(
            $teacher,
            $student,
            $from ? Carbon::parse($from, $timezone)->startOfDay()->utc() : null,
            $to ? Carbon::parse($to, $timezone)->endOfDay()->utc() : null,
        );

        return $summary;
    }
}
