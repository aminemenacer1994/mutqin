<?php

namespace App\Services\Performance;

use App\Enums\AssignmentStatus;
use App\Enums\MushafAnnotationCategory;
use App\Models\AiReciteAttempt;
use App\Models\HifzExaminationAttempt;
use App\Models\MushafAnnotation;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAttendanceRecord;
use App\Models\TeacherRecitationAssessment;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Learning\HomeworkLessonMonitor;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Teacher\StudentHifzProgressService;
use App\Support\AssignmentProgressiveHidingSettings;
use App\Support\PerformanceCategoryResolver;
use App\Support\ScoredAttemptIdentity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Single source of truth for period-based student performance metrics.
 * Composes existing domain services; does not invent scores.
 */
class StudentPerformanceEngine
{
    public function __construct(
        private readonly StudentAccessAuthorizer $access,
        private readonly HomeworkLessonMonitor $homeworkMonitor,
        private readonly StudentHifzProgressService $hifz,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function snapshot(User $teacher, User $student, StudentPerformancePeriod $period): array
    {
        abort_unless($this->access->allows($teacher, $student), 404);

        $from = $period->from;
        $to = $period->to;
        $fromKey = $from->toDateString();
        $toKey = $to->toDateString();
        $hifzPeriod = $this->hifz->period($teacher, $student, $from, $to);

        return [
            'engine_version' => StudentPerformanceMetricCatalog::ENGINE_VERSION,
            'period' => [
                'type' => $period->type,
                'start' => $fromKey,
                'end' => $toKey,
            ],
            'summary' => $this->teacherPeriodSummary($teacher, $student, $fromKey, $toKey),
            'categories' => $this->assignmentCategoryBlocks($teacher, $student, $from, $to, $hifzPeriod),
            'hifz' => $hifzPeriod,
            'homework' => $this->homeworkSnapshot($teacher, $student, $from, $to, $period->type),
            'coaching' => $this->teacherCoachingMarks($teacher, $student, $from, $to),
            'hifz_examinations' => $this->hifzExaminationResults($student, $from, $to),
            'progressive_hiding' => $this->progressiveHidingUsage($teacher, $student, $from, $to),
            'metric_definitions' => StudentPerformanceMetricCatalog::definitions(),
            'provenance' => StudentPerformanceMetricCatalog::provenanceLegend(),
        ];
    }

    /**
     * Teacher-scoped period summary (matches live teacher report endpoints).
     *
     * @return array<string, mixed>
     */
    public function teacherPeriodSummary(User $teacher, User $student, ?string $from, ?string $to): array
    {
        abort_unless($this->access->allows($teacher, $student), 404);

        $wording = $this->wordingMatch($student, $from, $to);
        $attempts = $wording['attempts'];

        $sessions = UserSession::query()->where('user_id', $student->id)
            ->where('is_onboarding_example', false)
            ->when($from, fn (Builder $query) => $query->whereDate('last_activity_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('last_activity_at', '<=', $to))
            ->count();

        $tasks = TeacherAssignmentRecipient::query()->where('student_id', $student->id)
            ->whereHas('assignment', function (Builder $query) use ($teacher, $from, $to) {
                $query->where('teacher_id', $teacher->id)
                    ->when($from, fn (Builder $query) => $query->whereDate('created_at', '>=', $from))
                    ->when($to, fn (Builder $query) => $query->whereDate('created_at', '<=', $to));
            })->count();

        $teacherScores = $this->teacherTajweedScores($teacher, $student, $from, $to);
        $attendance = $this->attendanceBreakdown($teacher, $student, $from, $to);

        $chartEnd = $to ? Carbon::parse($to)->endOfDay() : now();
        $chartStart = $from ? Carbon::parse($from)->startOfDay() : $chartEnd->copy()->subDays(29)->startOfDay();
        $chartDays = max(1, $chartStart->diffInDays($chartEnd) + 1);

        return [
            'from' => $from,
            'to' => $to,
            'sessions_recorded' => $sessions,
            'scored_checks' => $attempts->count(),
            'ai_word_match_average' => $wording['average'],
            'teacher_tajweed_average' => $teacherScores['average'],
            'teacher_tajweed_count' => $teacherScores['count'],
            'tasks_assigned' => $tasks,
            'attendance' => $attendance,
            'activity_chart' => $this->activityChart($student->id, $chartStart, $chartDays),
            'missing_data' => [
                'wording' => $attempts->count() < StudentPerformanceMetricCatalog::MIN_SCORED_WORDING_CHECKS,
                'teacher_tajweed' => $teacherScores['count'] < StudentPerformanceMetricCatalog::MIN_TEACHER_TAJWEED_CHECKS,
                'attendance' => ($attendance['total'] ?? 0) === 0,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $hifzPeriod
     * @return array<string, array<string, mixed>>
     */
    public function assignmentCategoryBlocks(
        User $teacher,
        User $student,
        Carbon $from,
        Carbon $to,
        array $hifzPeriod = [],
    ): array {
        $recipients = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereHas('assignment', function (Builder $query) use ($teacher, $from, $to) {
                $query->where('teacher_id', $teacher->id)
                    ->where(function (Builder $window) use ($from, $to) {
                        $window->whereBetween('created_at', [$from, $to])
                            ->orWhereBetween('due_at', [$from, $to]);
                    });
            })
            ->with('assignment:id,activity,hifz_category,surah_number,ayah_start,ayah_end,due_at')
            ->get();

        $blocks = [];
        foreach (PerformanceCategoryResolver::REPORT_CATEGORY_KEYS as $key) {
            $blocks[$key] = $this->emptyCategoryBlock($key);
        }

        foreach ($recipients as $recipient) {
            $bucket = PerformanceCategoryResolver::forRecipient($recipient);
            if ($bucket === null || ! isset($blocks[$bucket])) {
                continue;
            }
            $status = $recipient->status instanceof AssignmentStatus
                ? $recipient->status->value
                : (string) $recipient->status;
            $blocks[$bucket]['assigned']++;
            if ($status === AssignmentStatus::Completed->value) {
                $blocks[$bucket]['completed']++;
            }
            $due = $recipient->assignment?->due_at;
            if (in_array($status, [AssignmentStatus::Pending->value, AssignmentStatus::InProgress->value], true)
                && $due !== null && $due->lte($to)) {
                $blocks[$bucket]['open']++;
            }
        }

        foreach ($blocks as $key => &$block) {
            $assigned = (int) $block['assigned'];
            $block['completion_percent'] = $assigned >= StudentPerformanceMetricCatalog::MIN_ASSIGNMENTS_FOR_COMPLETION_RATE
                ? (int) round(100 * (int) $block['completed'] / $assigned)
                : null;
            $block['denominator'] = 'tasks_in_period';
            $block['missing_data'] = $assigned === 0;
        }
        unset($block);

        $blocks['tajweed'] = array_merge(
            $blocks['tajweed'],
            $this->tajweedCategoryExtras($teacher, $student, $from, $to),
        );
        $blocks['memorisation'] = array_merge(
            $blocks['memorisation'],
            $this->memorisationCategoryExtras($blocks['sabaq'], $hifzPeriod),
        );

        $wording = $this->wordingMatch($student, $from->toDateString(), $to->toDateString());
        foreach (['sabaq', 'sabqi', 'manzil', 'nazra'] as $key) {
            if (($blocks[$key]['assigned'] ?? 0) > 0) {
                $blocks[$key]['ai_word_match_average'] = $wording['average'];
                $blocks[$key]['ai_word_match_count'] = $wording['attempts']->count();
                $blocks[$key]['provenance'] = ['teacher_verified', 'automated'];
            }
        }

        return $blocks;
    }

    /**
     * @return array{average: ?float, attempts: Collection<int, AiReciteAttempt>}
     */
    public function wordingMatch(User $student, ?string $from, ?string $to): array
    {
        $query = AiReciteAttempt::query()->validScored()->where('user_id', $student->id);
        if ($from) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to) {
            $query->whereDate('created_at', '<=', $to);
        }

        $attempts = ScoredAttemptIdentity::unique($query->get());

        return [
            'average' => $attempts->isEmpty() ? null : round((float) $attempts->avg('accuracy_percent'), 1),
            'attempts' => $attempts,
        ];
    }

    /**
     * @return array{average: ?float, count: int}
     */
    private function teacherTajweedScores(User $teacher, User $student, ?string $from, ?string $to): array
    {
        $assessmentAttemptIds = AiReciteAttempt::query()->where('user_id', $student->id)
            ->when($from, fn (Builder $query) => $query->whereDate('created_at', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('created_at', '<=', $to))
            ->pluck('id');

        $scores = TeacherRecitationAssessment::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->whereIn('ai_recite_attempt_id', $assessmentAttemptIds)
            ->whereNotNull('tajweed_score')
            ->pluck('tajweed_score');

        return [
            'count' => $scores->count(),
            'average' => $scores->isEmpty() ? null : round((float) $scores->avg(), 1),
        ];
    }

    /**
     * @return array<string, int|null>
     */
    private function attendanceBreakdown(User $teacher, User $student, ?string $from, ?string $to): array
    {
        $attendanceCounts = TeacherAttendanceRecord::query()->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->whereIn('learning_group_id', $this->access->teacherGroupIds($teacher))
            ->when($from, fn (Builder $query) => $query->whereDate('attendance_date', '>=', $from))
            ->when($to, fn (Builder $query) => $query->whereDate('attendance_date', '<=', $to))
            ->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')
            ->map(fn ($count) => (int) $count)
            ->all();

        $present = (int) ($attendanceCounts['present'] ?? 0);
        $absent = (int) ($attendanceCounts['absent'] ?? 0);
        $late = (int) ($attendanceCounts['late'] ?? 0);
        $excused = (int) ($attendanceCounts['excused'] ?? 0);
        $attendanceTotal = $present + $absent + $late + $excused;

        return [
            'present' => $present,
            'absent' => $absent,
            'late' => $late,
            'excused' => $excused,
            'total' => $attendanceTotal,
            'rate_percent' => $attendanceTotal > 0 ? (int) round(100 * ($present + $late) / $attendanceTotal) : null,
            'denominator' => 'marked_lessons',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function homeworkSnapshot(User $teacher, User $student, Carbon $from, Carbon $to, string $periodType): array
    {
        $cadence = $periodType === 'month' ? 'month' : 'week';
        $snapshots = $this->homeworkMonitor->forStudentsInWindow(
            [(int) $student->id],
            (int) $teacher->id,
            $from,
            $to,
            (string) config('app.timezone', 'UTC'),
            $cadence,
        );
        $row = $snapshots[(int) $student->id] ?? [];

        return [
            'revision_consistency' => $row['revision_consistency'] ?? null,
            'categories' => is_array($row['categories'] ?? null) ? $row['categories'] : [],
            'completion' => $this->hifz->assignmentCompletion($student, $from, $to, (int) $teacher->id),
            'denominator' => 'revision_tasks_due',
            'missing_data' => ($row['revision_consistency'] ?? null) === null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function teacherCoachingMarks(User $teacher, User $student, Carbon $from, Carbon $to): array
    {
        $makharij = MushafAnnotation::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('category', MushafAnnotationCategory::Makharij->value)
            ->where('is_draft', false)
            ->where('is_published', true)
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $tajweedMarks = MushafAnnotation::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('category', MushafAnnotationCategory::Tajweed->value)
            ->where('is_draft', false)
            ->where('is_published', true)
            ->whereBetween('created_at', [$from, $to])
            ->count();

        return [
            'makharij_mark_count' => $makharij,
            'tajweed_mark_count' => $tajweedMarks,
            'evidence' => ($makharij + $tajweedMarks) > 0 ? 'teacher_verified' : 'unassessed',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function hifzExaminationResults(User $student, Carbon $from, Carbon $to): array
    {
        return HifzExaminationAttempt::query()
            ->where('student_id', $student->id)
            ->whereNotNull('submitted_at')
            ->whereBetween('submitted_at', [$from, $to])
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(function (HifzExaminationAttempt $attempt) {
                $total = max(0, (int) $attempt->question_count);
                $done = max(0, (int) $attempt->completed_question_count);

                return [
                    'attempt_id' => (int) $attempt->id,
                    'submitted_at' => $attempt->submitted_at?->toIso8601String(),
                    'question_count' => $total,
                    'completed_question_count' => $done,
                    'completion_percent' => $total > 0 ? (int) round(100 * $done / $total) : null,
                    'evidence' => 'teacher_verified',
                ];
            })
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function progressiveHidingUsage(User $teacher, User $student, Carbon $from, Carbon $to): array
    {
        $assignments = TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->whereBetween('created_at', [$from, $to])
            ->whereHas('recipients', fn (Builder $query) => $query->where('student_id', $student->id))
            ->get(['id', 'session_settings']);

        $levels = [];
        $enabled = 0;
        foreach ($assignments as $assignment) {
            $settings = is_array($assignment->session_settings) ? $assignment->session_settings : [];
            if (! AssignmentProgressiveHidingSettings::isEnabled($settings)) {
                continue;
            }
            $enabled++;
            $hiding = AssignmentProgressiveHidingSettings::sanitize(
                is_array($settings['progressive_hiding'] ?? null) ? $settings['progressive_hiding'] : null,
            );
            $percent = (int) ($hiding['starting_visibility_percent'] ?? 100);
            $levels[(string) $percent] = ($levels[(string) $percent] ?? 0) + 1;
        }

        ksort($levels, SORT_NUMERIC);

        return [
            'assignments_with_hiding' => $enabled,
            'starting_visibility_levels' => $levels,
            'evidence' => $enabled > 0 ? 'teacher_verified' : 'unassessed',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tajweedCategoryExtras(User $teacher, User $student, Carbon $from, Carbon $to): array
    {
        $scores = $this->teacherTajweedScores($teacher, $student, $from->toDateString(), $to->toDateString());

        return [
            'teacher_assessed_count' => $scores['count'],
            'teacher_tajweed_average' => $scores['average'],
            'evidence' => $scores['count'] > 0 ? 'teacher_verified' : 'unassessed',
            'missing_data' => $scores['count'] < StudentPerformanceMetricCatalog::MIN_TEACHER_TAJWEED_CHECKS,
        ];
    }

    /**
     * @param  array<string, mixed>  $sabaq
     * @param  array<string, mixed>  $hifzPeriod
     * @return array<string, mixed>
     */
    private function memorisationCategoryExtras(array $sabaq, array $hifzPeriod): array
    {
        $newly = (int) ($hifzPeriod['newly_memorised_ayahs'] ?? 0);
        $validated = (int) ($sabaq['completed'] ?? 0);
        $retention = is_array($hifzPeriod['revision'] ?? null) ? $hifzPeriod['revision'] : [];

        return [
            'newly_memorised_ayahs' => $newly,
            'validated_sabaq_completed' => $validated,
            'memorisation_retention_percent' => $retention['percent'] ?? null,
            'evidence' => $newly > 0 || $validated > 0 ? 'teacher_verified' : 'unassessed',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyCategoryBlock(string $key): array
    {
        return [
            'key' => $key,
            'assigned' => 0,
            'completed' => 0,
            'open' => 0,
            'completion_percent' => null,
            'denominator' => 'tasks_in_period',
            'evidence' => in_array($key, ['tajweed', 'memorisation'], true) ? 'unassessed' : 'teacher_verified',
            'ai_word_match_average' => null,
            'ai_word_match_count' => 0,
            'teacher_assessed_count' => 0,
            'teacher_tajweed_average' => null,
            'missing_data' => true,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function activityChart(int $studentId, Carbon $start, int $days): array
    {
        $counts = [];
        $sessions = UserSession::query()
            ->where('user_id', $studentId)
            ->where('is_onboarding_example', false)
            ->where('last_activity_at', '>=', $start)
            ->get(['last_activity_at']);
        foreach ($sessions as $session) {
            if ($session->last_activity_at === null) {
                continue;
            }
            $key = $session->last_activity_at->toDateString();
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        $points = [];
        $total = 0;
        for ($offset = 0; $offset < $days; $offset++) {
            $date = $start->copy()->addDays($offset)->toDateString();
            $value = (int) ($counts[$date] ?? 0);
            $total += $value;
            $points[] = ['date' => $date, 'sessions' => $value];
        }

        return [
            'days' => $days,
            'metric' => 'practice_sessions',
            'points' => $points,
            'total' => $total,
            'is_empty' => $total === 0,
        ];
    }
}
