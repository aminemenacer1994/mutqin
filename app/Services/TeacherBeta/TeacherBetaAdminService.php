<?php

namespace App\Services\TeacherBeta;

use App\Enums\AccountRole;
use App\Enums\TeacherNoteKind;
use App\Models\TeacherAssignment;
use App\Models\TeacherBetaSetting;
use App\Models\TeacherNote;
use App\Models\User;
use App\Services\UserAiReciteUsageService;
use App\Support\TeacherBeta;
use App\Support\TeacherOnboarding;
use Illuminate\Support\Carbon;

class TeacherBetaAdminService
{
    public function __construct(
        private readonly UserAiReciteUsageService $aiUsage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $teachers = User::query()
            ->where(function ($query) {
                $query->where('account_role', AccountRole::Teacher->value)
                    ->orWhereHas('accountRoles', function ($roles) {
                        $roles->where('role', AccountRole::Teacher->value);
                    });
            })
            ->orderBy('name')
            ->limit(500)
            ->get()
            ->filter(static fn (User $teacher): bool => TeacherBeta::countsAsProgramTeacher($teacher))
            ->values();

        $rows = $teachers->map(fn (User $teacher) => $this->presentTeacher($teacher))->values();
        $teacherIds = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $window = TeacherBeta::programWindow();
        $ends = is_string($window['ends_at'] ?? null) ? Carbon::parse($window['ends_at']) : null;

        return [
            'window' => $window,
            'limits' => [
                'ai_recite_daily_limit' => TeacherBeta::aiReciteDailyLimit(),
                'max_teachers' => TeacherBeta::maxTeachers(),
                'billing_disabled' => TeacherBeta::billingDisabled(),
                'real_student_imports' => TeacherBeta::realStudentImportsEnabled(),
            ],
            'metrics' => [
                'teachers' => $rows->count(),
                'onboarding_completed' => $rows->where('onboarding_status', 'completed')->count(),
                'active_teachers_7d' => $rows->filter(fn (array $row) => ! empty($row['last_active_at'])
                    && Carbon::parse($row['last_active_at'])->greaterThanOrEqualTo(now()->subDays(7)))->count(),
                'students' => (int) $rows->sum('student_count'),
                'assignments' => $teacherIds === [] ? 0 : TeacherAssignment::query()->whereIn('teacher_id', $teacherIds)->count(),
                'messages' => $teacherIds === [] ? 0 : TeacherNote::query()
                    ->whereIn('teacher_id', $teacherIds)
                    ->whereNull('parent_user_id')
                    ->where('kind', '!=', TeacherNoteKind::ParentMessage->value)
                    ->count(),
                'ai_used_today' => (int) $rows->sum(fn (array $row) => (int) ($row['ai_recite_usage']['daily_used'] ?? 0)),
                'days_remaining' => $ends === null ? null : max(0, now()->startOfDay()->diffInDays($ends->copy()->startOfDay(), false)),
            ],
            'teachers' => $rows,
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateSettings(array $input): array
    {
        $settings = TeacherBetaSetting::query()->first() ?? new TeacherBetaSetting;
        $maxTeachers = is_numeric($settings->max_teachers) ? (int) $settings->max_teachers : null;
        if (array_key_exists('max_teachers', $input) && $input['max_teachers'] !== null && $input['max_teachers'] !== '') {
            $maxTeachers = max(1, (int) $input['max_teachers']);
        } elseif ($maxTeachers === null || $maxTeachers < 1) {
            $maxTeachers = TeacherBeta::maxTeachers();
        }
        $settings->fill([
            'active' => (bool) ($input['active'] ?? true),
            'max_teachers' => $maxTeachers,
            'starts_at' => $input['starts_at'] ?? null,
            'ends_at' => $input['ends_at'] ?? null,
            'ai_daily_limit' => $input['ai_daily_limit'] ?? null,
            'real_student_imports' => (bool) ($input['real_student_imports'] ?? false),
        ])->save();

        return TeacherBeta::programWindow();
    }

    /**
     * @return array<string, mixed>
     */
    private function presentTeacher(User $teacher): array
    {
        $onboarding = TeacherOnboarding::normalize($teacher);
        $usage = $this->aiUsage->inspect($teacher);
        $students = 0;
        if ($teacher->organisation_id !== null) {
            $students = User::query()
                ->where('organisation_id', $teacher->organisation_id)
                ->where('account_role', AccountRole::Student->value)
                ->count();
        }

        return [
            'id' => (int) $teacher->id,
            'email' => (string) $teacher->email,
            'name' => (string) $teacher->name,
            'student_count' => $students,
            'last_active_at' => $teacher->last_login_at?->toIso8601String(),
            'onboarding_status' => $onboarding['status'] ?? null,
            'onboarding' => $onboarding,
            'ai_recite_usage' => [
                'daily_used' => $usage['daily_used'],
                'daily_limit' => $usage['daily_limit'],
                'daily_remaining' => $usage['daily_remaining'],
            ],
        ];
    }
}
