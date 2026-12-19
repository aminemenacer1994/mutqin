<?php

namespace App\Support;

use App\Models\User;

/** Private beta state lives alongside the existing teacher setup record. */
final class BetaTeacherOnboarding
{
    public const SECTIONS = ['overview', 'students', 'assignments', 'plans', 'attendance', 'progress', 'messages'];

    public const CHECKLIST = ['students', 'assignments', 'reviews'];

    /** @var list<string> */
    public const CONTEXTS = ['independent', 'tutor', 'madrassah', 'academy', 'mosque', 'school'];

    /** @var list<string> */
    public const SIZES = ['1_10', '11_30', '31_50', '50_plus'];

    /** @var list<string> */
    public const FOCUS = ['hifz', 'nazra', 'tajweed', 'revision'];

    /** @var list<string> */
    public const STEPS = ['welcome', 'profile', 'focus', 'students'];

    public static function state(User $user): array
    {
        $stored = $user->teacher_onboarding ?? [];
        $beta = $stored['beta'] ?? [];
        $step = $beta['step'] ?? 'welcome';
        if (! in_array($step, self::STEPS, true)) {
            $step = ($step === 'students') ? 'students' : 'welcome';
        }

        $context = is_string($beta['context'] ?? null) && in_array($beta['context'], self::CONTEXTS, true)
            ? $beta['context']
            : '';
        $environment = $beta['environment'] ?? '';
        if ($context === '' && in_array($environment, ['independent', 'institution'], true)) {
            $context = $environment === 'institution' ? 'school' : 'independent';
        }

        $focus = array_values(array_intersect(self::FOCUS, is_array($beta['focus'] ?? null) ? $beta['focus'] : []));
        $size = is_string($beta['classroom_size'] ?? null) && in_array($beta['classroom_size'], self::SIZES, true)
            ? $beta['classroom_size']
            : '';

        return [
            'step' => $step,
            'completed' => in_array($stored['status'] ?? null, ['completed', 'dismissed'], true),
            'dismissed' => array_values(array_intersect(self::SECTIONS, $beta['dismissed'] ?? [])),
            'environment' => $environment === 'institution' || in_array($context, ['madrassah', 'academy', 'mosque', 'school'], true)
                ? 'institution'
                : ($context !== '' || $environment === 'independent' ? 'independent' : ''),
            'context' => $context,
            'classroom_size' => $size,
            'focus' => $focus,
            'checklist' => array_values(array_intersect(self::CHECKLIST, $beta['checklist'] ?? [])),
            'checklist_hidden' => (bool) ($beta['checklist_hidden'] ?? false),
            'tour' => self::tourState(is_array($beta['tour'] ?? null) ? $beta['tour'] : []),
        ];
    }

    /**
     * @param  array<string, mixed>  $tour
     * @return array{status: string, step: int, version: int}
     */
    public static function tourState(array $tour): array
    {
        $status = is_string($tour['status'] ?? null) ? $tour['status'] : 'pending';
        if (! in_array($status, ['pending', 'active', 'completed', 'skipped'], true)) {
            $status = 'pending';
        }

        return [
            'status' => $status,
            'step' => max(0, (int) ($tour['step'] ?? 0)),
            'version' => max(0, (int) ($tour['version'] ?? 0)),
        ];
    }

    public static function environmentFromContext(?string $context): string
    {
        if ($context === null || $context === '') {
            return '';
        }

        return in_array($context, ['madrassah', 'academy', 'mosque', 'school'], true)
            ? 'institution'
            : 'independent';
    }
}
