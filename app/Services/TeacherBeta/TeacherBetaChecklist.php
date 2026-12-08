<?php

namespace App\Services\TeacherBeta;

use App\Enums\AccountRole;
use App\Models\Feedback;
use App\Models\StudentSelfAssessment;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\UserAiReciteUsageService;
use App\Support\TeacherOnboarding;

class TeacherBetaChecklist
{
    public function __construct(
        private readonly UserAiReciteUsageService $aiUsage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forTeacher(User $teacher): array
    {
        $state = TeacherOnboarding::normalize($teacher);
        $preferences = $state['preferences'];
        $studentCount = $teacher->organisation_id === null
            ? 0
            : User::query()
                ->where('organisation_id', $teacher->organisation_id)
                ->where('account_role', AccountRole::Student->value)
                ->count();

        $items = [
            [
                'id' => 'student',
                'done' => $studentCount > 0,
                'view' => 'students',
            ],
            [
                'id' => 'assignment',
                'done' => TeacherAssignment::query()->where('teacher_id', $teacher->id)->exists(),
                'view' => 'assignments',
            ],
            [
                'id' => 'assessment',
                'done' => StudentSelfAssessment::query()->where('teacher_id', $teacher->id)->exists(),
                'view' => 'students',
            ],
            [
                'id' => 'ai_recite',
                'done' => (int) ($this->aiUsage->inspect($teacher)['used'] ?? 0) > 0,
                'view' => 'overview',
            ],
            [
                'id' => 'feedback',
                'done' => Feedback::query()->where('user_id', $teacher->id)->exists(),
                'view' => 'overview',
            ],
        ];

        $done = count(array_filter($items, static fn (array $item): bool => $item['done'] === true));

        $focus = array_values(array_filter(explode(',', (string) ($preferences['beta_learning_focus'] ?? ''))));

        return [
            'dismissed' => ($preferences['beta_checklist_dismissed'] ?? null) === '1',
            'demo' => ($preferences['beta_demo_seeded'] ?? null) === '1',
            'progress' => [
                'done' => $done,
                'total' => count($items),
            ],
            'items' => $items,
            'preferences' => [
                'teaching_context' => $preferences['beta_teaching_context'] ?? null,
                'classroom_size' => $preferences['beta_classroom_size'] ?? null,
                'learning_focus' => $focus,
            ],
        ];
    }
}
