<?php

namespace App\Services\Widgets;

use App\Models\AiReciteAttempt;
use App\Models\User;
use App\Services\Parent\ParentFamilyDashboardService;
use App\Services\Teacher\TeacherDashboardService;
use App\Support\ParentFeatures;
use App\Support\QuranMetadata;
use App\Support\PlatformContextResolver;
use App\Enums\PlatformContext;
use App\Support\TeacherFeatures;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class WidgetSnapshotService
{
    public function __construct(
        private readonly WidgetDeepLinkBuilder $links,
        private readonly TeacherDashboardService $teacherDashboard,
        private readonly TeacherWidgetSnapshotService $teacherWidgets,
        private readonly StudentWidgetSnapshotService $studentWidgets,
        private readonly ParentWidgetSnapshotService $parentWidgets,
        private readonly ParentFamilyDashboardService $parentDashboard,
        private readonly WidgetPreferencesService $preferences,
    ) {}

    /**
     * @param  list<string>|null  $only
     * @return array<string, mixed>
     */
    public function build(
        User $user,
        ?array $only = null,
        ?int $learningGroupId = null,
        ?int $studentId = null,
        ?PlatformContext $platform = null,
    ): array {
        $ttl = (int) config('widgets.cache_ttl_seconds', 120);
        $scopeKey = $learningGroupId !== null && $learningGroupId > 0 ? 'g'.$learningGroupId : 'gall';
        if ($studentId !== null && $studentId > 0) {
            $scopeKey .= '.s'.$studentId;
        }
        $cacheKey = sprintf(
            'widgets.snapshot.v2.%d.%s.%s.%s',
            (int) $user->id,
            $platform?->value ?? 'all',
            md5(json_encode($only ?? ['all'])),
            $scopeKey,
        );

        return Cache::remember($cacheKey, $ttl, function () use ($user, $only, $learningGroupId, $studentId, $platform) {
            $generatedAt = now();
            $widgets = [];
            $available = $this->widgetsForPlatform($this->availableWidgets($user), $platform);

            foreach ($available as $key) {
                if ($only !== null && $only !== [] && ! in_array($key, $only, true)) {
                    continue;
                }
                $widgets[$key] = match ($key) {
                    'last_memorisation_session' => $this->legacyLastMemorisationSession($user),
                    'continue_learning' => $this->studentWidgets->continueLearning($user, $generatedAt),
                    'todays_assignments' => $this->legacyTodaysAssignments($user),
                    'todays_learning' => $this->studentWidgets->todaysLearning($user, $generatedAt),
                    'smart_revision' => $this->studentWidgets->smartRevision($user, $generatedAt),
                    'student_shortcuts' => $this->studentWidgets->shortcuts($user),
                    'teacher_daily_overview' => $this->teacherDailyOverview($user),
                    'teacher_todays_teaching' => $this->teacherWidgets->todaysTeaching($user, $learningGroupId, $generatedAt),
                    'teacher_attendance' => $this->teacherWidgets->attendance($user, $learningGroupId, $generatedAt),
                    'teacher_students_needing_attention' => $this->teacherWidgets->studentsNeedingAttention($user, $learningGroupId, $generatedAt),
                    'parent_progress_summary' => $this->parentProgressSummary($user),
                    'parent_children_overview' => $this->parentWidgets->childrenOverview($user, $studentId, $generatedAt),
                    'parent_todays_homework' => $this->parentWidgets->todaysHomework($user, $studentId, $generatedAt),
                    'parent_teacher_updates' => $this->parentWidgets->teacherUpdates($user, $studentId, $generatedAt),
                    'last_played_recitation' => $this->lastPlayedRecitation($user),
                    default => null,
                };
            }

            return [
                'api_version' => (string) config('widgets.api_version', '1'),
                'snapshot_id' => (string) Str::uuid(),
                'generated_at' => $generatedAt->toIso8601String(),
                'ttl_seconds' => (int) config('widgets.cache_ttl_seconds', 120),
                'privacy' => 'aggregate',
                'roles' => $this->roleHints($user),
                'sync' => [
                    'server_time' => $generatedAt->toIso8601String(),
                    'cache_ttl_seconds' => (int) config('widgets.cache_ttl_seconds', 120),
                    'stale_after_seconds' => (int) config('widgets.cache_ttl_seconds', 120),
                ],
                'offline' => [
                    'sessions_download_supported' => true,
                    'assignments_cache_supported' => TeacherFeatures::learnerSectionEnabled(),
                    'ai_recite_requires_network' => true,
                    'tajweed_detection_available' => false,
                    'offline_ai_assessment_simulated' => false,
                ],
                'widgets' => $this->applyPrivacy($user, array_filter($widgets, fn ($value) => $value !== null)),
                'client_hints' => $this->preferences->clientHints($user, $generatedAt, (int) config('widgets.cache_ttl_seconds', 120)),
            ];
        });
    }

    /**
     * @param  array<string, mixed>  $widgets
     * @return array<string, mixed>
     */
    private function applyPrivacy(User $user, array $widgets): array
    {
        if ($this->preferences->shouldRedactTeacherStudentNames($user)) {
            $attention = $widgets['teacher_students_needing_attention'] ?? null;
            if (is_array($attention) && isset($attention['students']) && is_array($attention['students'])) {
                $attention['students'] = array_map(static function (array $row) {
                    $row['student_name'] = null;

                    return $row;
                }, $attention['students']);
                $widgets['teacher_students_needing_attention'] = $attention;
            }
        }

        return $widgets;
    }

    /**
     * @param  list<string>  $widgets
     * @return list<string>
     */
    public function widgetsForPlatform(array $widgets, ?PlatformContext $platform): array
    {
        if ($platform === null) {
            return $widgets;
        }

        return array_values(array_filter(
            $widgets,
            fn (string $key): bool => $this->widgetPlatform($key) === $platform,
        ));
    }

    public function widgetPlatform(string $key): PlatformContext
    {
        if (str_starts_with($key, 'teacher_')) {
            return PlatformContext::Teacher;
        }

        if (str_starts_with($key, 'parent_')) {
            return PlatformContext::Parent;
        }

        return PlatformContext::Learner;
    }

    /**
     * @return list<string>
     */
    public function availableWidgets(User $user): array
    {
        $widgets = [
            'continue_learning',
            'todays_learning',
            'smart_revision',
            'student_shortcuts',
            'last_memorisation_session',
            'last_played_recitation',
        ];

        if (TeacherFeatures::learnerSectionEnabled()) {
            $widgets[] = 'todays_assignments';
        }

        if (TeacherFeatures::enabled() && $user->isTeacher()) {
            $widgets[] = 'teacher_daily_overview';
            $widgets[] = 'teacher_todays_teaching';
            $widgets[] = 'teacher_attendance';
            $widgets[] = 'teacher_students_needing_attention';
        }

        if (ParentFeatures::enabled() && $user->isParent()) {
            $widgets[] = 'parent_progress_summary';
            $widgets[] = 'parent_children_overview';
            $widgets[] = 'parent_todays_homework';
            $widgets[] = 'parent_teacher_updates';
        }

        return $widgets;
    }

    /**
     * Back-compat slim payload for older widget clients.
     *
     * @return array<string, mixed>
     */
    private function legacyLastMemorisationSession(User $user): array
    {
        $full = $this->studentWidgets->continueLearning($user, now());
        if (! ($full['has_session'] ?? false)) {
            return [
                'has_session' => false,
                'deep_link' => $full['deep_link'] ?? $this->links->memorisation(['setup' => 1]),
            ];
        }

        return [
            'has_session' => true,
            'session_id' => $full['session_id'] ?? null,
            'status' => $full['status'] ?? null,
            'unfinished' => (bool) ($full['resumable'] ?? false),
            'surah_number' => $full['surah_number'] ?? null,
            'surah_name' => $full['surah_name'] ?? null,
            'ayah_number' => $full['ayah_number'] ?? null,
            'last_activity_at' => $full['last_activity_at'] ?? null,
            'duration_seconds' => $full['duration_seconds'] ?? 0,
            'deep_link' => $full['deep_link'] ?? $this->links->memorisation(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function legacyTodaysAssignments(User $user): array
    {
        $full = $this->studentWidgets->todaysLearning($user, now());
        if (! ($full['available'] ?? true)) {
            return ['available' => false];
        }

        $items = [];
        foreach ($full['items'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            if (($row['due_bucket'] ?? null) !== 'today' && ($row['due_bucket'] ?? null) !== 'overdue') {
                continue;
            }
            $items[] = [
                'recipient_id' => $row['recipient_id'] ?? null,
                'surah_number' => $row['surah_number'] ?? null,
                'surah_label' => $row['surah_label'] ?? null,
                'due_at' => $row['due_at'] ?? null,
                'category' => $row['task_kind'] ?? null,
                'deep_link' => $row['deep_link'] ?? null,
            ];
            if (count($items) >= 5) {
                break;
            }
        }

        return [
            'available' => true,
            'due_today_count' => (int) ($full['counts']['due_today'] ?? count($items)),
            'items' => $items,
            'deep_link' => $full['deep_link'] ?? $this->links->dashboard(['tab' => 'assignments']),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function teacherDailyOverview(User $user): ?array
    {
        if (! TeacherFeatures::enabled() || ! $user->isTeacher()) {
            return null;
        }

        $overview = $this->teacherDashboard->widgetDailyOverview($user);

        return [
            ...$overview,
            'deep_link' => $this->links->teacherDashboard(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parentProgressSummary(User $user): ?array
    {
        if (! ParentFeatures::enabled() || ! $user->isParent()) {
            return null;
        }

        $summary = $this->parentDashboard->widgetProgressSummary($user);

        return [
            ...$summary,
            'deep_link' => $this->links->parentDashboard(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function lastPlayedRecitation(User $user): array
    {
        $attempt = AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->validScored()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first([
                'id',
                'accuracy_percent',
                'band',
                'ayah_range',
                'duration_ms',
                'created_at',
                'peek_used',
            ]);

        if (! $attempt) {
            return [
                'has_attempt' => false,
                'deep_link' => $this->links->memorisation(),
            ];
        }

        $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
        $surah = (int) ($range['surah'] ?? $range['surah_number'] ?? 0);
        $from = (int) ($range['from'] ?? $range['ayah_start'] ?? 0);
        $to = (int) ($range['to'] ?? $range['ayah_end'] ?? $from);

        return [
            'has_attempt' => true,
            'attempt_id' => (int) $attempt->id,
            'accuracy_percent' => $attempt->accuracy_percent !== null ? (int) $attempt->accuracy_percent : null,
            'band' => $attempt->band,
            'surah_number' => $surah > 0 ? $surah : null,
            'surah_name' => $surah > 0 ? QuranMetadata::name($surah) : null,
            'ayah_start' => $from > 0 ? $from : null,
            'ayah_end' => $to > 0 ? $to : null,
            'played_at' => $attempt->created_at?->toIso8601String(),
            'duration_ms' => (int) ($attempt->duration_ms ?? 0),
            'deep_link' => $this->links->dashboard(['tab' => 'progress']),
        ];
    }

    /**
     * @return list<string>
     */
    private function roleHints(User $user): array
    {
        return array_map(
            fn (PlatformContext $context) => $context->value,
            PlatformContextResolver::availableFor($user),
        );
    }
}