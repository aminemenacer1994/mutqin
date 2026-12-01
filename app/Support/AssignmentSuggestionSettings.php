<?php

namespace App\Support;

use App\Models\User;
use App\Services\Teacher\AssignmentSuggestions\AssignmentSuggestionPreferencesService;

/**
 * Optional next-assignment suggestions. Off unless explicitly enabled.
 * Suggestions never create, publish, or assign homework.
 */
final class AssignmentSuggestionSettings
{
    public static function enabled(): bool
    {
        return TeacherFeatures::enabled()
            && (bool) config('mutqin.assignment_suggestions_enabled', false);
    }

    public static function enabledForPair(User $teacher, User $student, ?AssignmentSuggestionPreferencesService $preferences = null): bool
    {
        if (! self::enabled()) {
            return false;
        }

        $preferences ??= app(AssignmentSuggestionPreferencesService::class);

        return $preferences->effectiveEnabled($teacher, $student);
    }
}
