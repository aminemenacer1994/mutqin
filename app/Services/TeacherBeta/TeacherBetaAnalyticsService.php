<?php

namespace App\Services\TeacherBeta;

use App\Enums\AccountRole;
use App\Enums\AssignmentStatus;
use App\Models\Feedback;
use App\Models\MemorisationAssessment;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAttendanceRecord;
use App\Models\User;
use App\Support\TeacherBeta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Internal beta observability report. Dates are Europe/London calendar days.
 * Demo teachers, sample students, and demo homework are excluded.
 */
final class TeacherBetaAnalyticsService
{
    public const TIMEZONE = 'Europe/London';

    /**
     * @return array<string, mixed>
     */
    public function report(?Carbon $from = null, ?Carbon $to = null): array
    {
        $today = now(self::TIMEZONE)->startOfDay();
        $to = ($to ?? $today)->copy()->timezone(self::TIMEZONE)->startOfDay();
        $from = ($from ?? $to->copy()->subDays(29))->copy()->timezone(self::TIMEZONE)->startOfDay();
        if ($from->gt($to)) {
            [$from, $to] = [$to->copy(), $from->copy()];
        }

        $rangeStart = $from->copy()->timezone('UTC');
        $rangeEnd = $to->copy()->timezone(self::TIMEZONE)->endOfDay()->timezone('UTC');
        $weekStart = now(self::TIMEZONE)->subDays(6)->startOfDay()->timezone('UTC');

        $teachers = $this->programTeachers();
        $teacherIds = $teachers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $demoStudentIds = $this->demoStudentIds();
        $realStudentIdsByTeacher = $this->realStudentIdsByTeacher($teachers, $demoStudentIds);

        $invitedTeachers = $teachers->filter(
            fn (User $teacher) => $teacher->created_at !== null
                && $teacher->created_at->betweenIncluded($rangeStart, $rangeEnd)
        );
        $invitedIds = $invitedTeachers->pluck('id')->map(fn ($id) => (int) $id)->all();

        $registered = $invitedTeachers->filter(fn (User $teacher) => $teacher->email_verified_at !== null)->count();
        $activatedIds = [];
        foreach ($invitedIds as $teacherId) {
            if (($realStudentIdsByTeacher[$teacherId] ?? []) !== []) {
                $activatedIds[] = $teacherId;
            }
        }

        $reviewedTeacherIds = $this->teachersWithReviewedWork($teacherIds, $demoStudentIds, $rangeStart, $rangeEnd);
        $activeIds = $this->teachersWithMeaningfulAction($teacherIds, $demoStudentIds, $weekStart, now());

        $ai = $this->aiUsage($teachers, $demoStudentIds, $rangeStart, $rangeEnd);
        $cost = $this->estimatedCost($ai['completed'] + $ai['failed']);

        return [
            'timezone' => self::TIMEZONE,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'generated_at' => now()->toIso8601String(),
            'definitions' => $this->definitions(),
            'metrics' => [
                'invited' => $invitedTeachers->count(),
                'registered' => $registered,
                'activated' => count($activatedIds),
                'active_this_week' => count($activeIds),
                'estimated_ai_cost' => $cost,
            ],
            'funnel' => [
                'invited' => $invitedTeachers->count(),
                'registered' => $registered,
                'student_added' => count($activatedIds),
                'work_reviewed' => count(array_values(array_intersect($invitedIds, $reviewedTeacherIds))),
            ],
            'retention' => $this->retention($teachers, $demoStudentIds, $from, $to),
            'health' => [
                'reviews' => $this->reviewVolume($teacherIds, $demoStudentIds, $rangeStart, $rangeEnd),
                'ai_completed' => $ai['completed'],
                'ai_failures' => $ai['failed'],
                'open_feedback' => $this->openFeedbackCount($teacherIds),
                'backup' => $this->backupStatus(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function definitions(): array
    {
        return [
            'timezone' => 'Europe/London calendar days. Stored timestamps remain UTC.',
            'invited' => 'Program teachers whose account was created in the selected dates. Private-beta invitations were replaced by open teacher registration, so invited equals accounts granted access.',
            'registered' => 'Invited teachers with a verified email.',
            'activated' => 'Invited teachers who have added at least one real student. Sample classroom students do not count.',
            'active_this_week' => 'Program teachers with a meaningful teaching action in the rolling last 7 London days: real student added, assignment created/submitted/reviewed, attendance saved, or AI assessment completed/failed. Page views and last login do not count.',
            'retention' => 'A teacher is retained at day 7 or 14 when they perform a meaningful teaching action in that later window after the registration cohort week. Cohorts whose window has not finished are marked incomplete.',
            'reviews' => 'Assignment recipients reviewed (approved or returned) in the selected dates, excluding demo homework.',
            'ai_cost' => 'Completed plus failed AI assessments multiplied by MUTQIN_TEACHER_BETA_AI_COST_PER_ASSESSMENT_USD. Missing pricing is reported as unknown, not zero.',
            'exclusions' => 'Demo/test teachers (demo Stripe markers) and sample students (@students.beta.mutqin.test) are excluded.',
        ];
    }

    /**
     * @return Collection<int, User>
     */
    public function programTeachers(): Collection
    {
        return User::query()
            ->where(function ($query) {
                $query->where('account_role', AccountRole::Teacher->value)
                    ->orWhereHas('accountRoles', function ($roles) {
                        $roles->where('role', AccountRole::Teacher->value);
                    });
            })
            ->orderBy('id')
            ->limit(500)
            ->get()
            ->filter(static fn (User $teacher): bool => TeacherBeta::countsAsProgramTeacher($teacher))
            ->values();
    }

    /**
     * @return list<int>
     */
    public function demoStudentIds(): array
    {
        return User::query()
            ->where('email', 'like', '%'.TeacherBetaEventRecorder::DEMO_STUDENT_EMAIL_SUFFIX)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @param  Collection<int, User>  $teachers
     * @param  list<int>  $demoStudentIds
     * @return array<int, list<int>>
     */
    private function realStudentIdsByTeacher(Collection $teachers, array $demoStudentIds): array
    {
        $map = [];
        foreach ($teachers as $teacher) {
            $map[(int) $teacher->id] = [];
            if ($teacher->organisation_id === null) {
                continue;
            }
            $ids = User::query()
                ->where('organisation_id', $teacher->organisation_id)
                ->where('account_role', AccountRole::Student->value)
                ->when($demoStudentIds !== [], fn ($query) => $query->whereNotIn('id', $demoStudentIds))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $map[(int) $teacher->id] = $ids;
        }

        return $map;
    }

    /**
     * @param  list<int>  $teacherIds
     * @param  list<int>  $demoStudentIds
     * @return list<int>
     */
    private function teachersWithReviewedWork(array $teacherIds, array $demoStudentIds, Carbon $from, Carbon $to): array
    {
        if ($teacherIds === [] || ! Schema::hasTable('teacher_assignment_recipients')) {
            return [];
        }

        return TeacherAssignmentRecipient::query()
            ->whereHas('assignment', function ($query) use ($teacherIds) {
                $query->whereIn('teacher_id', $teacherIds)
                    ->where(function ($inner) {
                        $inner->whereNull('feedback')
                            ->orWhere('feedback', 'not like', 'Mutqin demo sample%');
                    });
            })
            ->when($demoStudentIds !== [], fn ($query) => $query->whereNotIn('student_id', $demoStudentIds))
            ->where(function ($query) {
                $query->where('status', AssignmentStatus::Completed->value)
                    ->orWhereNotNull('completed_at');
            })
            ->whereBetween('updated_at', [$from, $to])
            ->with('assignment:id,teacher_id')
            ->get()
            ->map(fn (TeacherAssignmentRecipient $row) => (int) ($row->assignment?->teacher_id ?? 0))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $teacherIds
     * @param  list<int>  $demoStudentIds
     * @return list<int>
     */
    public function teachersWithMeaningfulAction(array $teacherIds, array $demoStudentIds, Carbon $from, Carbon $to): array
    {
        if ($teacherIds === []) {
            return [];
        }

        $active = [];

        $assignments = TeacherAssignment::query()
            ->whereIn('teacher_id', $teacherIds)
            ->whereBetween('created_at', [$from, $to])
            ->where(function ($query) {
                $query->whereNull('feedback')
                    ->orWhere('feedback', 'not like', 'Mutqin demo sample%');
            })
            ->pluck('teacher_id');
        foreach ($assignments as $id) {
            $active[(int) $id] = true;
        }

        if (Schema::hasTable('teacher_assignment_recipients')) {
            $reviewed = TeacherAssignmentRecipient::query()
                ->whereHas('assignment', fn ($query) => $query->whereIn('teacher_id', $teacherIds))
                ->when($demoStudentIds !== [], fn ($query) => $query->whereNotIn('student_id', $demoStudentIds))
                ->where(function ($query) use ($from, $to) {
                    $query->whereBetween('student_completed_at', [$from, $to])
                        ->orWhereBetween('completed_at', [$from, $to]);
                })
                ->with('assignment:id,teacher_id')
                ->get();
            foreach ($reviewed as $row) {
                $teacherId = (int) ($row->assignment?->teacher_id ?? 0);
                if ($teacherId > 0) {
                    $active[$teacherId] = true;
                }
            }
        }

        if (Schema::hasTable('teacher_attendance_records')) {
            $attendance = TeacherAttendanceRecord::query()
                ->whereIn('teacher_id', $teacherIds)
                ->when($demoStudentIds !== [], fn ($query) => $query->whereNotIn('student_id', $demoStudentIds))
                ->whereBetween('updated_at', [$from, $to])
                ->pluck('teacher_id');
            foreach ($attendance as $id) {
                $active[(int) $id] = true;
            }
        }

        $orgIds = User::query()->whereIn('id', $teacherIds)->pluck('organisation_id')->filter()->all();
        if ($orgIds !== []) {
            $newStudents = User::query()
                ->whereIn('organisation_id', $orgIds)
                ->where('account_role', AccountRole::Student->value)
                ->when($demoStudentIds !== [], fn ($query) => $query->whereNotIn('id', $demoStudentIds))
                ->whereBetween('created_at', [$from, $to])
                ->pluck('organisation_id');
            $teachersByOrg = User::query()->whereIn('id', $teacherIds)->pluck('id', 'organisation_id');
            foreach ($newStudents as $orgId) {
                $teacherId = (int) ($teachersByOrg[$orgId] ?? 0);
                if ($teacherId > 0) {
                    $active[$teacherId] = true;
                }
            }
        }

        $aiUserIds = $this->aiActorIds($teacherIds, $demoStudentIds);
        if ($aiUserIds !== [] && Schema::hasTable('memorisation_assessments')) {
            $aiUsers = MemorisationAssessment::query()
                ->whereIn('user_id', $aiUserIds)
                ->whereBetween('created_at', [$from, $to])
                ->pluck('user_id');
            $studentToTeacher = $this->studentTeacherMap($teacherIds);
            foreach ($aiUsers as $userId) {
                $userId = (int) $userId;
                if (in_array($userId, $teacherIds, true)) {
                    $active[$userId] = true;
                } elseif (isset($studentToTeacher[$userId])) {
                    $active[$studentToTeacher[$userId]] = true;
                }
            }
        }

        return array_map('intval', array_keys($active));
    }

    /**
     * @param  Collection<int, User>  $teachers
     * @param  list<int>  $demoStudentIds
     * @return array{completed: int, failed: int}
     */
    private function aiUsage(Collection $teachers, array $demoStudentIds, Carbon $from, Carbon $to): array
    {
        $teacherIds = $teachers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $userIds = $this->aiActorIds($teacherIds, $demoStudentIds);
        if ($userIds === [] || ! Schema::hasTable('memorisation_assessments')) {
            return ['completed' => 0, 'failed' => 0];
        }

        $completed = MemorisationAssessment::query()
            ->whereIn('user_id', $userIds)
            ->where('status', MemorisationAssessment::STATUS_COMPLETED)
            ->whereBetween('created_at', [$from, $to])
            ->count();
        $failed = MemorisationAssessment::query()
            ->whereIn('user_id', $userIds)
            ->where('status', MemorisationAssessment::STATUS_FAILED)
            ->whereBetween('created_at', [$from, $to])
            ->count();

        return ['completed' => $completed, 'failed' => $failed];
    }

    /**
     * @return array{amount: float|null, currency: string, pricing_status: string, billed_assessments: int, unit_rate: float|null}
     */
    public function estimatedCost(int $billedAssessments): array
    {
        $raw = config('mutqin.teacher_beta.ai_cost_per_assessment_usd');
        $configured = $raw !== null && $raw !== '' && is_numeric($raw);
        $rate = $configured ? (float) $raw : null;

        return [
            'amount' => $configured ? round($billedAssessments * (float) $rate, 4) : null,
            'currency' => 'USD',
            'pricing_status' => $configured ? 'configured' : 'missing',
            'billed_assessments' => $billedAssessments,
            'unit_rate' => $rate,
        ];
    }

    /**
     * @param  list<int>  $teacherIds
     * @param  list<int>  $demoStudentIds
     */
    private function reviewVolume(array $teacherIds, array $demoStudentIds, Carbon $from, Carbon $to): int
    {
        if ($teacherIds === [] || ! Schema::hasTable('teacher_assignment_recipients')) {
            return 0;
        }

        return TeacherAssignmentRecipient::query()
            ->whereHas('assignment', function ($query) use ($teacherIds) {
                $query->whereIn('teacher_id', $teacherIds)
                    ->where(function ($inner) {
                        $inner->whereNull('feedback')
                            ->orWhere('feedback', 'not like', 'Mutqin demo sample%');
                    });
            })
            ->when($demoStudentIds !== [], fn ($query) => $query->whereNotIn('student_id', $demoStudentIds))
            ->where(function ($query) {
                $query->where('status', AssignmentStatus::Completed->value)
                    ->orWhereNotNull('completed_at');
            })
            ->whereBetween('updated_at', [$from, $to])
            ->count();
    }

    /**
     * @param  list<int>  $teacherIds
     */
    private function openFeedbackCount(array $teacherIds): int
    {
        if (! Schema::hasTable('feedbacks')) {
            return 0;
        }

        $query = Feedback::query()->whereIn('status', [Feedback::STATUS_NEW, Feedback::STATUS_REVIEWING]);
        if ($teacherIds !== []) {
            $query->whereIn('user_id', $teacherIds);
        }

        return $query->count();
    }

    /**
     * @return array{status: string, last_success_at: string|null, detail: string}
     */
    public function backupStatus(): array
    {
        $enabled = filter_var(config('mutqin.backup.enabled'), FILTER_VALIDATE_BOOL);
        $disk = (string) config('mutqin.backup.disk', 'backups');
        $last = null;
        try {
            if (Storage::disk($disk)->exists('')) {
                $files = Storage::disk($disk)->allFiles();
                $latest = 0;
                foreach ($files as $file) {
                    $latest = max($latest, (int) Storage::disk($disk)->lastModified($file));
                }
                if ($latest > 0) {
                    $last = Carbon::createFromTimestamp($latest)->toIso8601String();
                }
            }
        } catch (\Throwable) {
            $last = null;
        }

        if (! $enabled) {
            return [
                'status' => $last ? 'archive_present' : 'not_configured',
                'last_success_at' => $last,
                'detail' => 'App archives are off until MUTQIN_BACKUP_ENABLED=true. Laravel Cloud MySQL snapshots remain the primary recovery path.',
            ];
        }

        if ($last === null) {
            return [
                'status' => 'missing',
                'last_success_at' => null,
                'detail' => 'Backups are enabled but no archive was found on the backup disk.',
            ];
        }

        $ageHours = Carbon::parse($last)->diffInHours(now());

        return [
            'status' => $ageHours > 48 ? 'stale' : 'ok',
            'last_success_at' => $last,
            'detail' => $ageHours > 48
                ? 'Latest archive is older than 48 hours.'
                : 'Latest archive is within the last 48 hours.',
        ];
    }

    /**
     * @param  Collection<int, User>  $teachers
     * @param  list<int>  $demoStudentIds
     * @return array{cohorts: list<array<string, mixed>>}
     */
    private function retention(Collection $teachers, array $demoStudentIds, Carbon $from, Carbon $to): array
    {
        $teacherIds = $teachers->pluck('id')->map(fn ($id) => (int) $id)->all();
        $today = now(self::TIMEZONE)->startOfDay();
        $cohorts = [];

        $cursor = $from->copy()->timezone(self::TIMEZONE)->startOfWeek(Carbon::MONDAY);
        $end = $to->copy()->timezone(self::TIMEZONE)->endOfWeek(Carbon::SUNDAY);

        while ($cursor->lte($end)) {
            $weekStart = $cursor->copy()->startOfDay();
            $weekEnd = $cursor->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay();
            $members = $teachers->filter(function (User $teacher) use ($weekStart, $weekEnd) {
                if ($teacher->created_at === null) {
                    return false;
                }
                $created = $teacher->created_at->copy()->timezone(self::TIMEZONE);

                return $created->betweenIncluded($weekStart, $weekEnd);
            });
            $memberIds = $members->pluck('id')->map(fn ($id) => (int) $id)->all();
            $day7End = $weekEnd->copy()->addDays(7);
            $day14End = $weekEnd->copy()->addDays(14);
            $day7Complete = $today->gte($weekEnd->copy()->addDays(7)->startOfDay());
            $day14Complete = $today->gte($weekEnd->copy()->addDays(14)->startOfDay());

            $retained7 = 0;
            $retained14 = 0;
            if ($memberIds !== []) {
                $window7Start = $weekEnd->copy()->addDay()->startOfDay()->timezone('UTC');
                $window7End = $day7End->copy()->timezone('UTC');
                $window14Start = $day7End->copy()->addDay()->startOfDay()->timezone('UTC');
                $window14End = $day14End->copy()->timezone('UTC');
                $active7 = $this->teachersWithMeaningfulAction($memberIds, $demoStudentIds, $window7Start, $window7End);
                $active14 = $this->teachersWithMeaningfulAction($memberIds, $demoStudentIds, $window14Start, $window14End);
                $retained7 = count($active7);
                $retained14 = count($active14);
            }

            $cohorts[] = [
                'week_start' => $weekStart->toDateString(),
                'teachers' => count($memberIds),
                'day7' => [
                    'retained' => $retained7,
                    'denominator' => count($memberIds),
                    'complete' => $day7Complete,
                ],
                'day14' => [
                    'retained' => $retained14,
                    'denominator' => count($memberIds),
                    'complete' => $day14Complete,
                ],
            ];

            $cursor->addWeek();
        }

        return ['cohorts' => $cohorts];
    }

    /**
     * @param  list<int>  $teacherIds
     * @param  list<int>  $demoStudentIds
     * @return list<int>
     */
    private function aiActorIds(array $teacherIds, array $demoStudentIds): array
    {
        $orgIds = User::query()->whereIn('id', $teacherIds)->pluck('organisation_id')->filter()->all();
        $studentIds = $orgIds === []
            ? []
            : User::query()
                ->whereIn('organisation_id', $orgIds)
                ->where('account_role', AccountRole::Student->value)
                ->when($demoStudentIds !== [], fn ($query) => $query->whereNotIn('id', $demoStudentIds))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

        return array_values(array_unique(array_merge($teacherIds, $studentIds)));
    }

    /**
     * @param  list<int>  $teacherIds
     * @return array<int, int>
     */
    private function studentTeacherMap(array $teacherIds): array
    {
        $map = [];
        $teachers = User::query()->whereIn('id', $teacherIds)->get(['id', 'organisation_id']);
        foreach ($teachers as $teacher) {
            if ($teacher->organisation_id === null) {
                continue;
            }
            $studentIds = User::query()
                ->where('organisation_id', $teacher->organisation_id)
                ->where('account_role', AccountRole::Student->value)
                ->pluck('id');
            foreach ($studentIds as $studentId) {
                $map[(int) $studentId] = (int) $teacher->id;
            }
        }

        return $map;
    }

}
