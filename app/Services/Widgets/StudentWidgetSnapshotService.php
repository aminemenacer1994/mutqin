<?php

namespace App\Services\Widgets;

use App\Enums\UserSessionStatus;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Learning\SessionAnalysisQueryService;
use App\Services\Learning\StudentAssignmentListService;
use App\Services\NextSessionRecommendationService;
use App\Services\RevisionReminders\RevisionReminderQueryService;
use App\Services\SessionLifecycleService;
use App\Services\Achievements\PracticePreferences;
use App\Support\Madani\QpcV2PageAdapter;
use App\Support\QuranMetadata;
use App\Support\TeacherFeatures;
use Illuminate\Support\Carbon;

/**
 * Learner home-screen widgets: today's work, revision care, and resume session.
 * Privacy-safe on shared devices; no teacher names or class rankings.
 */
class StudentWidgetSnapshotService
{
    public const DEFAULT_SHORTCUT_IDS = ['mushaf', 'hide', 'recite', 'listen'];

    public const ALLOWED_SHORTCUT_IDS = [
        'mushaf', 'hide', 'recite', 'listen', 'memorise', 'revise', 'one', 'find', 'saved',
    ];

    public function __construct(
        private readonly WidgetDeepLinkBuilder $links,
        private readonly SessionLifecycleService $sessions,
        private readonly RevisionReminderQueryService $revisionReminders,
        private readonly NextSessionRecommendationService $recommendations,
        private readonly StudentAssignmentListService $assignmentList,
        private readonly SessionAnalysisQueryService $sessionAnalysis,
        private readonly PracticePreferences $practicePreferences,
        private readonly QpcV2PageAdapter $pages,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function todaysLearning(User $user, Carbon $generatedAt): array
    {
        if (! TeacherFeatures::learnerSectionEnabled()) {
            return [
                'available' => false,
                'is_empty' => true,
                'empty_state' => 'teacher_section_off',
                'last_updated_at' => $generatedAt->toIso8601String(),
                'deep_link' => $this->links->dashboard(['tab' => 'assignments']),
            ];
        }

        $batches = [
            $this->assignmentList->page($user, ['status' => 'revision', 'due' => 'all', 'sort' => 'priority', 'page' => 1, 'limit' => 4]),
            $this->assignmentList->page($user, ['status' => 'todo', 'due' => 'overdue', 'sort' => 'priority', 'page' => 1, 'limit' => 6]),
            $this->assignmentList->page($user, ['status' => 'todo', 'due' => 'today', 'sort' => 'priority', 'page' => 1, 'limit' => 6]),
            $this->assignmentList->page($user, ['status' => 'progress', 'due' => 'all', 'sort' => 'priority', 'page' => 1, 'limit' => 4]),
            $this->assignmentList->page($user, ['status' => 'todo', 'due' => 'upcoming', 'sort' => 'priority', 'page' => 1, 'limit' => 3]),
        ];

        $seen = [];
        $items = [];
        foreach ($batches as $page) {
            foreach ($page['assignments'] ?? [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $id = (int) ($row['id'] ?? 0);
                if ($id <= 0 || isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                $items[] = $this->presentLearningTask($row);
                if (count($items) >= 10) {
                    break 2;
                }
            }
        }

        $dueToday = 0;
        $overdue = 0;
        $inProgress = 0;
        foreach ($items as $item) {
            match ($item['due_bucket'] ?? null) {
                'overdue' => $overdue++,
                'today' => $dueToday++,
                default => null,
            };
            if (($item['status'] ?? null) === 'in_progress') {
                $inProgress++;
            }
        }

        $isEmpty = $items === [];

        return [
            'available' => true,
            'items' => $items,
            'counts' => [
                'total' => count($items),
                'due_today' => $dueToday,
                'overdue' => $overdue,
                'in_progress' => $inProgress,
            ],
            'is_empty' => $isEmpty,
            'empty_state' => $isEmpty ? 'nothing_scheduled' : null,
            'encouragement_key' => $isEmpty ? 'widget_todays_learning_clear' : null,
            'last_updated_at' => $generatedAt->toIso8601String(),
            'deep_link' => $this->links->dashboard(['tab' => 'assignments']),
            'links' => [
                'assignments' => $this->links->dashboard(['tab' => 'assignments']),
                'learning' => $this->links->dashboard(['tab' => 'learning']),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function smartRevision(User $user, Carbon $generatedAt): array
    {
        $reminders = $this->revisionReminders->dashboardCard($user);
        $recommendation = null;

        try {
            $next = $this->recommendations->recommend($user);
            if (is_array($next) && ! empty($next['surah_number'])) {
                $surah = (int) $next['surah_number'];
                $from = (int) ($next['ayah_start'] ?? 0);
                $to = (int) ($next['ayah_end'] ?? $from);
                $recommendation = [
                    'recommendation_id' => isset($next['recommendation_id']) ? (int) $next['recommendation_id'] : null,
                    'surah_number' => $surah,
                    'surah_name' => QuranMetadata::name($surah),
                    'ayah_start' => $from,
                    'ayah_end' => $to,
                    'technique' => $next['technique'] ?? null,
                    'deep_link' => $this->links->memorisation(array_filter([
                        'recommendation' => $next['recommendation_id'] ?? null,
                        'surah' => $surah,
                        'from' => $from,
                        'to' => $to > 0 ? $to : null,
                    ])),
                ];
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $primary = is_array($reminders['primary'] ?? null) ? $reminders['primary'] : null;
        $revisionPrimary = null;
        if ($primary) {
            $revisionPrimary = [
                'reminder_id' => (int) ($primary['id'] ?? 0),
                'bucket' => $primary['bucket'] ?? null,
                'surah_number' => (int) ($primary['surah_number'] ?? 0),
                'surah_name' => $primary['surah_name'] ?? null,
                'ayah_start' => (int) ($primary['ayah_start'] ?? 0),
                'ayah_end' => (int) ($primary['ayah_end'] ?? 0),
                'deep_link' => isset($primary['href']) ? (string) $primary['href'] : $this->links->memorisation(['goal' => 'revise']),
            ];
        }

        $weakAyahs = [];
        try {
            $stats = $this->sessionAnalysis->dashboardStats($user);
            foreach (is_array($stats['weakest_ayahs'] ?? null) ? $stats['weakest_ayahs'] : [] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $surah = (int) ($row['surah_number'] ?? 0);
                $ayah = (int) ($row['ayah'] ?? $row['ayah_number'] ?? 0);
                if ($surah <= 0 || $ayah <= 0) {
                    continue;
                }
                $weakAyahs[] = [
                    'surah_number' => $surah,
                    'surah_name' => $row['surah_name'] ?? QuranMetadata::name($surah),
                    'ayah_number' => $ayah,
                    'needs_practice' => (bool) ($row['needs_practice'] ?? true),
                    'deep_link' => $this->links->memorisation([
                        'surah' => $surah,
                        'from' => $ayah,
                        'goal' => 'revise',
                    ]),
                ];
                if (count($weakAyahs) >= 3) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        $outstanding = (int) ($reminders['outstanding_count'] ?? 0);
        $isEmpty = $outstanding === 0 && $recommendation === null && $weakAyahs === [];

        return [
            'outstanding_count' => $outstanding,
            'due_today_count' => (int) ($reminders['due_today_count'] ?? 0),
            'overdue_count' => (int) ($reminders['overdue_count'] ?? 0),
            'primary_reminder' => $revisionPrimary,
            'next_session_recommendation' => $recommendation,
            'weak_ayahs' => $weakAyahs,
            'is_empty' => $isEmpty,
            'empty_state' => $isEmpty ? 'caught_up' : null,
            'encouragement_key' => $isEmpty ? 'widget_smart_revision_clear' : null,
            'last_updated_at' => $generatedAt->toIso8601String(),
            'deep_link' => $this->links->dashboard(['tab' => 'revision']),
            'links' => [
                'revision' => $this->links->dashboard(['tab' => 'revision']),
                'primary_reminder' => $revisionPrimary['deep_link'] ?? null,
                'recommendation' => $recommendation['deep_link'] ?? null,
            ],
        ];
    }

    /**
     * Resume the latest unfinished or recent session with surah, ayah, page and mode.
     *
     * @return array<string, mixed>
     */
    public function continueLearning(User $user, Carbon $generatedAt): array
    {
        $unfinished = $this->sessions->currentUnfinished($user);
        if ($unfinished) {
            return $this->presentContinueSession($user, $unfinished, $generatedAt, true);
        }

        $session = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->first();

        if (! $session) {
            return [
                'has_session' => false,
                'is_empty' => true,
                'empty_state' => 'no_recent_session',
                'encouragement_key' => 'widget_continue_fresh',
                'last_updated_at' => $generatedAt->toIso8601String(),
                'deep_link' => $this->links->memorisation(['setup' => 1]),
                'links' => [
                    'start' => $this->links->memorisation(['setup' => 1]),
                    'mushaf' => $this->links->memorisation(['view' => 'madani_mushaf']),
                ],
            ];
        }

        return $this->presentContinueSession($user, $session, $generatedAt, $this->sessions->isUnfinished($session));
    }

    /**
     * @return array<string, mixed>
     */
    public function shortcuts(User $user): array
    {
        $configured = $this->practicePreferences->homeShortcuts($user);
        $shortcuts = [];
        foreach ($configured as $id) {
            $shortcuts[] = [
                'id' => $id,
                'deep_link' => $this->shortcutHref($id),
            ];
        }

        return [
            'shortcut_ids' => $configured,
            'shortcuts' => $shortcuts,
            'configurable' => true,
            'allowed_ids' => self::ALLOWED_SHORTCUT_IDS,
            'default_ids' => self::DEFAULT_SHORTCUT_IDS,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function presentLearningTask(array $row): array
    {
        $assignment = is_array($row['assignment'] ?? null) ? $row['assignment'] : [];
        $surah = (int) ($assignment['surah_number'] ?? 0);
        $recipientId = (int) ($row['id'] ?? 0);
        $status = (string) ($row['status'] ?? '');
        $dueAt = isset($assignment['due_at']) ? (string) $assignment['due_at'] : null;
        $dueBucket = $this->dueBucket($dueAt, (string) ($row['task_state'] ?? ''));

        return [
            'recipient_id' => $recipientId,
            'task_kind' => $this->taskKind($assignment),
            'status' => $status,
            'review_state' => $row['review_state'] ?? null,
            'completion_state' => $row['task_state_display'] ?? $row['display_status'] ?? null,
            'due_at' => $dueAt,
            'due_bucket' => $dueBucket,
            'surah_number' => $surah > 0 ? $surah : null,
            'surah_label' => $surah > 0 ? QuranMetadata::passageLabel(
                $surah,
                (int) ($assignment['ayah_start'] ?? 0),
                (int) ($assignment['ayah_end'] ?? 0),
            ) : null,
            'deep_link' => $this->links->dashboard([
                'tab' => 'assignments',
                'assignment_recipient' => $recipientId,
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $assignment
     */
    private function taskKind(array $assignment): string
    {
        $activity = (string) ($assignment['activity'] ?? '');
        if (in_array($activity, ['nazra', 'hifz', 'tajweed', 'revision'], true)) {
            return $activity;
        }

        $hifz = (string) ($assignment['hifz_category'] ?? '');
        if (in_array($hifz, ['sabaq', 'sabqi', 'manzil'], true)) {
            return $hifz;
        }

        return 'revision';
    }

    private function dueBucket(?string $dueAt, string $taskState): ?string
    {
        if ($taskState === 'done' || $dueAt === null || $dueAt === '') {
            return null;
        }
        try {
            $due = Carbon::parse($dueAt)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
        $today = now()->startOfDay();
        if ($due->lessThan($today)) {
            return 'overdue';
        }
        if ($due->equalTo($today)) {
            return 'today';
        }

        return 'upcoming';
    }

    /**
     * @return array<string, mixed>
     */
    private function presentContinueSession(
        User $user,
        UserSession $session,
        Carbon $generatedAt,
        bool $resumable,
    ): array {
        $meta = is_array($session->metadata) ? $session->metadata : [];
        $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];
        $surah = (int) ($session->surah_number ?? $config['chapterId'] ?? 0);
        $ayah = (int) ($session->ayah_number ?? $config['rangeStart'] ?? 0);
        $rangeEnd = (int) ($config['rangeEnd'] ?? $ayah);
        $page = ($surah > 0 && $ayah > 0) ? $this->safePageForVerse($surah, $ayah) : null;
        $learningMode = $this->learningMode($session, $meta, $config);
        $status = $session->status instanceof UserSessionStatus
            ? $session->status->value
            : (string) $session->status;

        $query = array_filter([
            'resume' => $resumable ? 1 : null,
            'session' => $resumable ? (int) $session->id : null,
            'surah' => $surah > 0 ? $surah : null,
            'from' => $ayah > 0 ? $ayah : null,
            'to' => $rangeEnd > $ayah ? $rangeEnd : null,
        ]);

        return [
            'has_session' => true,
            'session_id' => (int) $session->id,
            'resumable' => $resumable,
            'status' => $status,
            'surah_number' => $surah > 0 ? $surah : null,
            'surah_name' => $surah > 0 ? QuranMetadata::name($surah) : null,
            'ayah_number' => $ayah > 0 ? $ayah : null,
            'ayah_end' => $rangeEnd > 0 ? $rangeEnd : null,
            'page_number' => $page,
            'learning_mode' => $learningMode,
            'last_activity_at' => $session->last_activity_at?->toIso8601String(),
            'duration_seconds' => (int) ($session->session_duration_seconds ?? 0),
            'is_empty' => false,
            'last_updated_at' => $generatedAt->toIso8601String(),
            'deep_link' => $this->links->memorisation($query !== [] ? $query : ['setup' => 1]),
            'links' => [
                'resume' => $this->links->memorisation(array_filter([
                    'resume' => 1,
                    'session' => (int) $session->id,
                ])),
                'passage' => $this->links->memorisation(array_filter([
                    'surah' => $surah > 0 ? $surah : null,
                    'from' => $ayah > 0 ? $ayah : null,
                    'to' => $rangeEnd > $ayah ? $rangeEnd : null,
                ])),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $config
     */
    private function learningMode(UserSession $session, array $meta, array $config): ?string
    {
        $goal = $config['goal'] ?? $meta['goal'] ?? $meta['sessionGoal'] ?? null;
        if (is_string($goal) && $goal !== '') {
            return $goal;
        }
        $technique = $config['technique'] ?? $meta['technique'] ?? null;
        if (is_string($technique) && $technique !== '') {
            return $technique;
        }
        $mode = $session->memorisation_mode;
        if (is_string($mode) && $mode !== '') {
            return $mode;
        }

        return null;
    }

    private function safePageForVerse(int $surah, int $ayah): ?int
    {
        try {
            $page = $this->pages->pageForVerse($surah, $ayah);

            return $page > 0 ? $page : null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private function shortcutHref(string $toolId): string
    {
        $id = strtolower(trim($toolId));

        return match ($id) {
            'revise' => $this->links->memorisation(['goal' => 'revise', 'return' => 'dashboard']),
            'recite' => $this->links->memorisation(['goal' => 'test', 'return' => 'dashboard']),
            'mushaf' => $this->links->memorisation(['view' => 'madani_mushaf', 'return' => 'dashboard']),
            'hide' => $this->links->memorisation([
                'setup' => 1,
                'goal' => 'memorise',
                'technique' => 'blur',
                'return' => 'dashboard',
            ]),
            'listen' => $this->links->memorisation([
                'setup' => 1,
                'goal' => 'memorise',
                'practice_tool' => 'talqin',
                'return' => 'dashboard',
            ]),
            'one' => $this->links->memorisation([
                'setup' => 1,
                'goal' => 'memorise',
                'practice_tool' => 'focus',
                'return' => 'dashboard',
            ]),
            'find' => $this->links->memorisation(['panel' => 'find', 'return' => 'dashboard']),
            'saved' => $this->links->memorisation(['panel' => 'saved', 'return' => 'dashboard']),
            default => $this->links->memorisation(['goal' => 'memorise', 'return' => 'dashboard']),
        };
    }
}