<?php

namespace App\Services\TeacherBeta;

use App\Enums\AccountRole;
use App\Models\Feedback;
use App\Models\StudentSelfAssessment;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Teacher\TeacherOnboardingMigration;
use App\Services\UserAiReciteUsageService;
use App\Support\TeacherBeta;
use App\Support\TeacherOnboarding;

class TeacherBetaChecklist
{
    public const TOUR_VERSION = 1;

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
        $demoEmails = app(TeacherOnboardingMigration::class)->demoStudentEmails($teacher);
        $studentCount = 0;
        if ($teacher->organisation_id !== null) {
            $studentCount = User::query()
                ->where('organisation_id', $teacher->organisation_id)
                ->where('account_role', AccountRole::Student->value)
                ->whereNotIn('email', $demoEmails)
                ->count();
        }

        $items = [
            [
                'id' => 'student',
                'done' => $studentCount > 0,
                'view' => 'students',
            ],
            [
                'id' => 'assignment',
                'done' => TeacherAssignment::query()
                    ->where('teacher_id', $teacher->id)
                    ->where(function ($query): void {
                        $query->whereNull('feedback')
                            ->orWhere('feedback', 'not like', TeacherOnboardingMigration::DEMO_MARKER.'%');
                    })
                    ->exists(),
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
        $next = null;
        foreach ($items as $item) {
            if ($item['done'] !== true) {
                $next = $item;
                break;
            }
        }

        $focus = array_values(array_filter(explode(',', (string) ($preferences['beta_learning_focus'] ?? ''))));

        return [
            'dismissed' => ($preferences['beta_checklist_dismissed'] ?? null) === '1',
            'demo' => ($preferences['beta_demo_seeded'] ?? null) === '1',
            'progress' => [
                'done' => $done,
                'total' => count($items),
            ],
            'items' => $items,
            'next' => $next,
            'real_student_imports' => TeacherBeta::realStudentImportsEnabled(),
            'preferences' => [
                'teaching_context' => $preferences['beta_teaching_context'] ?? null,
                'classroom_size' => $preferences['beta_classroom_size'] ?? null,
                'learning_focus' => $focus,
            ],
            'setup' => $this->setupState($state['status'], $preferences),
            'tour' => $this->tourState($preferences),
        ];
    }

    /**
     * @param  array<string, ?string>  $preferences
     * @return array<string, mixed>
     */
    private function setupState(?string $status, array $preferences): array
    {
        $choice = $preferences['beta_welcome_choice'] ?? null;
        $dismissed = ($preferences['beta_checklist_dismissed'] ?? null) === '1';
        $stored = $preferences['beta_setup_step'] ?? null;
        $steps = ['preferences', 'students', 'explore', 'done'];
        if (! is_string($stored) || ! in_array($stored, $steps, true)) {
            if (($preferences['beta_student_setup'] ?? null) !== null || ($preferences['beta_setup_completed'] ?? null) === '1') {
                $stored = 'done';
            } elseif (($preferences['beta_teaching_context'] ?? null) !== null) {
                $stored = 'students';
            } else {
                $stored = 'preferences';
            }
        }

        $completed = $stored === 'done' || ($preferences['beta_setup_completed'] ?? null) === '1';
        $started = $choice !== null
            || $dismissed
            || ($preferences['beta_teaching_context'] ?? null) !== null
            || ($preferences['beta_student_setup'] ?? null) !== null
            || ($preferences['beta_setup_step'] ?? null) !== null
            || ($preferences['beta_spotlight_step'] ?? null) !== null
            || $status === 'completed'
            || $status === 'dismissed';

        return [
            'welcome' => ! $started && in_array($status, ['pending', 'in_progress', null], true),
            'choice' => is_string($choice) ? $choice : null,
            'step' => $completed ? 'done' : $stored,
            'completed' => $completed,
            'dismissed' => $dismissed,
            'resume' => ! $completed && $choice === 'setup',
        ];
    }

    /**
     * @param  array<string, ?string>  $preferences
     * @return array<string, mixed>
     */
    private function tourState(array $preferences): array
    {
        $status = $preferences['beta_tour_status'] ?? 'idle';
        if (! in_array($status, ['idle', 'active', 'paused', 'completed', 'skipped'], true)) {
            $status = 'idle';
        }
        $version = (int) ($preferences['beta_tour_version'] ?? self::TOUR_VERSION);
        if ($version !== self::TOUR_VERSION) {
            $status = 'idle';
        }

        return [
            'version' => self::TOUR_VERSION,
            'step' => max(0, min(4, (int) ($preferences['beta_tour_step'] ?? 0))),
            'status' => $status,
        ];
    }
}
