<?php

namespace App\Services\Widgets;

use App\Models\User;
use App\Support\ParentFeatures;
use App\Support\PlatformContextResolver;
use App\Support\TeacherFeatures;

/**
 * Metadata for native home-screen widgets (not PWA shortcuts).
 */
final class WidgetCatalogService
{
    public function __construct(
        private readonly WidgetSnapshotService $snapshots,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function forUser(User $user): array
    {
        $definitions = config('widgets.catalog', []);
        $available = array_flip($this->snapshots->availableWidgets($user));
        $entries = [];

        foreach ($definitions as $key => $definition) {
            if (! isset($available[$key])) {
                continue;
            }
            if (! $this->roleAllowed($user, (array) ($definition['roles'] ?? []))) {
                continue;
            }
            $entries[] = [
                'key' => $key,
                'roles' => array_values($definition['roles'] ?? []),
                'platforms' => array_values($definition['platforms'] ?? []),
                'kind' => (string) ($definition['kind'] ?? 'native'),
                'sizes' => array_values($definition['sizes'] ?? []),
                'privacy' => (string) ($definition['privacy'] ?? 'aggregate'),
                'refresh_note_key' => (string) ($definition['refresh_note_key'] ?? 'widgets.catalog.refresh_default'),
                'title_key' => (string) ($definition['title_key'] ?? "widgets.catalog.{$key}.title"),
                'description_key' => (string) ($definition['description_key'] ?? "widgets.catalog.{$key}.description"),
            ];
        }

        return [
            'api_version' => (string) config('widgets.api_version', '1'),
            'native_only_disclaimer_key' => 'widgets.settings.native_only_disclaimer',
            'platform_guides' => $this->platformGuides(),
            'widgets' => $entries,
            'roles' => array_map(
                fn ($context) => $context->value,
                PlatformContextResolver::availableFor($user),
            ),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function platformGuides(): array
    {
        $guides = config('widgets.platform_guides', []);

        return array_values(array_map(static fn (array $row) => [
            'platform' => (string) ($row['platform'] ?? ''),
            'title_key' => (string) ($row['title_key'] ?? ''),
            'steps_key' => (string) ($row['steps_key'] ?? ''),
            'requires_host_app' => (bool) ($row['requires_host_app'] ?? true),
        ], $guides));
    }

    /**
     * @param  list<string>  $roles
     */
    private function roleAllowed(User $user, array $roles): bool
    {
        if ($roles === []) {
            return true;
        }

        foreach ($roles as $role) {
            $role = strtolower((string) $role);
            if (in_array($role, ['learner', 'student'], true)) {
                return true;
            }
            if ($role === 'teacher' && TeacherFeatures::enabled() && $user->isTeacher()) {
                return true;
            }
            if ($role === 'parent' && ParentFeatures::enabled() && $user->isParent()) {
                return true;
            }
        }

        return false;
    }
}