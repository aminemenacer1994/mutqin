<?php

namespace App\Support;

use App\Enums\AssignmentStatus;
use App\Enums\LearningPlanStatus;
use App\Models\LearningPlan;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * One dashboard next step from the teacher's real roster.
 * Teaching environment and classroom size only adjust the wording.
 * They never choose a lesson category for the class.
 */
final class TeacherDashboardGuidance
{
    /**
     * @param  list<int>  $studentIds
     * @param  array{
     *     pending_reviews?: int,
     *     reviewed_count?: int,
     *     review_student_id?: ?int,
     *     review_attempt_id?: ?int
     * }  $activity
     * @return array{
     *     step: string,
     *     student_id: ?int,
     *     attempt_id: ?int,
     *     environment: ?string,
     *     classroom_size: ?string
     * }|null
     */
    public static function present(User $teacher, array $studentIds, array $activity = []): ?array
    {
        $studentIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $studentIds),
            static fn (int $id): bool => $id > 0,
        )));
        $onboarding = TeacherOnboarding::normalize($teacher);
        $preferences = $onboarding['preferences'];

        /** @var Collection<int, User> $users */
        $users = $studentIds === []
            ? collect()
            : User::query()
                ->whereIn('id', $studentIds)
                ->orderBy('name')
                ->get(['id', 'name', 'last_login_at', 'password_set_at']);

        $connected = $users->filter(fn (User $user): bool => self::connected($user));
        $unconnected = $users->reject(fn (User $user): bool => self::connected($user));

        $covered = [];
        if ($studentIds !== []) {
            $assigned = TeacherAssignmentRecipient::query()
                ->whereIn('student_id', $studentIds)
                ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
                ->distinct()
                ->pluck('student_id');
            $planned = LearningPlan::query()
                ->where('teacher_id', $teacher->id)
                ->whereIn('student_id', $studentIds)
                ->where('status', '!=', LearningPlanStatus::Archived->value)
                ->pluck('student_id');
            foreach ($assigned->merge($planned) as $id) {
                $covered[(int) $id] = true;
            }
        }

        $setupStudent = $users->first(fn (User $user): bool => ! isset($covered[(int) $user->id])) ?: $users->first();
        $reviewStudentId = (int) ($activity['review_student_id'] ?? 0);
        if ($reviewStudentId < 1 && (int) ($activity['pending_reviews'] ?? 0) > 0 && $studentIds !== []) {
            $reviewStudentId = (int) TeacherAssignmentRecipient::query()
                ->whereIn('student_id', $studentIds)
                ->where('status', AssignmentStatus::AwaitingConfirmation->value)
                ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
                ->orderByDesc('id')
                ->value('student_id');
        }

        return self::step([
            'dismissed' => $onboarding['guidance_dismissed_at'] !== null,
            'student_count' => $users->count(),
            'connected_count' => $connected->count(),
            'unconnected_count' => $unconnected->count(),
            'has_lesson' => $covered !== [],
            'pending_reviews' => (int) ($activity['pending_reviews'] ?? 0),
            'reviewed_count' => (int) ($activity['reviewed_count'] ?? 0),
            'review_student_id' => $reviewStudentId > 0 ? $reviewStudentId : null,
            'review_attempt_id' => (int) ($activity['review_attempt_id'] ?? 0) > 0 ? (int) $activity['review_attempt_id'] : null,
            'setup_student_id' => $setupStudent instanceof User ? (int) $setupStudent->id : null,
            'invite_student_id' => ($unconnected->first() instanceof User) ? (int) $unconnected->first()->id : null,
            'environment' => $preferences['teaching_environment'] ?? null,
            'classroom_size' => $preferences['classroom_size'] ?? null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $signals
     * @return array{
     *     step: string,
     *     student_id: ?int,
     *     attempt_id: ?int,
     *     environment: ?string,
     *     classroom_size: ?string
     * }|null
     */
    public static function step(array $signals): ?array
    {
        if (($signals['dismissed'] ?? false) === true) {
            return null;
        }

        $context = [
            'environment' => is_string($signals['environment'] ?? null) ? $signals['environment'] : null,
            'classroom_size' => is_string($signals['classroom_size'] ?? null) ? $signals['classroom_size'] : null,
        ];
        $students = (int) ($signals['student_count'] ?? 0);
        if ($students < 1) {
            return self::payload('add_student', null, null, $context);
        }

        $pending = (int) ($signals['pending_reviews'] ?? 0);
        $reviewed = (int) ($signals['reviewed_count'] ?? 0);
        if ($pending > 0 && $reviewed < 1) {
            return self::payload(
                'review_recitation',
                self::idOrNull($signals['review_student_id'] ?? null),
                self::idOrNull($signals['review_attempt_id'] ?? null),
                $context,
            );
        }

        if (($signals['has_lesson'] ?? false) !== true) {
            return self::payload('setup_student', self::idOrNull($signals['setup_student_id'] ?? null), null, $context);
        }

        if ((int) ($signals['connected_count'] ?? 0) < 1 && (int) ($signals['unconnected_count'] ?? 0) > 0) {
            return self::payload('invite_students', self::idOrNull($signals['invite_student_id'] ?? null), null, $context);
        }

        return null;
    }

    public static function dismiss(User $teacher): void
    {
        $state = TeacherOnboarding::normalize($teacher);
        $state['guidance_dismissed_at'] = now()->toIso8601String();
        $teacher->storeTeacherOnboarding($state);
        TeacherOverviewCache::forget((int) $teacher->id);
    }

    private static function connected(User $user): bool
    {
        return $user->password_set_at !== null || $user->last_login_at !== null;
    }

    /**
     * @param  array{environment: ?string, classroom_size: ?string}  $context
     * @return array{
     *     step: string,
     *     student_id: ?int,
     *     attempt_id: ?int,
     *     environment: ?string,
     *     classroom_size: ?string
     * }
     */
    private static function payload(string $step, ?int $studentId, ?int $attemptId, array $context): array
    {
        return [
            'step' => $step,
            'student_id' => $studentId,
            'attempt_id' => $attemptId,
            'environment' => $context['environment'],
            'classroom_size' => $context['classroom_size'],
        ];
    }

    private static function idOrNull(mixed $value): ?int
    {
        $id = (int) $value;

        return $id > 0 ? $id : null;
    }
}
