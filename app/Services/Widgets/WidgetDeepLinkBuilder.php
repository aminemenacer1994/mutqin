<?php

namespace App\Services\Widgets;

use App\Services\RevisionReminders\RevisionReminderHrefBuilder;
use Illuminate\Support\Facades\Route;

/**
 * Validated in-app deep links for widget tap-through. Rejects unknown routes and
 * strips dangerous query keys.
 */
final class WidgetDeepLinkBuilder
{
    private const SAFE_QUERY_KEYS = [
        'surah', 'from', 'to', 'review', 'return', 'assignment_recipient',
        'reciter', 'speed', 'repetitions', 'technique', 'recommendation',
        'setup', 'journey', 'tab', 'feedback', 'teacher',
        'view', 'student', 'section', 'assignment_status', 'task', 'attempt',
        'task_filter', 'group_id', 'attention', 'days', 'child',
        'resume', 'session', 'goal', 'practice_tool', 'panel', 'return_tab',
    ];

    public function __construct(
        private readonly RevisionReminderHrefBuilder $revisionHrefs,
    ) {}

    /**
     * @param  array<string, scalar|null>  $query
     */
    public function memorisation(array $query = []): string
    {
        return $this->revisionHrefs->memorisationHref($this->filterQuery($query));
    }

    public function dashboard(array $query = []): string
    {
        return $this->build('dashboard', $query);
    }

    public function teacherDashboard(array $query = []): string
    {
        return $this->build('teacher.dashboard', $query);
    }

    public function parentDashboard(array $query = []): string
    {
        return $this->build('parent.dashboard', $query);
    }

    /**
     * @param  array<string, scalar|null>  $query
     */
    private function build(string $routeName, array $query = []): string
    {
        $allowed = config('widgets.allowed_deep_link_routes', []);
        if (! in_array($routeName, $allowed, true) || ! Route::has($routeName)) {
            return url('/');
        }

        $clean = $this->filterQuery($query);
        $url = route($routeName);

        return $clean === [] ? $url : $url.'?'.http_build_query($clean);
    }

    /**
     * @param  array<string, scalar|null>  $query
     * @return array<string, scalar>
     */
    private function filterQuery(array $query): array
    {
        $out = [];
        foreach ($query as $key => $value) {
            if (! is_string($key) || ! in_array($key, self::SAFE_QUERY_KEYS, true)) {
                continue;
            }
            if ($value === null || $value === '' || $value === false) {
                continue;
            }
            $out[$key] = $value === true ? 1 : $value;
        }

        return $out;
    }
}