<?php

namespace App\Support;

use App\Models\User;

/** Private beta state lives alongside the existing teacher setup record. */
final class BetaTeacherOnboarding
{
    public const SECTIONS = ['overview', 'students', 'assignments', 'plans', 'attendance', 'progress', 'messages'];

    public const CHECKLIST = ['students', 'assignments', 'plans'];

    public static function state(User $user): array
    {
        $stored = $user->teacher_onboarding ?? [];
        $beta = $stored['beta'] ?? [];

        return [
            'step' => ($beta['step'] ?? null) === 'students' ? 'students' : 'welcome',
            'completed' => in_array($stored['status'] ?? null, ['completed', 'dismissed'], true),
            'dismissed' => array_values(array_intersect(self::SECTIONS, $beta['dismissed'] ?? [])),
            'environment' => $beta['environment'] ?? '',
            'checklist' => array_values(array_intersect(self::CHECKLIST, $beta['checklist'] ?? [])),
            'checklist_hidden' => (bool) ($beta['checklist_hidden'] ?? false),
        ];
    }
}
