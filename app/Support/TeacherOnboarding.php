<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Teacher classroom setup offered once after registration or a later teacher-role grant.
 * Teaching environment and classroom size are contextual only: they never grant
 * membership, change permissions, or apply one learning category to every student.
 * Classroom size selects one student migration screen. The teacher can open
 * one alternative, or leave for the dashboard. Nothing here assigns lessons.
 * Memorisation onboarding (onboarding_completed_at) and Connect stay separate.
 * A null record means the account was never offered this flow (existing teachers).
 * Preference keys already stored, including obsolete ones, are kept on later saves.
 */
final class TeacherOnboarding
{
    /** @var list<string> */
    public const STEPS = ['environment', 'size', 'migration'];

    /** @var list<string> */
    public const STATUSES = ['pending', 'in_progress', 'completed', 'dismissed'];

    /** @var list<string> */
    public const TEACHING_ENVIRONMENTS = ['independent', 'academy', 'masjid', 'starting'];

    /** @var list<string> */
    public const CLASSROOM_SIZES = ['1_10', '11_30', '31_plus', 'none'];

    /** @var list<string> */
    public const MIGRATION_METHODS = ['invite', 'dashboard', 'import', 'later', 'names', 'demo'];

    /** @var list<string> */
    public const MIGRATION_SCREENS = ['names', 'import', 'demo'];

    /**
     * One primary screen for the classroom size the teacher gave.
     * Unknown and any other value use simple name entry.
     *
     * 1–10 → student names
     * 11–30 and 31+ → roster import
     * none → isolated demo classroom
     *
     * @var array<string, string>
     */
    public const MIGRATION_FOR_SIZE = [
        '1_10' => 'names',
        '11_30' => 'import',
        '31_plus' => 'import',
        'none' => 'demo',
    ];

    /**
     * In-progress records from the previous three questions land on the
     * matching new step. The old step id is not stored again.
     *
     * @var array<string, string>
     */
    private const LEGACY_STEPS = [
        'classroom' => 'environment',
        'students' => 'size',
        'lesson' => 'migration',
    ];

    /** @var list<string> */
    private const ACTIVE_PREFERENCE_KEYS = [
        'teaching_environment',
        'classroom_size',
        'migration_method',
    ];

    public static function offer(User $user): void
    {
        $user->unsetRelation('accountRoles');

        if (! $user->isTeacher()) {
            return;
        }

        if (self::privateBetaSkipsClassroomSetup()) {
            BetaTeacherOnboarding::primeSpotlightTour($user);

            return;
        }

        $current = self::normalize($user);
        if ($current['status'] !== null) {
            return;
        }

        $fresh = self::fresh();
        $fresh['guidance_dismissed_at'] = $current['guidance_dismissed_at'];
        $user->storeTeacherOnboarding($fresh);
    }

    public static function isActive(User $user): bool
    {
        if (self::privateBetaSkipsClassroomSetup()) {
            return false;
        }

        if (! TeacherFeatures::enabled() || ! $user->isTeacher()) {
            return false;
        }

        $status = self::normalize($user)['status'];

        return $status === 'pending' || $status === 'in_progress';
    }

    public static function homeRouteName(User $user): string
    {
        if (self::privateBetaSkipsClassroomSetup()) {
            return 'teacher.dashboard';
        }

        // Classroom setup is a dismissible dashboard checklist. The previous
        // multi-step wizard stays reachable at /teacher/onboarding, but login
        // and registration never block the workspace.
        return 'teacher.dashboard';
    }

    private static function privateBetaSkipsClassroomSetup(): bool
    {
        return TeacherBeta::enforced() || TeacherBeta::provisioningEnabled();
    }

    public static function greetingName(User $user): string
    {
        $name = trim((string) ($user->name ?? ''));
        if ($name === '') {
            return '';
        }

        $parts = preg_split('/\s+/u', $name) ?: [];
        $first = $parts[0] ?? '';

        return is_string($first) ? $first : '';
    }

    public static function primaryMigration(?string $classroomSize): string
    {
        return self::MIGRATION_FOR_SIZE[$classroomSize] ?? 'names';
    }

    public static function recommendedMigration(?string $classroomSize): string
    {
        return self::primaryMigration($classroomSize);
    }

    /**
     * The single understated alternative for the screen currently open.
     */
    public static function alternativeMigration(string $active): string
    {
        return $active === 'names' ? 'import' : 'names';
    }

    /**
     * @param  array<string, ?string>  $preferences
     */
    public static function activeMigration(array $preferences): string
    {
        $stored = $preferences['migration_method'] ?? null;
        if (is_string($stored) && in_array($stored, self::MIGRATION_SCREENS, true)) {
            return $stored;
        }

        $size = $preferences['classroom_size'] ?? null;

        return self::primaryMigration(is_string($size) ? $size : null);
    }

    public static function nameEntryMode(?string $classroomSize): string
    {
        return in_array($classroomSize, ['1_10', '11_30', '31_plus'], true) ? 'multiline' : 'simple';
    }

    public static function rememberMethod(User $user, string $method): void
    {
        if (! in_array($method, self::MIGRATION_SCREENS, true)) {
            throw ValidationException::withMessages([
                'migration_method' => __('ui.teacher_onboarding_migration_required'),
            ]);
        }

        $state = self::normalize($user);
        $state['preferences']['migration_method'] = $method;
        $state['status'] = 'in_progress';
        $user->storeTeacherOnboarding($state);
    }

    /**
     * @param  array<string, ?string>  $preferences
     */
    public static function rememberBetaPreferences(User $user, array $preferences): void
    {
        $state = self::normalize($user);
        foreach ($preferences as $key => $value) {
            if (! is_string($key)) {
                continue;
            }
            $state['preferences'][$key] = self::stringOrNull(is_string($value) ? $value : null);
        }

        if ($state['status'] === null) {
            $state['status'] = 'in_progress';
        }

        $user->storeTeacherOnboarding($state);
    }

    public static function finish(User $user, string $method): void
    {
        if (! in_array($method, self::MIGRATION_METHODS, true)) {
            throw ValidationException::withMessages([
                'migration_method' => __('ui.teacher_onboarding_migration_required'),
            ]);
        }

        $state = self::normalize($user);
        $state['preferences']['migration_method'] = $method;
        $state['status'] = 'completed';
        $state['step'] = 'migration';
        $state['completed_at'] = now()->toIso8601String();
        $state['skipped'] = array_values(array_filter(
            $state['skipped'],
            static fn (string $step): bool => $step !== 'migration',
        ));
        $user->storeTeacherOnboarding($state);
    }

    public static function migrationLede(?string $classroomSize): string
    {
        $key = match ($classroomSize) {
            '1_10' => 'ui.teacher_onboarding_migration_lede_1_10',
            '11_30' => 'ui.teacher_onboarding_migration_lede_11_30',
            '31_plus' => 'ui.teacher_onboarding_migration_lede_31_plus',
            'none' => 'ui.teacher_onboarding_migration_lede_none',
            default => 'ui.teacher_onboarding_migration_lede_default',
        };

        return __($key);
    }

    public static function environmentNote(?string $environment): ?string
    {
        $key = match ($environment) {
            'independent' => 'ui.teacher_onboarding_environment_note_independent',
            'academy' => 'ui.teacher_onboarding_environment_note_academy',
            'masjid' => 'ui.teacher_onboarding_environment_note_masjid',
            'starting' => 'ui.teacher_onboarding_environment_note_starting',
            default => null,
        };

        return $key === null ? null : __($key);
    }

    /**
     * @return array{
     *     status: ?string,
     *     step: string,
     *     preferences: array<string, ?string>,
     *     skipped: list<string>,
     *     offered_at: ?string,
     *     completed_at: ?string,
     *     dismissed_at: ?string,
     *     guidance_dismissed_at: ?string
     * }
     */
    public static function normalize(User $user): array
    {
        $state = is_array($user->teacher_onboarding) ? $user->teacher_onboarding : [];
        $status = $state['status'] ?? null;
        if (! is_string($status) || ! in_array($status, self::STATUSES, true)) {
            $status = null;
        }

        $step = $state['step'] ?? self::STEPS[0];
        if (is_string($step) && isset(self::LEGACY_STEPS[$step])) {
            $step = self::LEGACY_STEPS[$step];
        }
        if (! is_string($step) || ! in_array($step, self::STEPS, true)) {
            $step = self::STEPS[0];
        }

        $preferences = is_array($state['preferences'] ?? null) ? $state['preferences'] : [];
        $knownSteps = [...self::STEPS, ...array_keys(self::LEGACY_STEPS)];

        return [
            'beta' => is_array($state['beta'] ?? null) ? $state['beta'] : [],
            'status' => $status,
            'step' => $step,
            'preferences' => self::preferences($preferences),
            'skipped' => array_values(array_filter(
                is_array($state['skipped'] ?? null) ? $state['skipped'] : [],
                static fn (mixed $skipped): bool => is_string($skipped) && in_array($skipped, $knownSteps, true),
            )),
            'offered_at' => self::stringOrNull($state['offered_at'] ?? null),
            'completed_at' => self::stringOrNull($state['completed_at'] ?? null),
            'dismissed_at' => self::stringOrNull($state['dismissed_at'] ?? null),
            'guidance_dismissed_at' => self::stringOrNull($state['guidance_dismissed_at'] ?? null),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public static function apply(User $user, array $input): void
    {
        if (! self::isActive($user)) {
            return;
        }

        $action = $input['action'] ?? null;
        if (! is_string($action) || ! in_array($action, ['continue', 'skip', 'back', 'dismiss'], true)) {
            throw ValidationException::withMessages([
                'action' => __('ui.teacher_onboarding_action_invalid'),
            ]);
        }

        $state = self::normalize($user);

        if ($action === 'dismiss') {
            $state['status'] = 'dismissed';
            $state['dismissed_at'] = now()->toIso8601String();
            $user->storeTeacherOnboarding($state);

            return;
        }

        if ($action === 'back') {
            $index = array_search($state['step'], self::STEPS, true);
            if (is_int($index) && $index > 0) {
                $state['step'] = self::STEPS[$index - 1];
                $state['status'] = 'in_progress';
            }
            $user->storeTeacherOnboarding($state);

            return;
        }

        if ($action === 'continue') {
            $state['preferences'] = array_merge(
                $state['preferences'],
                self::validatedPreferences($state['step'], $input),
            );
            $state['skipped'] = array_values(array_filter(
                $state['skipped'],
                static fn (string $step): bool => $step !== $state['step'],
            ));
        } else {
            $state['skipped'] = array_values(array_unique([...$state['skipped'], $state['step']]));
        }

        $user->storeTeacherOnboarding(self::advance($state));
    }

    /**
     * @return array{
     *     status: string,
     *     step: string,
     *     preferences: array{
     *         teaching_environment: null,
     *         classroom_size: null,
     *         migration_method: null
     *     },
     *     skipped: list<empty>,
     *     offered_at: string,
     *     completed_at: null,
     *     dismissed_at: null,
     *     guidance_dismissed_at: null
     * }
     */
    private static function fresh(): array
    {
        return [
            'status' => 'pending',
            'step' => self::STEPS[0],
            'preferences' => [
                'teaching_environment' => null,
                'classroom_size' => null,
                'migration_method' => null,
            ],
            'skipped' => [],
            'offered_at' => now()->toIso8601String(),
            'completed_at' => null,
            'dismissed_at' => null,
            'guidance_dismissed_at' => null,
        ];
    }

    /**
     * @param  array{
     *     status: ?string,
     *     step: string,
     *     preferences: array<string, ?string>,
     *     skipped: list<string>,
     *     offered_at: ?string,
     *     completed_at: ?string,
     *     dismissed_at: ?string,
     *     guidance_dismissed_at: ?string
     * }  $state
     * @return array<string, mixed>
     */
    private static function advance(array $state): array
    {
        $index = array_search($state['step'], self::STEPS, true);
        $next = is_int($index) ? (self::STEPS[$index + 1] ?? null) : null;

        if ($next === null) {
            $state['status'] = 'completed';
            $state['completed_at'] = now()->toIso8601String();

            return $state;
        }

        $state['status'] = 'in_progress';
        $state['step'] = $next;

        return $state;
    }

    /**
     * @param  array<string, mixed>  $stored
     * @return array<string, ?string>
     */
    private static function preferences(array $stored): array
    {
        $active = [
            'teaching_environment' => self::enumOrNull($stored['teaching_environment'] ?? null, self::TEACHING_ENVIRONMENTS),
            'classroom_size' => self::enumOrNull($stored['classroom_size'] ?? null, self::CLASSROOM_SIZES),
            'migration_method' => self::enumOrNull($stored['migration_method'] ?? null, self::MIGRATION_METHODS),
        ];

        $preserved = [];
        foreach ($stored as $key => $value) {
            if (! is_string($key) || in_array($key, self::ACTIVE_PREFERENCE_KEYS, true)) {
                continue;
            }
            if (! is_string($value) && $value !== null) {
                continue;
            }
            $preserved[$key] = self::stringOrNull($value);
        }

        return array_merge($preserved, $active);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, ?string>
     */
    private static function validatedPreferences(string $step, array $input): array
    {
        $rules = match ($step) {
            'environment' => [
                'teaching_environment' => ['required', 'string', Rule::in(self::TEACHING_ENVIRONMENTS)],
            ],
            'size' => [
                'classroom_size' => ['required', 'string', Rule::in(self::CLASSROOM_SIZES)],
            ],
            'migration' => [
                'migration_method' => ['required', 'string', Rule::in(self::MIGRATION_METHODS)],
            ],
            default => [],
        };

        $data = Validator::make($input, $rules, [
            'teaching_environment.required' => __('ui.teacher_onboarding_environment_required'),
            'teaching_environment.in' => __('ui.teacher_onboarding_environment_required'),
            'classroom_size.required' => __('ui.teacher_onboarding_size_required'),
            'classroom_size.in' => __('ui.teacher_onboarding_size_required'),
            'migration_method.required' => __('ui.teacher_onboarding_migration_required'),
            'migration_method.in' => __('ui.teacher_onboarding_migration_required'),
        ])->validate();

        $preferences = [];
        foreach (self::ACTIVE_PREFERENCE_KEYS as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }
            $preferences[$key] = self::stringOrNull($data[$key]);
        }

        return $preferences;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function enumOrNull(mixed $value, array $allowed): ?string
    {
        $value = self::stringOrNull($value);

        return $value !== null && in_array($value, $allowed, true) ? $value : null;
    }
}
