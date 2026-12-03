<?php

namespace App\Services\Learning;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\UserSessionStatus;
use App\Models\AiReciteAttempt;
use App\Models\GroupMembership;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAttendanceRecord;
use App\Models\TeacherRecitationAssessment;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Parent\ParentLearningReportPeriods;
use App\Services\Teacher\StudentHifzProgressService;
use App\Services\Teacher\TeacherAttendanceService;
use Illuminate\Support\Carbon;

/**
 * Calendar-week digest for the student progress hub.
 * Figures come from stored rows only — missing metrics stay null.
 */
class StudentWeeklyLearningSummaryService
{
    public function __construct(
        private readonly ParentLearningReportPeriods $periods,
        private readonly StudentHifzProgressService $hifz,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $student, ?Carbon $now = null): array
    {
        $now ??= now();
        [$from, $to] = $this->periods->containing('week', $now);
        [$previousFrom, $previousTo] = $this->periods->previous('week', $from);

        $current = $this->periodMetrics($student, $from, $to);
        $previous = $this->periodMetrics($student, $previousFrom, $previousTo);

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'cadence' => 'calendar_week',
            ],
            'previous_period' => [
                'from' => $previousFrom->toDateString(),
                'to' => $previousTo->toDateString(),
            ],
            'assignments' => $current['assignments'],
            'revision' => $current['revision'],
            'practice' => $current['practice'],
            'attendance' => $current['attendance'],
            'assessments' => $current['assessments'],
            'comparison' => $this->comparison($current, $previous),
            'is_empty' => $this->isEmpty($current),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function periodMetrics(User $student, Carbon $from, Carbon $to): array
    {
        $assignments = $this->hifz->assignmentCompletion($student, $from, $to);
        $revisionSessions = $this->revisionSessionCount($student, $from, $to);
        $practice = $this->practiceDuration($student, $from, $to);
        $aiChecks = $this->aiCheckCount($student, $from, $to);
        $teacher = $this->teacherAssessmentRollup($student, $from, $to);
        $attendance = $this->attendance($student, $from, $to);

        return [
            'assignments' => [
                'due' => (int) ($assignments['due'] ?? 0),
                'completed' => (int) ($assignments['completed'] ?? 0),
                'completion_percent' => $assignments['completion_percent'] ?? null,
            ],
            'revision' => [
                'sessions_completed' => $revisionSessions,
            ],
            'practice' => [
                'duration_seconds' => $practice['total_seconds'],
                'duration_sessions' => $practice['session_count'],
                'ai_checks' => $aiChecks,
                'provenance' => 'automated',
                'is_tajweed' => false,
            ],
            'attendance' => $attendance,
            'assessments' => [
                'ai_wording_checks' => $aiChecks,
                'teacher_tajweed_reviews' => $teacher['count'],
                'teacher_tajweed_average' => $teacher['average'],
                'teacher_provenance' => 'teacher_verified',
                'ai_provenance' => 'automated',
            ],
            'has_signal' => $this->periodHasSignal(
                $assignments,
                $revisionSessions,
                $practice,
                $aiChecks,
                $teacher['count'],
                $attendance,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $assignments
     * @param  array{total_seconds: ?int, session_count: int}  $practice
     * @param  array<string, mixed>  $attendance
     */
    private function periodHasSignal(
        array $assignments,
        int $revisionSessions,
        array $practice,
        int $aiChecks,
        int $teacherReviews,
        array $attendance,
    ): bool {
        if ((int) ($assignments['completed'] ?? 0) > 0) {
            return true;
        }
        if ($revisionSessions > 0) {
            return true;
        }
        if ($practice['total_seconds'] !== null && $practice['total_seconds'] > 0) {
            return true;
        }
        if ($aiChecks > 0) {
            return true;
        }
        if ($teacherReviews > 0) {
            return true;
        }

        return (int) ($attendance['total'] ?? 0) > 0;
    }

    private function revisionSessionCount(User $student, Carbon $from, Carbon $to): int
    {
        return UserSession::query()
            ->where('user_id', $student->id)
            ->where('is_onboarding_example', false)
            ->where('status', UserSessionStatus::Completed->value)
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('ended_at', [$from, $to])
                    ->orWhere(function ($inner) use ($from, $to) {
                        $inner->whereNull('ended_at')
                            ->whereBetween('last_activity_at', [$from, $to]);
                    });
            })
            ->where(function ($mode) {
                $mode->where('memorisation_mode', 'revision')
                    ->orWhere('metadata->config->sessionMode', 'revision')
                    ->orWhere('metadata->config->mode', 'revision')
                    ->orWhere('metadata->session_mode', 'revision');
            })
            ->count();
    }

    /**
     * @return array{total_seconds: ?int, session_count: int}
     */
    private function practiceDuration(User $student, Carbon $from, Carbon $to): array
    {
        $row = UserSession::query()
            ->where('user_id', $student->id)
            ->where('is_onboarding_example', false)
            ->whereIn('status', [
                UserSessionStatus::Completed->value,
                UserSessionStatus::EndedEarly->value,
            ])
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('ended_at', [$from, $to])
                    ->orWhere(function ($inner) use ($from, $to) {
                        $inner->whereNull('ended_at')
                            ->whereBetween('last_activity_at', [$from, $to]);
                    });
            })
            ->whereNotNull('session_duration_seconds')
            ->selectRaw('COALESCE(SUM(session_duration_seconds), 0) as total, COUNT(*) as sessions')
            ->first();

        $sessions = (int) ($row->sessions ?? 0);
        if ($sessions === 0) {
            return ['total_seconds' => null, 'session_count' => 0];
        }

        return [
            'total_seconds' => (int) ($row->total ?? 0),
            'session_count' => $sessions,
        ];
    }

    private function aiCheckCount(User $student, Carbon $from, Carbon $to): int
    {
        return AiReciteAttempt::query()
            ->where('user_id', $student->id)
            ->validWordingCheck()
            ->whereBetween('created_at', [$from, $to])
            ->count();
    }

    /**
     * @return array{count: int, average: ?float}
     */
    private function teacherAssessmentRollup(User $student, Carbon $from, Carbon $to): array
    {
        $scores = TeacherRecitationAssessment::query()
            ->where('student_id', $student->id)
            ->whereHas('attempt', function ($query) use ($student, $from, $to) {
                $query->where('user_id', $student->id)
                    ->validScored()
                    ->whereBetween('created_at', [$from, $to]);
            })
            ->whereNotNull('tajweed_score')
            ->pluck('tajweed_score')
            ->map(fn ($score) => (int) $score);

        if ($scores->isEmpty()) {
            $count = TeacherRecitationAssessment::query()
                ->where('student_id', $student->id)
                ->whereHas('attempt', function ($query) use ($student, $from, $to) {
                    $query->where('user_id', $student->id)
                        ->validScored()
                        ->whereBetween('created_at', [$from, $to]);
                })
                ->count();

            return ['count' => $count, 'average' => null];
        }

        return [
            'count' => $scores->count(),
            'average' => round($scores->avg(), 1),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function attendance(User $student, Carbon $from, Carbon $to): array
    {
        $teacherIds = $this->linkedTeacherIds($student);
        if ($teacherIds === []) {
            return [
                'total' => 0,
                'rate_percent' => null,
                'provenance' => 'teacher_verified',
                'missing' => true,
            ];
        }

        $counts = TeacherAttendanceRecord::query()
            ->where('student_id', $student->id)
            ->whereIn('teacher_id', $teacherIds)
            ->whereBetween('attendance_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');
        $payload = app(TeacherAttendanceService::class)->presentCounts($counts->all());

        return [
            'total' => (int) ($payload['total'] ?? 0),
            'rate_percent' => $payload['rate_percent'] ?? null,
            'provenance' => 'teacher_verified',
            'missing' => (int) ($payload['total'] ?? 0) === 0,
        ];
    }

    /**
     * @return list<int>
     */
    private function linkedTeacherIds(User $student): array
    {
        $ids = collect();
        $groupIds = GroupMembership::query()
            ->where('user_id', $student->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->pluck('learning_group_id');
        if ($groupIds->isNotEmpty()) {
            $ids = $ids->merge(
                GroupMembership::query()
                    ->whereIn('learning_group_id', $groupIds)
                    ->where('membership_role', MembershipRole::Teacher->value)
                    ->where('status', MembershipStatus::Approved->value)
                    ->pluck('user_id')
            );
        }

        $ids = $ids->merge(
            TeacherAssignmentRecipient::query()
                ->where('student_id', $student->id)
                ->whereHas('assignment')
                ->with('assignment:id,teacher_id')
                ->get()
                ->map(fn (TeacherAssignmentRecipient $recipient) => $recipient->assignment?->teacher_id)
        );

        return $ids
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $previous
     * @return array<string, mixed>
     */
    private function comparison(array $current, array $previous): array
    {
        $comparable = (bool) ($previous['has_signal'] ?? false);

        return [
            'comparable' => $comparable,
            'assignments_completed_delta' => $comparable
                ? (int) ($current['assignments']['completed'] ?? 0) - (int) ($previous['assignments']['completed'] ?? 0)
                : null,
            'revision_sessions_delta' => $comparable
                ? (int) ($current['revision']['sessions_completed'] ?? 0) - (int) ($previous['revision']['sessions_completed'] ?? 0)
                : null,
            'practice_duration_delta' => $this->nullableDelta(
                $comparable,
                $current['practice']['duration_seconds'] ?? null,
                $previous['practice']['duration_seconds'] ?? null,
            ),
            'ai_checks_delta' => $comparable
                ? (int) ($current['practice']['ai_checks'] ?? 0) - (int) ($previous['practice']['ai_checks'] ?? 0)
                : null,
            'teacher_reviews_delta' => $comparable
                ? (int) ($current['assessments']['teacher_tajweed_reviews'] ?? 0) - (int) ($previous['assessments']['teacher_tajweed_reviews'] ?? 0)
                : null,
            'attendance_rate_delta' => $this->attendanceRateDelta($comparable, $current['attendance'], $previous['attendance']),
        ];
    }

    /**
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $previous
     */
    private function attendanceRateDelta(bool $comparable, array $current, array $previous): ?int
    {
        if (! $comparable) {
            return null;
        }
        $now = $current['rate_percent'] ?? null;
        $prior = $previous['rate_percent'] ?? null;
        if ($now === null || $prior === null) {
            return null;
        }
        if ((int) ($current['total'] ?? 0) < 1 || (int) ($previous['total'] ?? 0) < 1) {
            return null;
        }

        return (int) $now - (int) $prior;
    }

    private function nullableDelta(bool $comparable, ?int $current, ?int $previous): ?int
    {
        if (! $comparable || $current === null || $previous === null) {
            return null;
        }

        return $current - $previous;
    }

    /**
     * @param  array<string, mixed>  $current
     */
    private function isEmpty(array $current): bool
    {
        return ! ($current['has_signal'] ?? false);
    }
}
