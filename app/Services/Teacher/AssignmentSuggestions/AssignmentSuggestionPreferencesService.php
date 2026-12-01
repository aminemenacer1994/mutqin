<?php

namespace App\Services\Teacher\AssignmentSuggestions;

use App\Models\TeacherStudentSuggestionPreference;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Support\AssignmentSuggestionPreferenceKeys;
use App\Support\TeacherFeatures;

/**
 * Teacher defaults and per-student overrides for smart assignment suggestions.
 *
 * Precedence for tuning: student override → teacher default → built-in recommendation.
 * Explicit teacher assignment choices (range, repetitions on completed work, plan items)
 * are applied earlier inside the rule engine.
 */
final class AssignmentSuggestionPreferencesService
{
    public function __construct(private readonly StudentAccessAuthorizer $access) {}

    public function effectiveEnabled(User $teacher, User $student): bool
    {
        $resolved = $this->resolvedForGeneration($teacher, $student);

        return (bool) ($resolved[AssignmentSuggestionPreferenceKeys::ENABLED] ?? true);
    }

    /**
     * @return array<string, mixed>
     */
    public function teacherDefaults(User $teacher): array
    {
        return $this->sanitizeStored(is_array($teacher->teacher_suggestion_defaults) ? $teacher->teacher_suggestion_defaults : []);
    }

    /**
     * @return array<string, mixed>
     */
    public function studentOverrides(User $teacher, User $student): array
    {
        $this->assertTeacher($teacher, $student);
        $row = TeacherStudentSuggestionPreference::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->first();

        return $this->sanitizeStored(is_array($row?->preferences) ? $row->preferences : []);
    }

    /**
     * @return array{defaults: array<string, mixed>, overrides: array<string, mixed>, effective: array<string, mixed>}
     */
    public function bundle(User $teacher, ?User $student = null): array
    {
        $defaults = $this->teacherDefaults($teacher);
        $overrides = $student instanceof User ? $this->studentOverrides($teacher, $student) : [];
        $effective = $this->mergeLayers($defaults, $overrides);

        return [
            'defaults' => $defaults,
            'overrides' => $overrides,
            'effective' => $effective,
        ];
    }

    /**
     * Preference map passed into the suggestion engine.
     *
     * @return array<string, mixed>
     */
    public function resolvedForGeneration(User $teacher, User $student): array
    {
        return $this->mergeLayers(
            $this->teacherDefaults($teacher),
            $this->studentOverrides($teacher, $student),
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateTeacherDefaults(User $teacher, array $input): array
    {
        TeacherFeatures::abortUnlessEnabled();
        abort_unless($teacher->isTeacher(), 403);

        $current = is_array($teacher->teacher_suggestion_defaults) ? $teacher->teacher_suggestion_defaults : [];
        $teacher->forceFill([
            'teacher_suggestion_defaults' => $this->applyPatch($current, $input),
        ])->save();

        return $this->teacherDefaults($teacher->fresh() ?? $teacher);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function updateStudentOverrides(User $teacher, User $student, array $input): array
    {
        $this->assertTeacher($teacher, $student);

        $row = TeacherStudentSuggestionPreference::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->first();
        $current = is_array($row?->preferences) ? $row->preferences : [];
        $next = $this->applyPatch($current, $input);
        if ($next === []) {
            if ($row instanceof TeacherStudentSuggestionPreference) {
                $row->delete();
            }

            return [];
        }
        if (! $row instanceof TeacherStudentSuggestionPreference) {
            $row = new TeacherStudentSuggestionPreference;
            $row->forceFill([
                'teacher_id' => $teacher->id,
                'student_id' => $student->id,
            ]);
        }
        $row->forceFill(['preferences' => $next])->save();

        return $this->studentOverrides($teacher, $student);
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    private function sanitizeStored(array $stored): array
    {
        $out = [];
        foreach (AssignmentSuggestionPreferenceKeys::patchable() as $key) {
            if (! array_key_exists($key, $stored)) {
                continue;
            }
            $value = $this->normalizeValue($key, $stored[$key]);
            if ($value !== null) {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function applyPatch(array $base, array $input): array
    {
        $out = $this->sanitizeStored($base);
        foreach (AssignmentSuggestionPreferenceKeys::patchable() as $key) {
            if (! array_key_exists($key, $input)) {
                continue;
            }
            if ($input[$key] === null || $input[$key] === '') {
                unset($out[$key]);

                continue;
            }
            $value = $this->normalizeValue($key, $input[$key]);
            if ($value === null) {
                unset($out[$key]);

                continue;
            }
            $out[$key] = $value;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function mergeLayers(array $defaults, array $overrides): array
    {
        $merged = $defaults;
        foreach ($overrides as $key => $value) {
            $merged[$key] = $value;
        }

        if (! array_key_exists(AssignmentSuggestionPreferenceKeys::ENABLED, $merged)) {
            $merged[AssignmentSuggestionPreferenceKeys::ENABLED] = true;
        }
        if (! array_key_exists(AssignmentSuggestionPreferenceKeys::SURAH_PROGRESSION, $merged)) {
            $merged[AssignmentSuggestionPreferenceKeys::SURAH_PROGRESSION] = 'learning_plan';
        }
        if (! array_key_exists(AssignmentSuggestionPreferenceKeys::REVISION_FREQUENCY, $merged)) {
            $merged[AssignmentSuggestionPreferenceKeys::REVISION_FREQUENCY] = 'normal';
        }
        if (! array_key_exists(AssignmentSuggestionPreferenceKeys::LEARNING_PACE, $merged)) {
            $merged[AssignmentSuggestionPreferenceKeys::LEARNING_PACE] = 'steady';
        }
        if (! array_key_exists(AssignmentSuggestionPreferenceKeys::ADAPT_TO_PERFORMANCE, $merged)) {
            $merged[AssignmentSuggestionPreferenceKeys::ADAPT_TO_PERFORMANCE] = true;
        }

        return $merged;
    }

    private function normalizeValue(string $key, mixed $value): mixed
    {
        return match ($key) {
            AssignmentSuggestionPreferenceKeys::ENABLED,
            AssignmentSuggestionPreferenceKeys::ADAPT_TO_PERFORMANCE => $this->toBool($value),
            AssignmentSuggestionPreferenceKeys::MEMORISATION_REPETITIONS,
            AssignmentSuggestionPreferenceKeys::REVISION_REPETITIONS => $this->clampInt($value, 1, 20),
            AssignmentSuggestionPreferenceKeys::LEARNING_PACE => in_array($value, AssignmentSuggestionPreferenceKeys::LEARNING_PACES, true)
                ? $value
                : null,
            AssignmentSuggestionPreferenceKeys::REVISION_FREQUENCY => in_array($value, AssignmentSuggestionPreferenceKeys::REVISION_FREQUENCIES, true)
                ? $value
                : null,
            AssignmentSuggestionPreferenceKeys::SURAH_PROGRESSION => in_array($value, AssignmentSuggestionPreferenceKeys::SURAH_PROGRESSIONS, true)
                ? $value
                : null,
            default => null,
        };
    }

    private function toBool(mixed $value): ?bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (bool) (int) $value;
        }
        if (is_string($value)) {
            $lower = strtolower(trim($value));
            if (in_array($lower, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }
            if (in_array($lower, ['0', 'false', 'no', 'off'], true)) {
                return false;
            }
        }

        return null;
    }

    private function clampInt(mixed $value, int $min, int $max): ?int
    {
        if (! is_numeric($value)) {
            return null;
        }
        $int = (int) $value;
        if ($int < $min || $int > $max) {
            return null;
        }

        return $int;
    }

    private function assertTeacher(User $teacher, User $student): void
    {
        TeacherFeatures::abortUnlessEnabled();
        abort_unless($teacher->isTeacher() && $this->access->allows($teacher, $student), 404);
    }
}