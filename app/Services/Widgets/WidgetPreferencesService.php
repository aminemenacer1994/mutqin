<?php

namespace App\Services\Widgets;

use App\Models\User;
use App\Enums\PlatformContext;
use App\Support\PlatformContextResolver;

final class WidgetPreferencesService
{
    /**
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'offline_cache_enabled' => true,
            'show_stale_indicators' => true,
            'show_student_names_on_teacher_device' => true,
            'preferred_learning_group_id' => null,
            'active_role' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        $stored = is_array($user->widget_preferences) ? $user->widget_preferences : [];

        return array_merge($this->defaults(), $stored);
    }

    /**
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    public function update(User $user, array $patch): array
    {
        $current = $this->forUser($user);
        $merged = array_merge($current, array_intersect_key($patch, $current));
        $user->forceFill(['widget_preferences' => $merged])->save();

        return $merged;
    }

  /**
     * @return array<string, mixed>
     */
    public function clientHints(User $user, \Illuminate\Support\Carbon $generatedAt, int $ttlSeconds): array
    {
        $prefs = $this->forUser($user);

        return [
            'offline_cache_enabled' => (bool) ($prefs['offline_cache_enabled'] ?? true),
            'show_stale_indicators' => (bool) ($prefs['show_stale_indicators'] ?? true),
            'stale_after' => $generatedAt->copy()->addSeconds($ttlSeconds)->toIso8601String(),
            'preferred_learning_group_id' => $prefs['preferred_learning_group_id'] ?? null,
            'active_role' => $this->resolvedActiveRole($user, $prefs),
        ];
    }

    /**
     * @param  array<string, mixed>  $prefs
     */
    public function resolvedActiveRole(User $user, array $prefs): ?string
    {
        $requested = isset($prefs['active_role']) ? strtolower((string) $prefs['active_role']) : null;
        $available = array_map(
            fn (PlatformContext $context) => $context->value,
            PlatformContextResolver::availableFor($user),
        );

        if ($requested !== null && $requested !== '' && in_array($requested, $available, true)) {
            return $requested;
        }

        return $available[0] ?? null;
    }

    public function shouldRedactTeacherStudentNames(User $user): bool
    {
        $prefs = $this->forUser($user);

        return ! (bool) ($prefs['show_student_names_on_teacher_device'] ?? true);
    }

    public function preferredLearningGroupId(User $user): ?int
    {
        $prefs = $this->forUser($user);
        $id = $prefs['preferred_learning_group_id'] ?? null;

        return is_numeric($id) && (int) $id > 0 ? (int) $id : null;
    }
}