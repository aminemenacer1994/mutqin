<?php

namespace App\Services\Teacher;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\TeacherAttendanceRecord;
use App\Models\TeacherLesson;
use App\Models\User;
use App\Support\ProfileAvatar;
use App\Services\Learning\LearningTaskNotifier;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Support\TeacherOverviewCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TeacherAttendanceService
{
    public const STATUSES = ['present', 'absent', 'late', 'excused'];

    public const NOTES_MAX = 500;

    public function __construct(private readonly StudentAccessAuthorizer $access) {}

    /** @return array<string, mixed> */
    public function week(User $teacher, ?int $groupId, ?string $weekStart, ?int $studentId = null): array
    {
        $start = $weekStart ? Carbon::parse($weekStart)->startOfWeek(Carbon::MONDAY) : now()->startOfWeek(Carbon::MONDAY);
        $end = $start->copy()->addDays(6);

        return $this->register($teacher, $groupId, $start, $end, $start->toDateString(), $studentId);
    }

    /** @return array<string, mixed> */
    public function month(User $teacher, ?int $groupId, ?string $month, ?int $studentId = null): array
    {
        $monthStart = $month ? Carbon::parse($month.'-01')->startOfMonth() : now()->startOfMonth();
        $monthEnd = $monthStart->copy()->endOfMonth();
        $start = $monthStart->copy()->startOfWeek(Carbon::MONDAY);
        $end = $monthEnd->copy()->startOfWeek(Carbon::MONDAY)->addDays(6);

        return $this->register($teacher, $groupId, $start, $end, $monthStart->toDateString(), $studentId, $monthStart, $monthEnd);
    }

    /** @return array<string, mixed> */
    private function register(
        User $teacher,
        ?int $groupId,
        Carbon $start,
        Carbon $end,
        string $rangeStart,
        ?int $studentId = null,
        ?Carbon $summaryStart = null,
        ?Carbon $summaryEnd = null,
    ): array {
        $summaryStart ??= $start;
        $summaryEnd ??= $end;

        $groups = LearningGroup::query()
            ->whereIn('id', $this->access->teacherGroupIds($teacher))
            ->orderBy('name')
            ->get(['id', 'name']);
        $group = $groupId === null ? $groups->first() : $groups->firstWhere('id', $groupId);
        if ($groupId !== null) {
            abort_unless($group, 404);
        }
        $days = [];
        for ($cursor = $start->copy(); $cursor->lte($end); $cursor->addDay()) {
            $days[] = $cursor->toDateString();
        }

        if (! $group) {
            return [
                'groups' => [],
                'group_id' => null,
                'week_start' => $rangeStart,
                'month' => $summaryStart->format('Y-m'),
                'days' => $days,
                'source' => 'teacher_recorded',
                'students' => [],
                'student_id' => $studentId,
                'summary' => array_merge($this->presentCounts([]), ['source' => 'teacher_recorded']),
                'lessons' => [],
            ];
        }

        $authorized = $this->access->authorizedStudentIds($teacher);
        $studentIds = GroupMembership::query()
            ->where('learning_group_id', $group->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->whereIn('user_id', $authorized)
            ->when($studentId !== null, fn (Builder $query) => $query->where('user_id', $studentId))
            ->pluck('user_id');

        if ($studentId !== null && $studentIds->isEmpty()) {
            abort(404);
        }

        $records = TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->where('learning_group_id', $group->id)
            ->whereIn('student_id', $studentIds)
            ->whereDate('attendance_date', '>=', $start->toDateString())
            ->whereDate('attendance_date', '<=', $end->toDateString())
            ->get()
            ->groupBy('student_id');

        $statusTotals = ['present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0];
        foreach ($records as $rows) {
            foreach ($rows as $record) {
                $recordDate = $record->attendance_date;
                if ($recordDate->lt($summaryStart) || $recordDate->gt($summaryEnd)) {
                    continue;
                }
                if (isset($statusTotals[$record->status])) {
                    $statusTotals[$record->status]++;
                }
            }
        }

        return [
            'groups' => $groups->map(fn (LearningGroup $row) => ['id' => (int) $row->id, 'name' => $row->name])->all(),
            'group_id' => (int) $group->id,
            'week_start' => $rangeStart,
            'month' => $summaryStart->format('Y-m'),
            'days' => $days,
            'source' => 'teacher_recorded',
            'student_id' => $studentId,
            'summary' => array_merge($this->presentCounts($statusTotals), ['source' => 'teacher_recorded']),
            'lessons' => $this->lessonsBetween($teacher, (int) $group->id, $start, $end),
            'students' => User::query()->whereIn('id', $studentIds)->orderBy('name')->get()
                ->map(function (User $student) use ($records) {
                    $studentRows = $records->get((int) $student->id) ?: $records->get((string) $student->id) ?: collect();

                    return ProfileAvatar::mergeIntoUserArray([
                        'id' => (int) $student->id,
                        'name' => $student->name,
                        'attendance_source' => 'teacher_recorded',
                        'attendance' => $studentRows->mapWithKeys(
                            fn (TeacherAttendanceRecord $record) => [$record->attendance_date->toDateString() => $record->status]
                        )->all(),
                        'notes' => $studentRows->mapWithKeys(
                            fn (TeacherAttendanceRecord $record) => [$record->attendance_date->toDateString() => $record->notes]
                        )->filter(fn ($note) => filled($note))->all(),
                    ], $student);
                })->all(),
        ];
    }

    public function schedule(User $teacher, LearningGroup $group, string $date, ?string $title = null): TeacherLesson
    {
        abort_unless($this->access->teacherGroupIds($teacher)->contains((int) $group->id), 404);

        $existing = TeacherLesson::query()
            ->where('teacher_id', $teacher->id)
            ->where('learning_group_id', $group->id)
            ->whereDate('lesson_date', $date)
            ->first();
        $lesson = $existing ?: new TeacherLesson;
        $trimmed = trim((string) $title);
        $lesson->forceFill([
            'teacher_id' => $teacher->id,
            'learning_group_id' => $group->id,
            'lesson_date' => $date,
            'title' => $trimmed === '' ? ($existing?->title) : mb_substr($trimmed, 0, 120),
        ])->save();

        $studentIds = GroupMembership::query()
            ->where('learning_group_id', $group->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->pluck('user_id');
        app(LearningTaskNotifier::class)->lessonScheduled($lesson, $studentIds);

        return $lesson->fresh();
    }

    /**
     * @return list<array{id: int, date: string, title: string|null, group_id: int}>
     */
    private function lessonsBetween(User $teacher, int $groupId, Carbon $start, Carbon $end): array
    {
        return TeacherLesson::query()
            ->where('teacher_id', $teacher->id)
            ->where('learning_group_id', $groupId)
            ->whereDate('lesson_date', '>=', $start->toDateString())
            ->whereDate('lesson_date', '<=', $end->toDateString())
            ->orderBy('lesson_date')
            ->get()
            ->map(fn (TeacherLesson $lesson) => [
                'id' => (int) $lesson->id,
                'date' => $lesson->lesson_date->toDateString(),
                'title' => $lesson->title,
                'group_id' => (int) $lesson->learning_group_id,
            ])->all();
    }

    public function setStatus(User $teacher, LearningGroup $group, User $student, string $date, string $status, ?string $notes = null): ?TeacherAttendanceRecord
    {
        abort_unless($this->access->teacherGroupIds($teacher)->contains((int) $group->id)
            && $this->access->allows($teacher, $student)
            && GroupMembership::query()->where('learning_group_id', $group->id)
                ->where('user_id', $student->id)
                ->where('membership_role', MembershipRole::Student->value)
                ->where('status', MembershipStatus::Approved->value)->exists(), 404);

        $key = [
            'teacher_id' => $teacher->id,
            'learning_group_id' => $group->id,
            'student_id' => $student->id,
            'attendance_date' => $date,
        ];
        $existing = TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->where('learning_group_id', $group->id)
            ->where('student_id', $student->id)
            ->whereDate('attendance_date', $date);

        if ($status === 'clear') {
            $existing->delete();
            TeacherOverviewCache::forget((int) $teacher->id);

            return null;
        }

        abort_unless(in_array($status, self::STATUSES, true), 422);

        $record = $existing->first() ?: new TeacherAttendanceRecord;
        $payload = $key + ['status' => $status];
        if ($notes !== null) {
            $trimmed = trim($notes);
            $payload['notes'] = $trimmed === '' ? null : mb_substr($trimmed, 0, self::NOTES_MAX);
        }
        $record->forceFill($payload)->save();

        TeacherOverviewCache::forget((int) $teacher->id);

        $fresh = $record->fresh();
        if ($fresh instanceof TeacherAttendanceRecord) {
            app(\App\Services\Parent\ParentNoticeService::class)->attendanceException($student, $fresh);
            if (! \App\Services\TeacherBeta\TeacherBetaEventRecorder::isDemoStudent($student)) {
                try {
                    app(\App\Services\TeacherBeta\TeacherBetaEventRecorder::class)
                        ->attendanceSaved($teacher, (int) $group->id, $date);
                } catch (\Throwable $error) {
                    report($error);
                }
            }
        }

        return $fresh;
    }

    /**
     * @param  list<int>  $studentIds
     * @return list<array{student_id: int, status: string, notes: string|null}>
     */
    public function bulkSetStatus(User $teacher, LearningGroup $group, string $date, string $status, array $studentIds): array
    {
        abort_unless(in_array($status, self::STATUSES, true), 422);
        abort_unless($this->access->teacherGroupIds($teacher)->contains((int) $group->id), 404);

        $authorized = $this->access->authorizedStudentIds($teacher);
        $roster = GroupMembership::query()
            ->where('learning_group_id', $group->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->whereIn('user_id', $authorized)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id);

        $studentIds = collect($studentIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0 && $roster->contains($id))
            ->unique()
            ->values()
            ->all();
        if ($studentIds === []) {
            return [];
        }

        $saved = DB::transaction(function () use ($teacher, $group, $date, $status, $studentIds) {
            $rows = [];
            foreach ($studentIds as $studentId) {
                $student = User::query()->findOrFail($studentId);
                $record = $this->setStatus($teacher, $group, $student, $date, $status);
                $rows[] = [
                    'student_id' => $studentId,
                    'status' => $status,
                    'notes' => $record?->notes,
                ];
            }

            return $rows;
        });

        return $saved;
    }

    public function unmarkedTodayCount(User $teacher): int
    {
        $today = now()->toDateString();
        $groupIds = $this->access->teacherGroupIds($teacher);
        if ($groupIds->isEmpty()) {
            return 0;
        }

        $total = 0;
        foreach ($groupIds as $groupId) {
            $authorized = $this->access->authorizedStudentIds($teacher);
            $roster = GroupMembership::query()
                ->where('learning_group_id', $groupId)
                ->where('membership_role', MembershipRole::Student->value)
                ->where('status', MembershipStatus::Approved->value)
                ->whereIn('user_id', $authorized)
                ->pluck('user_id');
            if ($roster->isEmpty()) {
                continue;
            }
            $marked = TeacherAttendanceRecord::query()
                ->where('teacher_id', $teacher->id)
                ->where('learning_group_id', $groupId)
                ->whereIn('student_id', $roster)
                ->whereDate('attendance_date', $today)
                ->count();
            $total += max(0, $roster->count() - $marked);
        }

        return $total;
    }

    /**
     * Native widget: today's register completion for one class (defaults to first class).
     *
     * @return array<string, mixed>
     */
    public function widgetTodayRegister(User $teacher, ?int $learningGroupId = null): array
    {
        $today = now()->toDateString();
        $groups = LearningGroup::query()
            ->whereIn('id', $this->access->teacherGroupIds($teacher))
            ->orderBy('name')
            ->get(['id', 'name']);
        $classes = $groups->map(fn (LearningGroup $group) => [
            'id' => (int) $group->id,
            'name' => $group->name,
        ])->all();

        if ($groups->isEmpty()) {
            return [
                'no_groups' => true,
                'learning_group_id' => null,
                'classes' => [],
                'attendance_date' => $today,
                'roster_total' => 0,
                'marked_total' => 0,
                'unmarked_total' => 0,
                'unregistered_students' => [],
            ];
        }

        $group = $learningGroupId !== null && $learningGroupId > 0
            ? $groups->firstWhere('id', $learningGroupId)
            : $groups->first();
        if ($group === null) {
            return [
                'learning_group_id' => $learningGroupId,
                'classes' => $classes,
                'attendance_date' => $today,
                'roster_total' => 0,
                'marked_total' => 0,
                'unmarked_total' => 0,
                'unregistered_students' => [],
            ];
        }

        $authorized = $this->access->authorizedStudentIds($teacher);
        $rosterIds = GroupMembership::query()
            ->where('learning_group_id', $group->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->whereIn('user_id', $authorized)
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $markedByStudent = TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->where('learning_group_id', $group->id)
            ->whereIn('student_id', $rosterIds)
            ->whereDate('attendance_date', $today)
            ->pluck('status', 'student_id');

        $unregistered = [];
        foreach ($rosterIds as $studentId) {
            if ($markedByStudent->has($studentId)) {
                continue;
            }
            $unregistered[] = ['student_id' => $studentId];
        }

        if ($unregistered !== []) {
            $names = User::query()->whereIn('id', array_column($unregistered, 'student_id'))->pluck('name', 'id');
            $unregistered = array_map(function (array $row) use ($names) {
                $id = (int) $row['student_id'];

                return [
                    'student_id' => $id,
                    'student_name' => $names->get($id),
                ];
            }, $unregistered);
        }

        $markedTotal = $markedByStudent->count();
        $rosterTotal = count($rosterIds);

        return [
            'learning_group_id' => (int) $group->id,
            'classes' => $classes,
            'attendance_date' => $today,
            'roster_total' => $rosterTotal,
            'marked_total' => $markedTotal,
            'unmarked_total' => max(0, $rosterTotal - $markedTotal),
            'unregistered_students' => array_slice($unregistered, 0, 8),
        ];
    }

    /**
     * @return array{
     *   counts: array{present: int, absent: int, late: int, excused: int},
     *   total: int,
     *   rate_percent: int|null,
     *   history: list<array{date: string, status: string, group: string, notes: string|null, source: string}>,
     *   source: string
     * }
     */
    public function summaryForStudent(User $teacher, User $student, ?string $from = null, ?string $to = null, ?int $groupId = null, int $historyLimit = 14): array
    {
        abort_unless($this->access->allowsHistorical($teacher, $student), 404);

        $groupIds = $this->access->teacherGroupIds($teacher);
        if ($groupId !== null) {
            abort_unless($groupIds->contains($groupId), 404);
            $groupIds = collect([$groupId]);
        }

        $query = TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->whereIn('learning_group_id', $groupIds)
            ->when($from, fn (Builder $builder) => $builder->whereDate('attendance_date', '>=', $from))
            ->when($to, fn (Builder $builder) => $builder->whereDate('attendance_date', '<=', $to));

        $counts = (clone $query)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $present = (int) ($counts['present'] ?? 0);
        $absent = (int) ($counts['absent'] ?? 0);
        $late = (int) ($counts['late'] ?? 0);
        $excused = (int) ($counts['excused'] ?? 0);
        $total = $present + $absent + $late + $excused;

        $history = (clone $query)
            ->with('learningGroup:id,name')
            ->orderByDesc('attendance_date')
            ->limit(max(1, min($historyLimit, 120)))
            ->get()
            ->map(fn (TeacherAttendanceRecord $record) => $this->presentHistoryRow($record))
            ->all();

        return [
            'counts' => [
                'present' => $present,
                'absent' => $absent,
                'late' => $late,
                'excused' => $excused,
            ],
            'total' => $total,
            'rate_percent' => $this->ratePercent($present, $late, $total),
            'history' => $history,
            'source' => 'teacher_recorded',
        ];
    }

    /**
     * Compact learner-facing summary across teachers who recorded attendance for this student.
     * Returns null when no recorded rows exist so unused attendance stays hidden.
     *
     * @return array<string, mixed>|null
     */
    public function learnerSummary(User $student): ?array
    {
        $records = TeacherAttendanceRecord::query()
            ->where('student_id', $student->id)
            ->with('learningGroup:id,name')
            ->orderByDesc('attendance_date')
            ->get();

        if ($records->isEmpty()) {
            return null;
        }

        $counts = [
            'present' => 0,
            'absent' => 0,
            'late' => 0,
            'excused' => 0,
        ];
        foreach ($records as $record) {
            if (isset($counts[$record->status])) {
                $counts[$record->status]++;
            }
        }
        $total = array_sum($counts);

        return [
            'counts' => $counts,
            'total' => $total,
            'rate_percent' => $this->ratePercent($counts['present'], $counts['late'], $total),
            'recent' => $records->take(5)->map(fn (TeacherAttendanceRecord $record) => $this->presentHistoryRow($record))->values()->all(),
            'source' => 'teacher_recorded',
        ];
    }

    /**
     * @return list<array{date: string, status: string, group: string, notes: string|null, source: string}>
     */
    public function recentForStudent(User $teacher, User $student): array
    {
        return TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->whereIn('learning_group_id', $this->access->teacherGroupIds($teacher))
            ->with('learningGroup:id,name')
            ->orderByDesc('attendance_date')
            ->limit(14)
            ->get()
            ->map(fn (TeacherAttendanceRecord $record) => $this->presentHistoryRow($record))
            ->all();
    }

    /**
     * Profile overview payload: recent history + overall rate from all recorded lessons.
     *
     * @return array{history: list<array{date: string, status: string, group: string, notes: string|null, source: string}>, rate_percent: int|null, total: int, counts: array{present: int, absent: int, late: int, excused: int}, source: string}
     */
    public function profileForStudent(User $teacher, User $student): array
    {
        $summary = $this->summaryForStudent($teacher, $student, historyLimit: 60);

        return [
            'history' => $summary['history'],
            'rate_percent' => $summary['rate_percent'],
            'total' => $summary['total'],
            'counts' => $summary['counts'],
            'source' => 'teacher_recorded',
        ];
    }

    /**
     * @return array{date: string, status: string, group: string, notes: string|null, source: string}
     */
    private function presentHistoryRow(TeacherAttendanceRecord $record): array
    {
        return [
            'date' => $record->attendance_date->toDateString(),
            'status' => $record->status,
            'group' => $record->learningGroup?->name ?: '',
            'notes' => $record->notes,
            'source' => 'teacher_recorded',
        ];
    }

    private function ratePercent(int $present, int $late, int $total): ?int
    {
        if ($total <= 0) {
            return null;
        }

        return (int) round(100 * ($present + $late) / $total);
    }

    /**
     * @param  array<string, int|string>  $countsByStatus
     * @return array{present: int, absent: int, late: int, excused: int, total: int, rate_percent: int|null}
     */
    public function presentCounts(array $countsByStatus): array
    {
        $present = (int) ($countsByStatus['present'] ?? 0);
        $absent = (int) ($countsByStatus['absent'] ?? 0);
        $late = (int) ($countsByStatus['late'] ?? 0);
        $excused = (int) ($countsByStatus['excused'] ?? 0);
        $total = $present + $absent + $late + $excused;

        return [
            'present' => $present,
            'absent' => $absent,
            'late' => $late,
            'excused' => $excused,
            'total' => $total,
            'rate_percent' => $this->ratePercent($present, $late, $total),
        ];
    }
}
