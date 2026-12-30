<?php

namespace App\Services;

use App\Enums\RecommendationStatus;
use App\Enums\RecommendationType;
use App\Enums\UserSessionStatus;
use App\Models\AiReciteAttempt;
use App\Models\AyahNote;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherRecitationReview;
use App\Models\LearningAnalytic;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationPracticePlan;
use App\Models\MemorisationProgress;
use App\Models\MemorisationSyncState;
use App\Models\MemorisationWeakSpot;
use App\Models\SessionRecommendation;
use App\Models\User;
use App\Models\UserLastPosition;
use App\Models\UserSession;
use App\Services\Achievements\AchievementService;
use App\Services\Achievements\PracticeEvidenceService;
use App\Services\Learning\AiReciteAttemptAudioService;
use App\Services\Learning\LearningHistoryComposer;
use App\Services\Learning\ProgressOverviewService;
use App\Services\Learning\SessionAnalysisQueryService;
use App\Services\Memorisation\RecitationScoringThresholds;
use App\Services\Parent\ParentLearningReportPeriods;
use App\Services\RevisionReminders\RevisionReminderQueryService;
use App\Support\QuranMetadata;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Aggregates authenticated-user dashboard data from existing learning tables.
 * Never accepts a client-supplied user id — always scopes via the given User.
 */
class DashboardService
{
    private const BUILD_CACHE_TTL_SECONDS = 90;

    /** @var Collection<int, MemorisationWeakSpot>|null */
    private ?Collection $dashboardWeakSpotRows = null;

    public function __construct(
        private readonly SessionLifecycleService $lifecycle,
        private readonly MainMemorisationPositionService $mainPosition,
        private readonly SessionAnalysisQueryService $sessionAnalysis,
    ) {}

    public static function forgetForUser(User $user): void
    {
        try {
            foreach (['v1', 'v2'] as $version) {
                Cache::forget('dashboard:'.$version.':'.$user->id.':7');
                Cache::forget('dashboard:'.$version.':'.$user->id.':30');
            }
            foreach ([25, 50, 100, 101, 200] as $limit) {
                Cache::forget('dashboard:activity:v1:'.$user->id.':'.$limit);
                Cache::forget('dashboard:activity:v2:'.$user->id.':'.$limit);
                Cache::forget('dashboard:activity:v3:'.$user->id.':'.$limit);
                Cache::forget('dashboard:activity:v4:'.$user->id.':'.$limit);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, int $chartDays = 30): array
    {
        $chartDays = in_array($chartDays, [7, 30], true) ? $chartDays : 30;
        $skipCache = app()->runningUnitTests() && ! config('mutqin.perf_benchmarks', false);
        if ($skipCache) {
            return $this->buildFresh($user, $chartDays);
        }

        $cacheKey = 'dashboard:v2:'.$user->id.':'.$chartDays;

        return Cache::remember($cacheKey, self::BUILD_CACHE_TTL_SECONDS, function () use ($user, $chartDays) {
            return $this->utf8Safe($this->buildFresh($user, $chartDays));
        });
    }

    /**
     * Minimal payload so the dashboard page can render after a build failure.
     *
     * @return array<string, mixed>
     */
    public function emptyPayload(User $user, int $chartDays = 30): array
    {
        $chartDays = in_array($chartDays, [7, 30], true) ? $chartDays : 30;
        $firstName = $this->firstName($user);

        return [
            'meta' => [
                'owner_id' => (int) $user->id,
                'generated_at' => now()->toIso8601String(),
                'chart_days' => $chartDays,
            ],
            'welcome' => [
                'greeting' => 'Assalamu alaikum, '.$firstName,
                'first_name' => $firstName,
                'supporting_message' => 'Continue gently from where you left off.',
                'message_key' => 'supporting_message',
            ],
            'continue' => [
                'action_type' => 'start_new',
                'cta_key' => 'cta_start',
                'cta_label' => 'Begin memorising',
                'message_key' => 'msg_start_new',
                'href' => $this->memorisationHref(),
                'session_id' => null,
                'recommendation_id' => null,
                'surah_number' => null,
                'surah_name' => null,
                'ayah_start' => null,
                'ayah_end' => null,
                'last_ayah' => null,
                'completion_percent' => null,
                'last_activity_at' => null,
                'recommended_technique' => null,
                'message' => 'Open memorisation to start a new session.',
            ],
            'recommended_next' => null,
            'daily_revision' => [
                'due_items' => [],
                'due_total' => 0,
                'weak_items' => [],
                'weak_total' => 0,
                'weak_locked' => true,
                'recommended_practice' => null,
            ],
            'revision_reminders' => [
                'outstanding_count' => 0,
                'due_today_count' => 0,
                'overdue_count' => 0,
                'upcoming_count' => 0,
                'items' => [],
                'primary' => null,
                'preferences' => [
                    'in_app' => true,
                    'email' => false,
                    'snooze_hours' => 4,
                    'max_emails_per_day' => 1,
                ],
            ],
            'ai_recite_stats' => $this->emptyAiReciteStats(),
            'basic_analytics' => $this->basicAnalytics(
                $user,
                ['points' => []],
                ['sessions' => 0, 'active_days' => 0],
                ProgressOverviewService::empty($chartDays),
                $this->emptyAiReciteStats(),
            ),
            'learning' => ProgressOverviewService::empty($chartDays),
            'journey' => $this->emptyJourney(),
            'snapshot' => [
                'completed_sessions' => ['value' => 0, 'change_7d' => 0, 'label' => 'Completed sessions', 'context' => 'Fully finished ranges only'],
                'saved_sessions' => ['value' => 0, 'change_7d' => null, 'label' => 'Saved sessions', 'context' => 'Resumable or explicitly saved'],
                'memorised_ayahs' => ['value' => 0, 'change_7d' => 0, 'label' => 'Memorised ayahs', 'context' => 'Confirmed memorisation progress'],
                'ai_recite_attempts' => ['value' => 0, 'change_7d' => 0, 'label' => 'AI Recite attempts', 'context' => 'Submitted recitation checks'],
                'notes' => ['value' => 0, 'change_7d' => 0, 'label' => 'Notes and reflections', 'context' => 'Your private ayah notes'],
            ],
            'progress' => [
                'current_surah_number' => null,
                'current_surah_name' => null,
                'ayah_start' => null,
                'ayah_end' => null,
                'current_ayah' => null,
                'memorised_ayah_count' => 0,
                'learning_ayah_count' => 0,
                'surah_ayah_count' => null,
                'surah_practised_ayah_count' => 0,
                'surah_memorised_ayah_count' => 0,
                'active_plan_completion_percent' => null,
                'active_plan_title' => null,
                'range_completion_percent' => null,
                'surah_completion_percent' => null,
                'last_activity_at' => null,
            ],
            'chart' => [
                'days' => $chartDays,
                'metric' => 'ayahs_memorised',
                'secondary_metric' => 'sessions_completed',
                'points' => [],
                'summary' => 'No memorisation yet in this period. Even a few quiet minutes with the Qur’an bring barakah.',
                'summary_key' => 'chart_summary_empty',
                'summary_params' => [
                    'days' => $chartDays,
                    'ayahs' => 0,
                    'sessions' => 0,
                    'active_days' => 0,
                ],
                'is_empty' => true,
            ],
            'week_summary' => [
                'sessions' => 0,
                'ai_checks' => 0,
                'ayahs_practised' => 0,
                'is_empty' => true,
                'from' => now()->startOfWeek()->toDateString(),
                'to' => now()->endOfDay()->toDateString(),
            ],
            'weaknesses' => [
                'mode' => 'locked',
                'items' => [],
                'all_items' => [],
                'total' => 0,
                'has_more' => false,
                'history_count' => 0,
                'view_all_href' => null,
                'empty_title' => 'Alhamdulillah — nothing needs special attention right now.',
                'empty_message' => 'Repeated weak-area history is part of Premium. The latest check is shown.',
                'empty_title_key' => 'weak_empty_title',
                'empty_message_key' => 'weak_locked',
            ],
            'activity' => [],
            'retention' => [
                'streak_days' => 0,
                'streak_broken' => false,
                'has_history' => false,
                'last_activity_at' => null,
                'chips' => [],
            ],
            'achievements' => app(AchievementService::class)->emptyWidget(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFresh(User $user, int $chartDays): array
    {
        $this->dashboardWeakSpotRows = $this->queryDashboardWeakSpotRows($user);

        try {
            return $this->buildFreshPayload($user, $chartDays);
        } finally {
            $this->dashboardWeakSpotRows = null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildFreshPayload(User $user, int $chartDays): array
    {
        $unfinished = $this->lifecycle->currentUnfinished($user);
        $lastPosition = UserLastPosition::query()->where('user_id', $user->id)->first();
        $activePlan = MemorisationPracticePlan::query()
            ->where('user_id', $user->id)
            ->where('status', MemorisationPracticePlan::STATUS_ACTIVE)
            ->latest('started_at')
            ->latest('id')
            ->first();
        $openRecommendation = $this->resolveOpenRecommendation($user);

        $main = $this->mainPosition->get($user);
        $snapshot = $this->buildSnapshot($user);
        $progress = $this->buildProgress($user, $unfinished, $lastPosition, $activePlan, $main);
        $chart = $this->buildActivityChart($user, $chartDays);
        $weekSummary = $this->buildWeekSummary($user);
        $weaknesses = $this->buildWeaknesses($user);
        $activity = $this->buildRecentActivity($user);
        $retention = $this->buildRetention($user, $unfinished, $openRecommendation, $activePlan);
        $continue = $this->buildContinueCard(
            $user,
            $unfinished,
            $lastPosition,
            $openRecommendation,
            $activePlan,
            $main
        );
        $recommendedNext = $this->buildRecommendedNext($openRecommendation);
        $dailyRevision = $this->buildDailyRevision($user, $recommendedNext);
        $journey = $this->buildJourney($user, $main, $continue, $retention, $weaknesses);
        $aiReciteStats = $this->sessionAnalysis->dashboardStats($user);
        try {
            $learning = (new ProgressOverviewService)->build($user, $chartDays, $weaknesses, $dailyRevision);
        } catch (\Throwable $e) {
            report($e);
            $learning = ProgressOverviewService::empty($chartDays);
        }

        try {
            $achievements = app(AchievementService::class)->dashboardWidget($user);
        } catch (\Throwable $e) {
            report($e);
            $achievements = app(AchievementService::class)->emptyWidget();
        }

        try {
            $revisionReminders = app(RevisionReminderQueryService::class)
                ->dashboardCard($user);
        } catch (\Throwable $e) {
            report($e);
            $revisionReminders = [
                'outstanding_count' => 0,
                'due_today_count' => 0,
                'overdue_count' => 0,
                'upcoming_count' => 0,
                'items' => [],
                'primary' => null,
                'preferences' => [
                    'in_app' => true,
                    'email' => false,
                    'snooze_hours' => 4,
                    'max_emails_per_day' => 1,
                ],
            ];
        }

        return [
            'meta' => [
                'owner_id' => (int) $user->id,
                'generated_at' => now()->toIso8601String(),
                'chart_days' => $chartDays,
            ],
            'welcome' => [
                'greeting' => 'Assalamu alaikum, '.$this->firstName($user),
                'first_name' => $this->firstName($user),
                'supporting_message' => 'Continue gently from where you left off.',
                'message_key' => 'supporting_message',
            ],
            'continue' => $continue,
            'recommended_next' => $recommendedNext,
            'daily_revision' => $dailyRevision,
            'revision_reminders' => $revisionReminders,
            'ai_recite_stats' => $aiReciteStats,
            'basic_analytics' => $this->basicAnalytics($user, $chart, $weekSummary, $learning, $aiReciteStats),
            'learning' => $learning,
            'journey' => $journey,
            'snapshot' => $snapshot,
            'progress' => $progress,
            'chart' => $chart,
            'week_summary' => $weekSummary,
            'weaknesses' => $weaknesses,
            'activity' => $activity,
            'retention' => $retention,
            'achievements' => $achievements,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Simple progress for every plan. Wording accuracy is the AI word match, never Tajweed.
     *
     * @param  array<string, mixed>  $chart
     * @param  array<string, mixed>  $weekSummary
     * @param  array<string, mixed>  $learning
     * @param  array<string, mixed>  $aiReciteStats
     * @return array<string, mixed>
     */
    private function basicAnalytics(User $user, array $chart, array $weekSummary, array $learning, array $aiReciteStats): array
    {
        $todayKey = now()->toDateString();
        $todayPoint = null;
        foreach ($chart['points'] ?? [] as $point) {
            if (is_array($point) && ($point['date'] ?? '') === $todayKey) {
                $todayPoint = $point;
                break;
            }
        }

        $memorised = $learning['metrics']['memorised']['value'] ?? 0;

        return [
            'today_sessions' => (int) ($todayPoint['sessions_completed'] ?? 0),
            'today_ayahs' => (int) ($todayPoint['ayahs_memorised'] ?? $todayPoint['primary'] ?? 0),
            'total_sessions' => (int) UserSession::query()
                ->where('user_id', $user->id)
                ->where('is_onboarding_example', false)
                ->whereIn('status', [
                    UserSessionStatus::Completed->value,
                    UserSessionStatus::EndedEarly->value,
                ])
                ->count(),
            'ai_wording_accuracy' => $aiReciteStats['average_accuracy'] ?? null,
            'weekly_sessions' => (int) ($weekSummary['sessions'] ?? 0),
            'weekly_active_days' => (int) ($weekSummary['active_days'] ?? 0),
            'memorised_ayahs' => is_numeric($memorised) ? (int) $memorised : 0,
            'accuracy_basis' => 'ai_wording',
        ];
    }

    private function emptyAiReciteStats(): array
    {
        return [
            'source' => AiReciteAttempt::SOURCE_DASHBOARD,
            'total_attempts' => 0,
            'average_accuracy' => null,
            'recent_accuracy' => null,
            'best_accuracy' => null,
            'ayahs_tested' => 0,
            'peek_used_count' => 0,
            'peek_used_percent' => null,
            'improvement' => null,
            'weakest_ayahs' => [],
            'missed_words' => [],
            'recent_attempts' => [],
            'last_location' => null,
        ];
    }

    /**
     * Full chronological activity log for the dashboard drawer and Activity page.
     * Includes sessions, AI Recite checks, and notes with dates/outcomes.
     *
     * Copy is client-localised via outcome_key / structured surah+ayah fields.
     * Filtered requests are not cached. The unfiltered list keeps its previous shape.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function activityLog(User $user, int $limit = 100, array $filters = []): array
    {
        $limit = max(1, min(200, $limit));
        $filters = $this->normaliseActivityFilters($filters);
        $skipCache = $filters['active'] || (app()->runningUnitTests() && ! config('mutqin.perf_benchmarks', false));
        if ($skipCache) {
            return $this->buildActivityLog($user, $limit, $filters);
        }

        $cacheKey = 'dashboard:activity:v4:'.$user->id.':'.$limit;

        return Cache::remember($cacheKey, self::BUILD_CACHE_TTL_SECONDS, function () use ($user, $limit, $filters) {
            return $this->utf8Safe($this->buildActivityLog($user, $limit, $filters));
        });
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function buildActivityLog(User $user, int $limit, array $filters = []): array
    {
        $filters = $this->normaliseActivityFilters($filters);
        $scan = $filters['active'] ? 200 : $limit;
        $type = $filters['type'];
        $events = collect();

        if ($type === '' || $type === 'session') {
        UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->whereIn('status', [
                UserSessionStatus::Completed->value,
                UserSessionStatus::EndedEarly->value,
                UserSessionStatus::Paused->value,
                UserSessionStatus::Interrupted->value,
            ])
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->limit($scan)
            ->get([
                'id',
                'status',
                'surah_number',
                'ayah_number',
                'memorisation_mode',
                'metadata',
                'ended_at',
                'paused_at',
                'last_activity_at',
            ])
            ->each(function (UserSession $session) use ($events) {
                $status = UserSessionStatus::tryFromMixed($session->status);
                $meta = is_array($session->metadata) ? $session->metadata : [];
                $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];
                $surah = (int) ($session->surah_number ?? $config['chapterId'] ?? 0);
                $start = (int) ($config['rangeStart'] ?? 0);
                $end = (int) ($config['rangeEnd'] ?? 0);
                if ($start <= 0 && $session->ayah_number) {
                    $start = (int) $session->ayah_number;
                    $end = $start;
                }
                $practiceMode = strtolower(trim((string) (
                    $session->memorisation_mode
                    ?: ($config['sessionMode'] ?? $config['mode'] ?? ($meta['session_mode'] ?? ''))
                )));
                $canResume = $status?->isUnfinished() === true;

                [$outcomeKey, $activityStatus, $at] = match (true) {
                    $status === UserSessionStatus::Completed => [
                        'session_completed',
                        'completed',
                        $session->ended_at ?? $session->last_activity_at,
                    ],
                    $status === UserSessionStatus::EndedEarly => [
                        'session_ended_early',
                        'ended_early',
                        $session->ended_at ?? $session->last_activity_at,
                    ],
                    $status === UserSessionStatus::Paused => [
                        'session_saved',
                        'saved',
                        $session->paused_at ?? $session->last_activity_at,
                    ],
                    $status === UserSessionStatus::Interrupted => [
                        'session_interrupted',
                        'interrupted',
                        $session->last_activity_at ?? $session->paused_at,
                    ],
                    default => [null, null, null],
                };

                if (! $outcomeKey || ! $at) {
                    return;
                }

                $events->push($this->activityEvent([
                    'id' => 'session-'.$session->id,
                    'type' => 'session',
                    'source_id' => (int) $session->id,
                    'analysis_kind' => 'session',
                    'has_analysis' => false,
                    'surah_number' => $surah ?: null,
                    'surah_name' => $surah ? QuranMetadata::name($surah) : null,
                    'ayah_start' => $start > 0 ? $start : null,
                    'ayah_end' => $end > 0 ? $end : null,
                    'practice_mode' => $practiceMode,
                    'learning_area' => $this->activityLearningArea($practiceMode),
                    'activity_status' => $activityStatus,
                    'can_resume' => $canResume,
                    'resume_href' => $canResume
                        ? $this->memorisationHref([
                            'resume' => 1,
                            'session' => (int) $session->id,
                        ])
                        : null,
                    'outcome_key' => $outcomeKey,
                    'occurred_at' => Carbon::parse($at)->toIso8601String(),
                    'href' => ($surah > 0 && $start > 0)
                        ? $this->memorisationHref([
                            'surah' => $surah,
                            'from' => $start,
                            'to' => ($end ?: $start),
                        ])
                        : null,
                ]));
            });
        }

        if ($type === '' || $type === 'ai_check' || $type === 'teacher_review') {
            $attempts = AiReciteAttempt::query()
                ->where('user_id', $user->id)
                ->latest('id')
                ->limit($scan)
                ->get([
                    'id',
                    'user_id',
                    'teacher_assignment_recipient_id',
                    'ayah_range',
                    'band',
                    'accuracy_percent',
                    'audio_path',
                    'audio_expires_at',
                    'created_at',
                ]);
            $scoredIds = $attempts->isEmpty()
                ? collect()
                : AiReciteAttempt::query()->whereIn('id', $attempts->pluck('id'))
                    ->validWordingCheck()->pluck('id')->flip();
            $reviewStatus = [];
            if ($attempts->isNotEmpty()) {
                TeacherRecitationReview::query()
                    ->where('student_id', $user->id)
                    ->whereIn('ai_recite_attempt_id', $attempts->pluck('id'))
                    ->get(['ai_recite_attempt_id', 'status'])
                    ->each(function (TeacherRecitationReview $review) use (&$reviewStatus) {
                        $id = (int) $review->ai_recite_attempt_id;
                        $status = (string) $review->status;
                        if (($reviewStatus[$id] ?? null) === TeacherRecitationReview::REVIEWED) {
                            return;
                        }
                        if (in_array($status, [TeacherRecitationReview::PENDING, TeacherRecitationReview::REVIEWED], true)) {
                            $reviewStatus[$id] = $status;
                        }
                    });
            }
            $recipientIds = $attempts->pluck('teacher_assignment_recipient_id')->filter()->map(fn ($id) => (int) $id)->unique()->values();
            $recipients = $recipientIds->isEmpty()
                ? collect()
                : TeacherAssignmentRecipient::query()
                    ->where('student_id', $user->id)
                    ->whereIn('id', $recipientIds)
                    ->with('assignment.teacher:id,name')
                    ->get()
                    ->keyBy('id');
            $audio = app(AiReciteAttemptAudioService::class);

            $attempts->each(function (AiReciteAttempt $attempt) use ($events, $reviewStatus, $recipients, $audio, $user, $scoredIds) {
                $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
                $surah = (int) ($range['surah'] ?? $range['surahId'] ?? $range['surah_number'] ?? 0);
                $from = (int) ($range['from'] ?? $range['start'] ?? $range['ayah_start'] ?? 0);
                $to = (int) ($range['to'] ?? $range['end'] ?? $range['ayah_end'] ?? $from);
                $band = is_string($attempt->band) ? strtolower($attempt->band) : null;
                $accuracy = $attempt->accuracy_percent !== null ? (int) $attempt->accuracy_percent : null;
                $hasResult = $scoredIds->has($attempt->id);
                $recipient = $recipients->get((int) $attempt->teacher_assignment_recipient_id);
                $assignment = $recipient?->assignment;
                $activity = (string) ($assignment->activity ?? '');
                $kept = $audio->hasPlayableAudio($attempt) && $audio->canView($user, $attempt);

                $events->push($this->activityEvent([
                    'id' => 'ai-'.$attempt->id,
                    'type' => 'ai_check',
                    'source_id' => (int) $attempt->id,
                    'analysis_kind' => 'attempt',
                    'has_analysis' => $hasResult,
                    'surah_number' => $surah ?: null,
                    'surah_name' => $surah ? QuranMetadata::name($surah) : null,
                    'ayah_start' => $from > 0 ? $from : null,
                    'ayah_end' => $to > 0 ? $to : null,
                    'learning_area' => $this->activityLearningArea('', $activity),
                    'activity_status' => $hasResult ? 'scored' : 'no_result',
                    'teacher_review_status' => $reviewStatus[(int) $attempt->id] ?? null,
                    'recording_available' => $kept,
                    'recipient_id' => $recipient ? (int) $recipient->id : null,
                    'assignment_id' => $assignment ? (int) $assignment->id : null,
                    'teacher_name' => $assignment?->teacher?->name ?: null,
                    'outcome_key' => $hasResult ? 'ai_result' : 'ai_no_result',
                    'outcome_params' => $hasResult ? array_filter([
                        'band' => $band,
                        'accuracy' => $accuracy,
                    ], fn ($value) => $value !== null && $value !== '') : [],
                    'occurred_at' => optional($attempt->created_at)->toIso8601String(),
                    'href' => ($surah > 0 && $from > 0)
                        ? $this->memorisationHref([
                            'surah' => $surah,
                            'from' => $from,
                            'to' => ($to ?: $from),
                        ])
                        : null,
                ]));
            });
        }

        if ($type === '') {
        AyahNote::query()
            ->where('user_id', $user->id)
            ->latest('updated_at')
            ->latest('id')
            ->limit($scan)
            ->get(['id', 'surah_number', 'ayah_number', 'body', 'updated_at', 'created_at'])
            ->each(function (AyahNote $note) use ($events) {
                $body = trim((string) preg_replace('/\s+/u', ' ', (string) $note->body));
                $snippet = $body !== ''
                    ? (mb_strlen($body) > 96 ? mb_substr($body, 0, 96).'…' : $body)
                    : null;

                $events->push($this->activityEvent([
                    'id' => 'note-'.$note->id,
                    'type' => 'note',
                    'surah_number' => (int) $note->surah_number ?: null,
                    'surah_name' => QuranMetadata::name((int) $note->surah_number),
                    'ayah_start' => (int) $note->ayah_number ?: null,
                    'ayah_end' => (int) $note->ayah_number ?: null,
                    'outcome_key' => $snippet !== null ? 'note_body' : 'note_saved',
                    'outcome_params' => $snippet !== null ? ['body' => $snippet] : [],
                    'occurred_at' => optional($note->updated_at ?? $note->created_at)->toIso8601String(),
                    'href' => $this->memorisationHref([
                        'surah' => (int) $note->surah_number,
                        'from' => (int) $note->ayah_number,
                        'to' => (int) $note->ayah_number,
                    ]),
                ]));
            });

        MemorisationProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['memorised', 'mastered'])
            ->orderByDesc('completed_at')
            ->orderByDesc('updated_at')
            ->limit($scan)
            ->get(['id', 'surah_number', 'ayah_number', 'status', 'completed_at', 'updated_at'])
            ->each(function (MemorisationProgress $row) use ($events) {
                $at = $row->completed_at ?? $row->updated_at;
                if (! $at) {
                    return;
                }
                $events->push($this->activityEvent([
                    'id' => 'progress-'.$row->id,
                    'type' => 'ayah_memorised',
                    'surah_number' => (int) $row->surah_number ?: null,
                    'surah_name' => QuranMetadata::name((int) $row->surah_number),
                    'ayah_start' => (int) $row->ayah_number ?: null,
                    'ayah_end' => (int) $row->ayah_number ?: null,
                    'practice_mode' => 'memorisation',
                    'learning_area' => 'hifz',
                    'activity_status' => 'completed',
                    'outcome_key' => 'ayah_memorised',
                    'occurred_at' => Carbon::parse($at)->toIso8601String(),
                    'href' => $this->memorisationHref([
                        'surah' => (int) $row->surah_number,
                        'from' => (int) $row->ayah_number,
                        'to' => (int) $row->ayah_number,
                    ]),
                ]));
            });
        }

        if ($type === '' || $type === 'assignment' || $type === 'teacher_review') {
            foreach (app(LearningHistoryComposer::class)->events($user, $scan) as $event) {
                $events->push($this->activityEvent($event));
            }
        }

        $events = $events
            ->filter(fn ($event) => ! empty($event['occurred_at']))
            ->sortByDesc(fn ($event) => ($event['occurred_at'] ?? '').'|'.($event['id'] ?? ''));

        if ($filters['active']) {
            $events = $events
                ->filter(fn ($event) => $this->activityEventMatches($event, $filters))
                ->slice($filters['offset'])
                ->take($limit)
                ->values();
        } else {
            $events = $events->take($limit)->values();
        }

        $sessionIds = $events
            ->filter(fn ($event) => ($event['analysis_kind'] ?? '') === 'session')
            ->pluck('source_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $flags = $this->sessionAnalysis->analysisFlagsForSessions(
            $user,
            collect($sessionIds)->map(fn (int $id) => (object) ['id' => $id])
        );

        return $events
            ->map(function (array $event) use ($flags) {
                if (($event['analysis_kind'] ?? '') === 'session') {
                    $event['has_analysis'] = (bool) ($flags[(int) ($event['source_id'] ?? 0)] ?? false);
                }

                return $event;
            })
            ->all();
    }

    /**
     * Normalise an activity event with stable keys for client-side i18n.
     *
     * @param  array<string, mixed>  $event
     * @return array<string, mixed>
     */
    private function activityEvent(array $event): array
    {
        $event['outcome_key'] = (string) ($event['outcome_key'] ?? '');
        $event['outcome_params'] = is_array($event['outcome_params'] ?? null)
            ? $event['outcome_params']
            : [];
        $event['surah_number'] = isset($event['surah_number']) ? (int) $event['surah_number'] ?: null : null;
        $event['ayah_start'] = isset($event['ayah_start']) ? (int) $event['ayah_start'] ?: null : null;
        $event['ayah_end'] = isset($event['ayah_end']) ? (int) $event['ayah_end'] ?: null : null;

        $type = (string) ($event['type'] ?? '');
        if (in_array($type, ['ai_check', 'ai_recite'], true) && ($event['activity_status'] ?? '') !== 'no_result') {
            $event['authority'] = 'ai_word_match';
            $event['verified_mistake'] = false;
            $params = is_array($event['outcome_params'] ?? null) ? $event['outcome_params'] : [];
            $params['word_match'] = true;
            $event['outcome_params'] = $params;
        }

        // English fallbacks kept for older clients / debugging.
        $event['title'] = $event['title'] ?? $this->activityTitleFallback($event);
        $event['outcome'] = $event['outcome'] ?? $this->activityOutcomeFallback($event);
        $event['practice_kind'] = $this->practiceKind(
            (string) ($event['type'] ?? ''),
            (string) ($event['practice_mode'] ?? '')
        );
        $event['authority'] = (string) ($event['authority'] ?? 'record');
        $event['is_tajweed_assessment'] = false;
        $event['verified_mistake'] = $event['authority'] === 'ai_word_match'
            ? false
            : (bool) ($event['verified_mistake'] ?? false);
        $event['can_resume'] = (bool) ($event['can_resume'] ?? false);
        if (! $event['can_resume']) {
            $event['resume_href'] = null;
        }
        $event['learning_area'] = $this->activityLearningArea(
            (string) ($event['practice_mode'] ?? ''),
            (string) ($event['learning_area'] ?? '')
        );
        unset($event['audio_url'], $event['audio'], $event['url']);
        if (in_array($type, ['ai_check', 'ai_recite'], true)) {
            $event['recording_available'] = (bool) ($event['recording_available'] ?? false);
            $review = (string) ($event['teacher_review_status'] ?? '');
            $event['teacher_review_status'] = in_array($review, [
                TeacherRecitationReview::PENDING,
                TeacherRecitationReview::REVIEWED,
            ], true) ? $review : null;
        } else {
            unset($event['recording_available']);
        }

        return $event;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     type: string,
     *     area: string,
     *     status: string,
     *     kind: string,
     *     from: ?Carbon,
     *     to: ?Carbon,
     *     surah_number: int,
     *     offset: int,
     *     paged: bool,
     *     active: bool
     * }
     */
    private function normaliseActivityFilters(array $filters): array
    {
        $type = strtolower(trim((string) ($filters['type'] ?? '')));
        $area = strtolower(trim((string) ($filters['area'] ?? '')));
        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        $kind = strtolower(trim((string) ($filters['kind'] ?? '')));
        if (! in_array($type, ['session', 'assignment', 'ai_check', 'teacher_review'], true)) {
            $type = '';
        }
        if (! in_array($area, ['nazra', 'hifz', 'tajweed', 'revision'], true)) {
            $area = '';
        }
        if (! in_array($status, ['completed', 'saved', 'interrupted', 'awaiting_review', 'reviewed', 'no_result'], true)) {
            $status = '';
        }
        if (! in_array($kind, ['memorisation', 'revision', 'recitation', 'note'], true)) {
            $kind = '';
        }
        $from = $this->activityFilterDate($filters['from'] ?? null);
        $to = $this->activityFilterDate($filters['to'] ?? null);
        if ($from && $to && $from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->startOfDay()];
        }
        $surah = (int) ($filters['surah_number'] ?? 0);
        if ($surah < 1 || $surah > 114) {
            $surah = 0;
        }
        $offset = max(0, min(500, (int) ($filters['offset'] ?? 0)));
        $paged = filter_var($filters['paged'] ?? false, FILTER_VALIDATE_BOOLEAN);

        return [
            'type' => $type,
            'area' => $area,
            'status' => $status,
            'kind' => $kind,
            'from' => $from,
            'to' => $to,
            'surah_number' => $surah,
            'offset' => $offset,
            'paged' => $paged,
            'active' => $paged || $type !== '' || $area !== '' || $status !== '' || $kind !== '' || $from !== null || $to !== null || $surah > 0 || $offset > 0,
        ];
    }

    private function activityFilterDate(mixed $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value->copy()->startOfDay();
        }
        $value = trim((string) $value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            $date = Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date instanceof Carbon && $date->format('Y-m-d') === $value
            ? $date->startOfDay()
            : null;
    }

    private function activityLearningArea(string $mode, string $activity = ''): ?string
    {
        $value = strtolower(trim($activity !== '' ? $activity : $mode));

        return match ($value) {
            'nazra' => 'nazra',
            'tajweed' => 'tajweed',
            'revision', 'revise', 'murajaah' => 'revision',
            'hifz', 'memorisation', 'memorize', 'memorise', 'beginner', 'advanced', 'planner', 'new_learning', 'new' => 'hifz',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $event
     * @param  array<string, mixed>  $filters
     */
    private function activityEventMatches(array $event, array $filters): bool
    {
        $type = (string) ($event['type'] ?? '');
        if ($filters['type'] === 'session' && $type !== 'session') {
            return false;
        }
        if ($filters['type'] === 'assignment' && ! in_array($type, ['assignment', 'milestone'], true)) {
            return false;
        }
        if ($filters['type'] === 'ai_check' && ! in_array($type, ['ai_check', 'ai_recite'], true)) {
            return false;
        }
        if ($filters['type'] === 'teacher_review') {
            $review = (string) ($event['teacher_review_status'] ?? '');
            $teacherWork = in_array($type, ['teacher_feedback', 'teacher_finding', 'improvement'], true)
                || in_array($review, [TeacherRecitationReview::PENDING, TeacherRecitationReview::REVIEWED], true);
            if (! $teacherWork) {
                return false;
            }
        }
        if ($filters['area'] !== '' && ($event['learning_area'] ?? null) !== $filters['area']) {
            return false;
        }
        if ($filters['kind'] !== '' && ($event['practice_kind'] ?? '') !== $filters['kind']) {
            return false;
        }
        if ($filters['status'] !== '' && ! $this->activityStatusMatches($event, (string) $filters['status'])) {
            return false;
        }
        if (($filters['surah_number'] ?? 0) > 0 && (int) ($event['surah_number'] ?? 0) !== (int) $filters['surah_number']) {
            return false;
        }
        if ($filters['from'] || $filters['to']) {
            try {
                $at = Carbon::parse((string) ($event['occurred_at'] ?? ''));
            } catch (\Throwable) {
                return false;
            }
            if ($filters['from'] instanceof Carbon && $at->lt($filters['from']->copy()->startOfDay())) {
                return false;
            }
            if ($filters['to'] instanceof Carbon && $at->gt($filters['to']->copy()->endOfDay())) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function activityStatusMatches(array $event, string $status): bool
    {
        $activityStatus = (string) ($event['activity_status'] ?? '');
        $review = (string) ($event['teacher_review_status'] ?? '');

        return match ($status) {
            'completed' => $activityStatus === 'completed',
            'saved' => $activityStatus === 'saved',
            'interrupted' => in_array($activityStatus, ['interrupted', 'ended_early'], true),
            'awaiting_review' => $activityStatus === 'awaiting_review' || $review === TeacherRecitationReview::PENDING,
            'reviewed' => $activityStatus === 'reviewed' || $review === TeacherRecitationReview::REVIEWED,
            'no_result' => $activityStatus === 'no_result',
            default => true,
        };
    }

    private function practiceKind(string $type, string $mode): string
    {
        $type = strtolower(trim($type));
        $mode = strtolower(trim($mode));
        if (in_array($type, ['ai_check', 'ai_recite', 'assessment'], true)) {
            return 'recitation';
        }
        if ($type === 'note') {
            return 'note';
        }
        if (in_array($type, ['ayah_memorised', 'memorised', 'progress'], true)) {
            return 'memorisation';
        }
        if ($mode === 'revision') {
            return 'revision';
        }
        if (in_array($mode, ['beginner', 'advanced', 'planner', 'new_learning', 'memorise', 'memorisation', 'hifz'], true)) {
            return 'memorisation';
        }
        if (in_array($mode, ['test', 'ai_recite', 'recite'], true)) {
            return 'recitation';
        }

        return 'unspecified';
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function activityTitleFallback(array $event): string
    {
        $name = (string) ($event['surah_name'] ?? '');
        $start = (int) ($event['ayah_start'] ?? 0);
        $end = (int) ($event['ayah_end'] ?? 0);
        $range = '';
        if ($start > 0 && $end > 0 && $start !== $end) {
            $range = "Ayahs {$start}–{$end}";
        } elseif ($start > 0) {
            $range = "Ayah {$start}";
        }

        if ($name !== '' && $range !== '') {
            return "{$name} · {$range}";
        }
        if ($name !== '') {
            return $name;
        }
        if ($range !== '') {
            return $range;
        }

        return match ((string) ($event['type'] ?? '')) {
            'session', 'session_completed', 'session_ended_early', 'session_saved', 'session_resumed' => 'Session',
            'ai_check', 'ai_recite' => 'AI check',
            'note' => 'Note',
            'assessment' => 'Assessment',
            'recommendation' => 'Recommendation',
            'ayah_memorised' => 'Memorised ayah',
            'assignment' => 'Assignment',
            'teacher_feedback' => 'Teacher feedback',
            'teacher_finding' => 'Teacher finding',
            'self_assessment' => 'Student reflection',
            'milestone' => 'Milestone',
            'improvement' => 'Improvement',
            default => 'Activity',
        };
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function activityOutcomeFallback(array $event): string
    {
        $params = is_array($event['outcome_params'] ?? null) ? $event['outcome_params'] : [];

        return match ((string) ($event['outcome_key'] ?? '')) {
            'session_completed' => 'Completed',
            'session_ended_early' => 'Ended early',
            'session_saved' => 'Saved',
            'session_interrupted' => 'Interrupted',
            'session_resumed' => 'Resumed',
            'ai_result' => trim(implode(' · ', array_filter([
                isset($params['band']) ? ucfirst((string) $params['band']) : null,
                isset($params['accuracy']) ? ((int) $params['accuracy']).'% word match' : null,
                'Not a Tajweed assessment',
            ]))),
            'ai_check' => 'Word match. Not a Tajweed assessment.',
            'ai_no_result' => 'No wording result available.',
            'note_body' => (string) ($params['body'] ?? ''),
            'note_saved' => 'Note saved',
            'assessment_completed' => 'Assessment completed',
            'recommendation_ready' => 'Recommendation ready',
            'ayah_memorised' => 'Memorised',
            'assignment_completed' => 'Completed task',
            'revision_attempt' => 'Revision submitted',
            'teacher_feedback' => trim((string) ($params['body'] ?? 'Teacher feedback')),
            'teacher_finding' => trim(implode(' · ', array_filter([
                isset($params['focus']) ? (string) $params['focus'] : null,
                isset($params['finding']) ? (string) $params['finding'] : null,
            ]))),
            'self_assessment' => trim(implode(' · ', array_filter([
                isset($params['feeling']) ? (string) $params['feeling'] : null,
                isset($params['help']) ? (string) $params['help'] : null,
            ]))),
            'milestone' => 'Milestone reached',
            'improvement' => 'Teacher recorded an improvement',
            default => '',
        };
    }

    private function resolveOpenRecommendation(User $user): ?SessionRecommendation
    {
        $lastCompletedId = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->where('status', UserSessionStatus::Completed->value)
            ->latest('ended_at')
            ->latest('id')
            ->value('id');

        if ($lastCompletedId) {
            $fromLastSession = SessionRecommendation::query()
                ->where('user_id', $user->id)
                ->where('status', RecommendationStatus::Generated->value)
                ->where('source_session_id', $lastCompletedId)
                ->latest('id')
                ->first();
            if ($fromLastSession) {
                return $fromLastSession;
            }
        }

        return SessionRecommendation::query()
            ->where('user_id', $user->id)
            ->where('status', RecommendationStatus::Generated->value)
            ->latest('id')
            ->first();
    }

    /**
     * Secondary "Recommended next" card from the recommendation engine.
     *
     * @return array<string, mixed>|null
     */
    private function buildRecommendedNext(?SessionRecommendation $recommendation): ?array
    {
        if (! $recommendation) {
            return null;
        }

        $surah = (int) $recommendation->surah_number;
        $from = (int) $recommendation->ayah_start;
        $to = (int) ($recommendation->ayah_end ?: $from);
        if ($surah <= 0 || $from <= 0) {
            return null;
        }

        $settings = is_array($recommendation->recommended_settings)
            ? $recommendation->recommended_settings
            : [];
        $overrides = is_array($recommendation->settings_overrides)
            ? $recommendation->settings_overrides
            : [];
        $mergedSettings = array_merge($settings, $overrides);

        $technique = $recommendation->recommended_technique
            ?: $this->techniqueLabel($recommendation->session_mode, $mergedSettings);
        $speedRaw = $recommendation->recommended_playback_speed
            ?? $mergedSettings['playback_speed']
            ?? $mergedSettings['speed']
            ?? null;
        $speed = is_numeric($speedRaw) ? round((float) $speedRaw, 2) : null;

        return [
            'recommendation_id' => (int) $recommendation->id,
            'surah_number' => $surah,
            'surah_name' => QuranMetadata::name($surah) ?: ('Surah '.$surah),
            'ayah_start' => $from,
            'ayah_end' => $to,
            'technique' => $technique,
            'technique_label' => $this->formatTechniqueLabel($technique),
            'playback_speed' => $speed,
            'speed_label' => $speed !== null ? $this->formatSpeedLabel($speed) : null,
            'href' => $this->memorisationHref([
                'recommendation' => (int) $recommendation->id,
                'surah' => $surah,
                'from' => $from,
                'to' => $to,
            ]),
            'why_summary' => $this->recommendationWhySummary($recommendation),
            'why_points' => $this->recommendationWhyPoints($recommendation),
            'decision' => is_array($recommendation->payload)
                ? ($recommendation->payload['decision'] ?? null)
                : null,
            'maturity_tier' => data_get($recommendation->payload, 'personalisation.maturity.tier'),
            'recommendation_type' => $recommendation->recommendation_type,
            'reason_code' => $recommendation->reason_code,
        ];
    }

    /**
     * The dashboard's actionable revision queue. Scheduled returns stay separate
     * from weak ayahs so a learner can see both what is due and what needs care.
     *
     * @param  array<string, mixed>|null  $recommendedNext
     * @return array<string, mixed>
     */
    private function buildDailyRevision(User $user, ?array $recommendedNext): array
    {
        $dueQuery = MemorisationProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['memorised', 'mastered', 'reviewing'])
            ->whereNotNull('metadata->next_review')
            ->where('metadata->next_review', '<=', now()->endOfDay()->toIso8601String());

        $dueTotal = (clone $dueQuery)->count();
        $due = $dueQuery
            ->orderBy('metadata->next_review')
            ->limit(120)
            ->get(['surah_number', 'ayah_number', 'metadata'])
            ->map(function (MemorisationProgress $progress): ?array {
                $metadata = is_array($progress->metadata) ? $progress->metadata : [];
                $dueAt = $metadata['next_review'] ?? null;
                $surah = (int) $progress->surah_number;
                $ayah = (int) $progress->ayah_number;
                if ($surah <= 0 || $ayah <= 0 || ! $dueAt) {
                    return null;
                }

                try {
                    $dueAt = Carbon::parse($dueAt)->toIso8601String();
                } catch (\Throwable) {
                    return null;
                }

                return [
                    'key' => $surah.':'.$ayah,
                    'surah_number' => $surah,
                    'surah_name' => QuranMetadata::name($surah),
                    'ayah_number' => $ayah,
                    'due_at' => $dueAt,
                    'href' => $this->murajaahReviewHref($surah, $ayah),
                ];
            })
            ->filter()
            ->unique('key')
            ->values();

        $weakUnlocked = app(\App\Services\Billing\EntitlementService::class)->can($user, 'weak_ayahs');
        $weakSpotRows = $weakUnlocked
            ? ($this->dashboardWeakSpotRows ?? $this->queryDashboardWeakSpotRows($user))
            : collect();
        $weakItems = $weakSpotRows
            ->filter(fn (MemorisationWeakSpot $spot) => in_array((string) $spot->status, [
                MemorisationWeakSpot::STATUS_ACTIVE,
                MemorisationWeakSpot::STATUS_IMPROVING,
            ], true))
            ->sort(function (MemorisationWeakSpot $a, MemorisationWeakSpot $b): int {
                $rank = static fn (MemorisationWeakSpot $spot): int => match ((string) $spot->severity) {
                    'high' => 3,
                    'medium' => 2,
                    default => 1,
                };
                $bySeverity = $rank($b) <=> $rank($a);
                if ($bySeverity !== 0) {
                    return $bySeverity;
                }

                return ($b->last_identified_at?->getTimestamp() ?? 0)
                    <=> ($a->last_identified_at?->getTimestamp() ?? 0);
            })
            ->take(120)
            ->map(function (MemorisationWeakSpot $spot): array {
                $surah = (int) $spot->surah_number;
                $ayah = (int) $spot->ayah_number;
                $metadata = is_array($spot->metadata) ? $spot->metadata : [];

                return [
                    'key' => $surah.':'.$ayah,
                    'surah_number' => $surah,
                    'surah_name' => QuranMetadata::name($surah),
                    'ayah_number' => $ayah,
                    'phrase' => trim((string) ($metadata['text'] ?? '')) ?: null,
                    'href' => $this->murajaahReviewHref($surah, $ayah),
                ];
            })
            ->unique('key')
            ->values();

        return [
            'due_items' => $due->take(3)->all(),
            'due_all_items' => $due->all(),
            'due_total' => $dueTotal,
            'weak_items' => $weakItems->take(3)->all(),
            'weak_all_items' => $weakItems->all(),
            'weak_total' => $weakItems->count(),
            'weak_locked' => ! $weakUnlocked,
            'recommended_practice' => $recommendedNext,
        ];
    }

    private function formatTechniqueLabel(?string $technique): ?string
    {
        $raw = trim((string) $technique);
        if ($raw === '') {
            return null;
        }

        $normalized = strtolower(str_replace(['-', ' '], '_', $raw));
        $labels = [
            'talqin' => 'Talqin',
            'focus' => 'Focus',
            'blur' => 'Blur',
            'chunking' => 'Chunking',
            'anchor' => 'Anchor',
            'chaining' => 'Chaining',
            'revision' => 'Revision',
            'new_learning' => 'New learning',
            'murajaah' => 'Muraja‘ah',
        ];

        return $labels[$normalized] ?? ucfirst(str_replace('_', ' ', $normalized));
    }

    private function formatSpeedLabel(float $speed): string
    {
        $formatted = rtrim(rtrim(number_format($speed, 2, '.', ''), '0'), '.');

        return $formatted.'x';
    }

    private function recommendationWhySummary(?SessionRecommendation $recommendation): ?string
    {
        if (! $recommendation) {
            return null;
        }
        $payload = is_array($recommendation->payload) ? $recommendation->payload : [];
        $summary = trim((string) ($payload['why_summary'] ?? data_get($payload, 'why.summary') ?? ''));
        if ($summary !== '') {
            return $summary;
        }
        $userReason = trim((string) ($payload['user_reason'] ?? $payload['reason'] ?? ''));

        return $userReason !== '' ? $userReason : null;
    }

    /**
     * @return list<string>
     */
    private function recommendationWhyPoints(?SessionRecommendation $recommendation): array
    {
        if (! $recommendation) {
            return [];
        }
        $payload = is_array($recommendation->payload) ? $recommendation->payload : [];
        $points = $payload['why_points'] ?? [];
        if (! is_array($points)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($line) => trim((string) $line),
            $points
        )));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildContinueCard(
        User $user,
        ?UserSession $unfinished,
        ?UserLastPosition $lastPosition,
        ?SessionRecommendation $openRecommendation,
        ?MemorisationPracticePlan $activePlan,
        ?array $main = null,
    ): array {
        // An unfinished session always takes precedence over a suggested or
        // primary journey range. Learners may deliberately work outside their
        // main journey (for example, a revision set) and must never lose the
        // direct way back to that work.
        if ($unfinished) {
            $status = UserSessionStatus::tryFromMixed($unfinished->status);
            $isPausedOrInterrupted = in_array($status, [
                UserSessionStatus::Paused,
                UserSessionStatus::Interrupted,
            ], true);
            $meta = is_array($unfinished->metadata) ? $unfinished->metadata : [];
            $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];
            $rangeStart = (int) ($config['rangeStart'] ?? $unfinished->ayah_number ?? 0);
            $rangeEnd = (int) ($config['rangeEnd'] ?? $unfinished->ayah_number ?? 0);
            $surah = (int) ($unfinished->surah_number ?? $config['chapterId'] ?? 0);
            $remembered = $this->mainPosition->rememberedInRange($user, [
                'surah_number' => $surah,
                'ayah_start' => $rangeStart,
                'ayah_end' => $rangeEnd,
            ]);
            $completion = $this->completionPercentFromRemembered($remembered);

            return [
                'action_type' => $isPausedOrInterrupted ? 'resume_session' : 'continue_session',
                'cta_key' => $isPausedOrInterrupted ? 'cta_resume' : 'cta_continue',
                'cta_label' => $isPausedOrInterrupted ? 'Resume session' : 'Continue session',
                'message_key' => $isPausedOrInterrupted ? 'msg_resume' : 'msg_continue',
                'href' => $this->memorisationHref([
                    'resume' => 1,
                    'session' => (int) $unfinished->id,
                ]),
                'session_id' => (int) $unfinished->id,
                'recommendation_id' => null,
                'surah_number' => $surah ?: null,
                'surah_name' => $surah ? QuranMetadata::name($surah) : null,
                'ayah_start' => $rangeStart ?: null,
                'ayah_end' => $rangeEnd ?: null,
                'last_ayah' => $unfinished->ayah_number,
                'remembered_count' => $remembered['remembered_count'],
                'range_ayah_count' => $remembered['range_ayah_count'],
                'completion_percent' => $completion,
                'last_activity_at' => optional($unfinished->last_activity_at)->toIso8601String(),
                'recommended_technique' => $this->techniqueLabel($unfinished->memorisation_mode, $meta),
                'message' => $isPausedOrInterrupted
                    ? 'Your session is waiting — resume where you paused.'
                    : 'Pick up the ayahs you were memorising.',
            ];
        }

        $incomplete = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->where('status', UserSessionStatus::EndedEarly->value)
            ->latest('ended_at')
            ->latest('id')
            ->first();

        // Ending early is a conscious stop, not a reason to hide the portion.
        // Keep its return route available even when it is outside the main
        // memorisation journey.
        if ($incomplete) {
            $meta = is_array($incomplete->metadata) ? $incomplete->metadata : [];
            $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];
            $surah = (int) ($incomplete->surah_number ?? $config['chapterId'] ?? 0);
            $rangeStart = (int) ($config['rangeStart'] ?? $incomplete->ayah_number ?? 0);
            $rangeEnd = (int) ($config['rangeEnd'] ?? $incomplete->ayah_number ?? 0);
            $query = array_filter([
                'surah' => $surah ?: null,
                'from' => $rangeStart ?: null,
                'to' => $rangeEnd ?: null,
            ]);

            return [
                'action_type' => 'continue_incomplete',
                'cta_key' => 'cta_continue',
                'cta_label' => 'Continue this portion',
                'message_key' => 'msg_incomplete',
                'href' => $this->memorisationHref($query !== [] ? $query : ['setup' => 1]),
                'session_id' => (int) $incomplete->id,
                'recommendation_id' => null,
                'surah_number' => $surah ?: null,
                'surah_name' => $surah ? QuranMetadata::name($surah) : null,
                'ayah_start' => $rangeStart ?: null,
                'ayah_end' => $rangeEnd ?: null,
                'last_ayah' => $incomplete->ayah_number,
                'completion_percent' => $this->rangeCompletionPercent($user, $surah, $rangeStart, $rangeEnd),
                'last_activity_at' => optional($incomplete->ended_at ?? $incomplete->last_activity_at)->toIso8601String(),
                'recommended_technique' => $this->techniqueLabel($incomplete->memorisation_mode, $meta),
                'message' => 'Return to the portion you left unfinished.',
            ];
        }

        if ($openRecommendation && $this->recommendationContinuesMain($openRecommendation, $main)) {
            $surah = (int) $openRecommendation->surah_number;
            $from = (int) $openRecommendation->ayah_start;
            $to = (int) $openRecommendation->ayah_end;

            return [
                'action_type' => 'follow_recommendation',
                'cta_key' => 'cta_recommendation',
                'cta_label' => 'Start suggestion',
                'message_key' => 'msg_recommendation',
                'href' => $this->memorisationHref([
                    'recommendation' => (int) $openRecommendation->id,
                    'surah' => $surah ?: null,
                    'from' => $from ?: null,
                    'to' => $to ?: null,
                    'journey' => 'main',
                ]),
                'session_id' => null,
                'recommendation_id' => (int) $openRecommendation->id,
                'surah_number' => $surah ?: null,
                'surah_name' => $surah ? QuranMetadata::name($surah) : null,
                'ayah_start' => $from ?: null,
                'ayah_end' => $to ?: null,
                'last_ayah' => $to ?: null,
                'completion_percent' => null,
                'last_activity_at' => optional($openRecommendation->created_at)->toIso8601String(),
                'recommended_technique' => $openRecommendation->recommended_technique
                    ?: $this->techniqueLabel($openRecommendation->session_mode, []),
                'message' => $this->recommendationWhySummary($openRecommendation)
                    ?: 'Your next suggested practice is ready.',
                'why_summary' => $this->recommendationWhySummary($openRecommendation),
                'why_points' => $this->recommendationWhyPoints($openRecommendation),
                'decision' => is_array($openRecommendation->payload)
                    ? ($openRecommendation->payload['decision'] ?? null)
                    : null,
                'maturity_tier' => data_get($openRecommendation->payload, 'personalisation.maturity.tier'),
            ];
        }

        if ($activePlan && $this->rangeMatchesMain($main, (int) $activePlan->surah_number, (int) $activePlan->start_ayah, (int) $activePlan->end_ayah)) {
            $surah = (int) $activePlan->surah_number;
            $from = (int) $activePlan->start_ayah;
            $to = (int) $activePlan->end_ayah;

            return [
                'action_type' => 'follow_recommendation',
                'cta_key' => 'cta_recommendation',
                'cta_label' => 'Continue practice plan',
                'message_key' => 'msg_plan',
                'href' => $this->memorisationHref(array_filter([
                    'surah' => $surah ?: null,
                    'from' => $from ?: null,
                    'to' => $to ?: null,
                    'journey' => 'main',
                ])),
                'session_id' => null,
                'recommendation_id' => null,
                'surah_number' => $surah ?: null,
                'surah_name' => $surah ? QuranMetadata::name($surah) : null,
                'ayah_start' => $from ?: null,
                'ayah_end' => $to ?: null,
                'last_ayah' => $to ?: null,
                'completion_percent' => $this->planCompletionPercent($activePlan),
                'last_activity_at' => optional($activePlan->updated_at)->toIso8601String(),
                'recommended_technique' => $this->planTechnique($activePlan),
                'message' => 'Continue your active practice plan.',
            ];
        }

        if ($main) {
            $surah = (int) $main['surah_number'];
            $from = (int) $main['ayah_start'];
            $to = (int) $main['ayah_end'];
            $remembered = $this->mainPosition->rememberedInRange($user, $main);

            return [
                'action_type' => 'continue_range',
                'cta_key' => 'cta_continue_memorisation',
                'cta_label' => 'Continue',
                'message_key' => 'msg_continue',
                'href' => $this->memorisationHref([
                    'surah' => $surah,
                    'from' => $from,
                    'to' => $to,
                    'journey' => 'main',
                ]),
                'session_id' => null,
                'recommendation_id' => null,
                'surah_number' => $surah,
                'surah_name' => $main['surah_name'] ?? QuranMetadata::name($surah),
                'ayah_start' => $from,
                'ayah_end' => $to,
                'last_ayah' => $to,
                'remembered_count' => $remembered['remembered_count'],
                'range_ayah_count' => $remembered['range_ayah_count'],
                'completion_percent' => $this->completionPercentFromRemembered($remembered),
                'last_activity_at' => optional($lastPosition?->last_opened_at)->toIso8601String(),
                'recommended_technique' => null,
                'message' => 'Continue your memorisation.',
            ];
        }

        return [
            'action_type' => 'start_new',
            'cta_key' => 'cta_start',
            'cta_label' => 'Begin memorising',
            'message_key' => 'msg_start_new',
            'href' => $this->memorisationHref(['setup' => 1, 'journey' => 'choose']),
            'session_id' => null,
            'recommendation_id' => null,
            'surah_number' => null,
            'surah_name' => null,
            'ayah_start' => null,
            'ayah_end' => null,
            'last_ayah' => null,
            'remembered_count' => null,
            'range_ayah_count' => null,
            'completion_percent' => null,
            'last_activity_at' => optional($lastPosition?->last_opened_at)->toIso8601String(),
            'recommended_technique' => null,
            'message' => 'Open memorisation to start a new session.',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $main
     */
    private function sessionMatchesMain(UserSession $session, ?array $main): bool
    {
        if ($main === null) {
            return true;
        }

        $meta = is_array($session->metadata) ? $session->metadata : [];
        $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];
        $surah = (int) ($session->surah_number ?? $config['chapterId'] ?? 0);
        $from = (int) ($config['rangeStart'] ?? $session->ayah_number ?? 0);
        $to = (int) ($config['rangeEnd'] ?? $from);

        return $this->rangeMatchesMain($main, $surah, $from, $to);
    }

    /**
     * @param  array<string, mixed>|null  $main
     */
    private function recommendationContinuesMain(SessionRecommendation $recommendation, ?array $main): bool
    {
        $type = RecommendationType::tryFrom((string) $recommendation->recommendation_type);
        if (! $type || (! $type->isContinue() && $type !== RecommendationType::NextSurah)) {
            return false;
        }

        $surah = (int) $recommendation->surah_number;
        $from = (int) $recommendation->ayah_start;
        $to = (int) $recommendation->ayah_end;

        return $this->rangeMatchesMain($main, $surah, $from, $to);
    }

    /**
     * @param  array<string, mixed>|null  $main
     */
    private function rangeMatchesMain(?array $main, int $surah, int $from, int $to): bool
    {
        if ($surah <= 0 || $from <= 0) {
            return false;
        }

        if ($main === null) {
            return true;
        }

        $to = max($from, $to);

        return $this->mainPosition->overlaps($main, $surah, $from, $to)
            || $this->mainPosition->isContinuation($main, $surah, $from, $to);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyJourney(): array
    {
        return [
            'has_started' => false,
            'continue' => null,
            'review' => null,
            'overall' => [
                'memorised_ayah_count' => 0,
                'quran_ayah_count' => QuranMetadata::totalAyahCount(),
                'percent' => 0,
            ],
            'start_beginning_href' => $this->memorisationHref([
                'surah' => 1,
                'from' => 1,
                'to' => 7,
                'journey' => 'main',
            ]),
            'choose_start_href' => $this->memorisationHref([
                'setup' => 1,
                'journey' => 'choose',
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>|null  $main
     * @param  array<string, mixed>  $continue
     * @param  array<string, mixed>  $retention
     * @param  array<string, mixed>  $weaknesses
     * @return array<string, mixed>
     */
    private function buildJourney(
        User $user,
        ?array $main,
        array $continue,
        array $retention,
        array $weaknesses,
    ): array {
        $journey = $this->emptyJourney();
        $journey['overall'] = $this->mainPosition->overallProgress($user);
        $journey['has_started'] = $main !== null;

        if ($main === null) {
            return $journey;
        }

        $remembered = $this->mainPosition->rememberedInRange($user, $main);
        $continueMatchesMain = $this->rangeMatchesMain(
            $main,
            (int) ($continue['surah_number'] ?? 0),
            (int) ($continue['ayah_start'] ?? 0),
            (int) ($continue['ayah_end'] ?? $continue['ayah_start'] ?? 0),
        );

        // The primary dashboard action may point to a saved revision session
        // outside the main journey. Keep that action intact, but do not let it
        // rewrite the separate journey summary.
        if (! $continueMatchesMain) {
            $continue = [
                'surah_number' => $main['surah_number'],
                'surah_name' => $main['surah_name'],
                'ayah_start' => $main['ayah_start'],
                'ayah_end' => $main['ayah_end'],
                'remembered_count' => $remembered['remembered_count'],
                'range_ayah_count' => $remembered['range_ayah_count'],
                'href' => $this->memorisationHref([
                    'surah' => $main['surah_number'],
                    'from' => $main['ayah_start'],
                    'to' => $main['ayah_end'],
                    'journey' => 'main',
                ]),
                'action_type' => 'continue_range',
                'cta_key' => 'cta_continue_memorisation',
            ];
        }

        $journey['continue'] = [
            'surah_number' => $continue['surah_number'] ?? $main['surah_number'],
            'surah_name' => $continue['surah_name'] ?? $main['surah_name'],
            'ayah_start' => $continue['ayah_start'] ?? $main['ayah_start'],
            'ayah_end' => $continue['ayah_end'] ?? $main['ayah_end'],
            'remembered_count' => $continue['remembered_count'] ?? $remembered['remembered_count'],
            'range_ayah_count' => $continue['range_ayah_count'] ?? $remembered['range_ayah_count'],
            'href' => $continue['href'] ?? $journey['start_beginning_href'],
            'action_type' => $continue['action_type'] ?? 'continue_range',
            'cta_key' => 'cta_continue_memorisation',
            'why_summary' => $continue['why_summary'] ?? null,
            'why_points' => $continue['why_points'] ?? [],
            'decision' => $continue['decision'] ?? null,
            'maturity_tier' => $continue['maturity_tier'] ?? null,
        ];
        $journey['review'] = $this->buildJourneyReview($main, $retention, $weaknesses);

        return $journey;
    }

    /**
     * @param  array<string, mixed>  $main
     * @param  array<string, mixed>  $retention
     * @param  array<string, mixed>  $weaknesses
     * @return array<string, mixed>|null
     */
    private function buildJourneyReview(array $main, array $retention, array $weaknesses): ?array
    {
        $review = $retention['upcoming_review'] ?? null;
        if (is_array($review)) {
            $surah = (int) ($review['surah_number'] ?? 0);
            $from = (int) ($review['ayah_start'] ?? 0);
            $to = (int) ($review['ayah_end'] ?? $from);
            if ($surah > 0 && ! $this->rangeMatchesMain($main, $surah, $from, $to)) {
                $recommendationId = isset($review['recommendation_id']) ? (int) $review['recommendation_id'] : null;

                return [
                    'surah_number' => $surah,
                    'surah_name' => $review['surah_name'] ?? QuranMetadata::name($surah),
                    'ayah_start' => $from ?: null,
                    'ayah_end' => $to ?: null,
                    'href' => $this->memorisationHref(array_filter([
                        'recommendation' => $recommendationId ?: null,
                        'surah' => $surah,
                        'from' => $from ?: null,
                        'to' => $to ?: null,
                    ])),
                ];
            }
        }

        $item = $weaknesses['items'][0] ?? null;
        if (! is_array($item)) {
            return null;
        }

        $surah = (int) ($item['surah_number'] ?? 0);
        $ayah = (int) ($item['ayah_number'] ?? 0);
        if ($surah <= 0 || $this->rangeMatchesMain($main, $surah, $ayah ?: 1, $ayah ?: 1)) {
            return null;
        }

        return [
            'surah_number' => $surah,
            'surah_name' => $item['surah_name'] ?? QuranMetadata::name($surah),
            'ayah_start' => $ayah ?: null,
            'ayah_end' => $ayah ?: null,
            'ayah_number' => $ayah ?: null,
            'phrase' => $item['phrase'] ?? null,
            'strength' => $item['strength'] ?? null,
            'key' => $item['key'] ?? null,
            'href' => $item['href'] ?? $this->murajaahReviewHref($surah, $ayah ?: 1),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSnapshot(User $user): array
    {
        $sevenDaysAgo = now()->subDays(7)->startOfDay();

        $sessionAgg = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->selectRaw(
                'SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed_total,
                 SUM(CASE WHEN status = ? AND ended_at >= ? THEN 1 ELSE 0 END) as completed_recent',
                [UserSessionStatus::Completed->value, UserSessionStatus::Completed->value, $sevenDaysAgo]
            )
            ->first();

        $completedTotal = (int) ($sessionAgg->completed_total ?? 0);
        $completedRecent = (int) ($sessionAgg->completed_recent ?? 0);
        $savedTotal = $this->countSavedSessions($user);

        $progressAgg = MemorisationProgress::query()
            ->where('user_id', $user->id)
            ->selectRaw(
                "SUM(CASE WHEN status IN ('memorised', 'mastered') THEN 1 ELSE 0 END) as memorised_total,
                 SUM(CASE WHEN status IN ('memorised', 'mastered')
                      AND (completed_at >= ? OR (completed_at IS NULL AND updated_at >= ?))
                      THEN 1 ELSE 0 END) as memorised_recent",
                [$sevenDaysAgo, $sevenDaysAgo]
            )
            ->first();

        $memorisedTotal = (int) ($progressAgg->memorised_total ?? 0);
        $memorisedRecent = (int) ($progressAgg->memorised_recent ?? 0);

        $aiAgg = AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->selectRaw(
                'COUNT(*) as total,
                 SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as recent',
                [$sevenDaysAgo]
            )
            ->first();

        $aiReciteTotal = (int) ($aiAgg->total ?? 0);
        $aiReciteRecent = (int) ($aiAgg->recent ?? 0);

        $notesAgg = AyahNote::query()
            ->where('user_id', $user->id)
            ->selectRaw(
                'COUNT(*) as total,
                 SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as recent',
                [$sevenDaysAgo]
            )
            ->first();

        $notesTotal = (int) ($notesAgg->total ?? 0);
        $notesRecent = (int) ($notesAgg->recent ?? 0);

        return [
            'completed_sessions' => [
                'value' => $completedTotal,
                'change_7d' => $completedRecent,
                'label' => 'Completed sessions',
                'context' => 'Fully finished ranges only',
            ],
            'saved_sessions' => [
                'value' => $savedTotal,
                'change_7d' => null,
                'label' => 'Saved sessions',
                'context' => 'Resumable or explicitly saved',
            ],
            'memorised_ayahs' => [
                'value' => $memorisedTotal,
                'change_7d' => $memorisedRecent,
                'label' => 'Memorised ayahs',
                'context' => 'Confirmed memorisation progress',
            ],
            'ai_recite_attempts' => [
                'value' => $aiReciteTotal,
                'change_7d' => $aiReciteRecent,
                'label' => 'AI Recite attempts',
                'context' => 'Submitted recitation checks',
            ],
            'notes' => [
                'value' => $notesTotal,
                'change_7d' => $notesRecent,
                'label' => 'Notes and reflections',
                'context' => 'Your private ayah notes',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $main
     * @return array<string, mixed>
     */
    private function buildProgress(
        User $user,
        ?UserSession $unfinished,
        ?UserLastPosition $lastPosition,
        ?MemorisationPracticePlan $activePlan,
        ?array $main = null,
    ): array {
        $meta = is_array($unfinished?->metadata) ? $unfinished->metadata : [];
        $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];

        $surah = (int) ($main['surah_number']
            ?? $unfinished?->surah_number
            ?? $config['chapterId']
            ?? $lastPosition?->surah_number
            ?? $activePlan?->surah_number
            ?? 0);

        $ayahStart = (int) ($main['ayah_start'] ?? $config['rangeStart'] ?? $activePlan?->start_ayah ?? 0);
        $ayahEnd = (int) ($main['ayah_end'] ?? $config['rangeEnd'] ?? $activePlan?->end_ayah ?? 0);
        $currentAyah = (int) ($main['ayah_start'] ?? $unfinished?->ayah_number ?? $lastPosition?->ayah_number ?? 0);

        $memorisedCount = 0;
        $learningCount = 0;
        $surahPractised = 0;
        $surahMemorised = 0;

        $progressAgg = MemorisationProgress::query()
            ->where('user_id', $user->id)
            ->when($surah > 0, fn ($q) => $q->where('surah_number', $surah))
            ->selectRaw(
                "SUM(CASE WHEN status IN ('memorised', 'mastered') THEN 1 ELSE 0 END) as memorised_count,
                 SUM(CASE WHEN status IN ('learning', 'reviewing') THEN 1 ELSE 0 END) as learning_count,
                 SUM(CASE WHEN status IN ('learning', 'reviewing', 'memorised', 'mastered') THEN 1 ELSE 0 END) as practised_count"
            )
            ->first();

        if ($progressAgg) {
            $memorisedCount = (int) ($progressAgg->memorised_count ?? 0);
            $learningCount = (int) ($progressAgg->learning_count ?? 0);
            if ($surah > 0) {
                $surahPractised = (int) ($progressAgg->practised_count ?? 0);
                $surahMemorised = $memorisedCount;
            }
        }

        $surahAyahCount = $surah > 0 ? (QuranMetadata::ayahCount($surah) ?? 0) : 0;

        $rangeCompletion = ($ayahStart > 0 && $ayahEnd >= $ayahStart)
            ? $this->rangeCompletionPercent($user, $surah, $ayahStart, $ayahEnd)
            : null;

        // Keep at least 1% when any ayah has been practised so the bar stays visible.
        $surahCompletion = null;
        if ($surahAyahCount > 0) {
            if ($surahPractised <= 0) {
                $surahCompletion = 0;
            } else {
                $surahCompletion = (int) max(1, min(100, (int) round(($surahPractised / $surahAyahCount) * 100)));
            }
        }

        $lastActivity = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->latest('last_activity_at')
            ->value('last_activity_at');

        return [
            'current_surah_number' => $surah ?: null,
            'current_surah_name' => $surah ? QuranMetadata::name($surah) : null,
            'ayah_start' => $ayahStart ?: null,
            'ayah_end' => $ayahEnd ?: null,
            'current_ayah' => $currentAyah ?: null,
            'memorised_ayah_count' => $memorisedCount,
            'learning_ayah_count' => $learningCount,
            'surah_ayah_count' => $surahAyahCount ?: null,
            'surah_practised_ayah_count' => $surahPractised,
            'surah_memorised_ayah_count' => $surahMemorised,
            'active_plan_completion_percent' => $activePlan ? $this->planCompletionPercent($activePlan) : null,
            'active_plan_title' => $activePlan?->title,
            'range_completion_percent' => $rangeCompletion,
            'surah_completion_percent' => $surahCompletion,
            'last_activity_at' => $lastActivity
                ? Carbon::parse($lastActivity)->toIso8601String()
                : optional($lastPosition?->last_opened_at)->toIso8601String(),
            'revised_ayahs' => $this->revisedAyahCount($user),
        ];
    }

    /**
     * Distinct ayahs covered by completed revision sessions.
     */
    private function revisedAyahCount(User $user): int
    {
        $evidence = app(PracticeEvidenceService::class);
        $sessions = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->whereIn('status', [
                UserSessionStatus::Completed->value,
                UserSessionStatus::EndedEarly->value,
            ])
            ->latest('id')
            ->limit(300)
            ->get(['id', 'surah_number', 'ayah_number', 'memorisation_mode', 'metadata', 'status']);

        $keys = [];
        foreach ($sessions as $session) {
            if (! $evidence->isRevisionSession($session)) {
                continue;
            }
            $meta = is_array($session->metadata) ? $session->metadata : [];
            $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];
            $surah = (int) ($session->surah_number ?: ($config['chapterId'] ?? $config['chapter_id'] ?? 0));
            $start = (int) ($config['rangeStart'] ?? $config['range_start'] ?? 0);
            $end = (int) ($config['rangeEnd'] ?? $config['range_end'] ?? 0);
            if ($start <= 0 && (int) $session->ayah_number > 0) {
                $start = (int) $session->ayah_number;
                $end = $start;
            }
            if ($end < $start) {
                $end = $start;
            }
            $limit = QuranMetadata::ayahCount($surah);
            if ($surah < 1 || $start < 1 || $limit === null || $start > $limit) {
                continue;
            }
            $end = min($end, $limit);
            for ($ayah = $start; $ayah <= $end; $ayah++) {
                $keys[$surah.':'.$ayah] = true;
            }
        }

        return count($keys);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildActivityChart(User $user, int $days): array
    {
        $from = now()->subDays($days - 1)->startOfDay();
        $to = now()->endOfDay();

        $analytics = LearningAnalytic::query()
            ->where('user_id', $user->id)
            ->whereDate('session_date', '>=', $from->toDateString())
            ->whereDate('session_date', '<=', $to->toDateString())
            ->orderBy('session_date')
            ->get()
            ->filter(fn (LearningAnalytic $row) => $row->session_date !== null)
            ->keyBy(fn (LearningAnalytic $row) => $row->session_date->toDateString());

        $practiceStatuses = [
            UserSessionStatus::Completed->value,
            UserSessionStatus::EndedEarly->value,
        ];

        $completedByDay = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->whereIn('status', $practiceStatuses)
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('ended_at', [$from, $to])
                    ->orWhere(function ($inner) use ($from, $to) {
                        $inner->whereNull('ended_at')
                            ->whereBetween('last_activity_at', [$from, $to]);
                    });
            })
            ->selectRaw($this->sessionActivityDayExpression().' as day, COUNT(*) as aggregate')
            ->groupByRaw($this->sessionActivityDayExpression())
            ->pluck('aggregate', 'day');

        // Analytics can lag slightly after a session closes. Derive ayah totals from
        // session config ranges in SQL (no unbounded metadata hydrate into PHP).
        $sessionAyahsByDay = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->whereIn('status', $practiceStatuses)
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('ended_at', [$from, $to])
                    ->orWhere(function ($inner) use ($from, $to) {
                        $inner->whereNull('ended_at')
                            ->whereBetween('last_activity_at', [$from, $to]);
                    });
            })
            ->selectRaw($this->sessionActivityDayExpression().' as day, SUM('.$this->sessionRangeAyahExpression().') as aggregate')
            ->groupByRaw($this->sessionActivityDayExpression())
            ->pluck('aggregate', 'day');

        $sessionCountsByDay = $completedByDay;

        $points = [];
        $cursor = $from->copy();
        while ($cursor->lte($to)) {
            $key = $cursor->toDateString();
            $analytic = $analytics->get($key);
            $analyticAyahs = (int) ($analytic?->ayahs_memorised ?? 0)
                + (int) ($analytic?->ayahs_reviewed ?? 0);
            $ayahs = max($analyticAyahs, (int) ($sessionAyahsByDay[$key] ?? 0));
            $sessions = max(
                (int) ($completedByDay[$key] ?? 0),
                (int) ($analytic?->sessions_completed ?? 0),
                (int) ($sessionCountsByDay[$key] ?? 0),
            );
            $points[] = [
                'date' => $key,
                'ayahs_memorised' => $ayahs,
                'sessions_completed' => $sessions,
                'primary' => $ayahs,
                'secondary' => $sessions,
            ];
            $cursor->addDay();
        }

        $totalAyahs = array_sum(array_column($points, 'primary'));
        $totalSessions = array_sum(array_column($points, 'secondary'));
        $activeDays = count(array_filter($points, fn ($p) => ($p['primary'] ?? 0) > 0 || ($p['secondary'] ?? 0) > 0));

        // Start the x-axis at the user's first session day in range so new users
        // don't see a mostly empty axis beginning far before any practice.
        if ($activeDays > 0) {
            $firstActiveIndex = null;
            foreach ($points as $index => $point) {
                if (($point['primary'] ?? 0) > 0 || ($point['secondary'] ?? 0) > 0) {
                    $firstActiveIndex = $index;
                    break;
                }
            }
            if ($firstActiveIndex !== null && $firstActiveIndex > 0) {
                $points = array_values(array_slice($points, $firstActiveIndex));
            }
        } else {
            $points = [];
        }

        $summary = $activeDays === 0
            ? 'No memorisation yet in this period. Even a few quiet minutes with the Qur’an bring barakah.'
            : sprintf(
                'In the last %d days, you kept %d ayah%s firm across %d sitting%s on %d day%s. May Allah accept it.',
                $days,
                $totalAyahs,
                $totalAyahs === 1 ? '' : 's',
                $totalSessions,
                $totalSessions === 1 ? '' : 's',
                $activeDays,
                $activeDays === 1 ? '' : 's'
            );

        return [
            'days' => $days,
            'metric' => 'ayahs_memorised',
            'secondary_metric' => 'sessions_completed',
            'points' => $points,
            'summary' => $summary,
            'summary_key' => $activeDays === 0 ? 'chart_summary_empty' : 'chart_summary',
            'summary_params' => [
                'days' => $days,
                'ayahs' => $totalAyahs,
                'sessions' => $totalSessions,
                'active_days' => $activeDays,
            ],
            'period_summary' => [
                'sessions' => $totalSessions,
                'ayahs_practised' => $totalAyahs,
                'active_days' => $activeDays,
                'is_empty' => $activeDays === 0,
            ],
            'is_empty' => $activeDays === 0,
        ];
    }

    /**
     * Calendar day for chart grouping — prefer ended_at, else last_activity_at.
     */
    private function sessionActivityDayExpression(): string
    {
        return 'DATE(COALESCE(ended_at, last_activity_at))';
    }

    /**
     * Ayah span from session metadata config (rangeStart/rangeEnd) with ayah_number fallback.
     * Computed in SQL so chart building never hydrates every session row.
     */
    private function sessionRangeAyahExpression(): string
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $start = "COALESCE(
                CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.config.rangeStart')) AS SIGNED),
                CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.config.range_start')) AS SIGNED),
                ayah_number,
                0
            )";
            $end = "COALESCE(
                CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.config.rangeEnd')) AS SIGNED),
                CAST(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.config.range_end')) AS SIGNED),
                {$start}
            )";

            return "CASE WHEN {$start} > 0 THEN GREATEST(1, {$end} - {$start} + 1) ELSE 0 END";
        }

        // SQLite (tests / local)
        $start = "COALESCE(
            CAST(json_extract(metadata, '$.config.rangeStart') AS INTEGER),
            CAST(json_extract(metadata, '$.config.range_start') AS INTEGER),
            ayah_number,
            0
        )";
        $end = "COALESCE(
            CAST(json_extract(metadata, '$.config.rangeEnd') AS INTEGER),
            CAST(json_extract(metadata, '$.config.range_end') AS INTEGER),
            {$start}
        )";

        return "CASE WHEN {$start} > 0 THEN MAX(1, {$end} - {$start} + 1) ELSE 0 END";
    }

    /**
     * Calendar-week activity used under the Practice over time chart.
     *
     * @return array<string, mixed>
     */
    private function buildWeekSummary(User $user): array
    {
        [$from, $to] = app(ParentLearningReportPeriods::class)->containing('week', now());

        $sessionStatuses = [
            UserSessionStatus::Completed->value,
            UserSessionStatus::EndedEarly->value,
            UserSessionStatus::Paused->value,
        ];

        $weekSessionQuery = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->whereIn('status', $sessionStatuses)
            ->where(function ($query) use ($from, $to) {
                $query->whereBetween('ended_at', [$from, $to])
                    ->orWhere(function ($inner) use ($from, $to) {
                        $inner->whereNull('ended_at')
                            ->whereBetween('last_activity_at', [$from, $to]);
                    });
            });

        $sessions = (clone $weekSessionQuery)->count();
        $weekSessions = collect();

        $aiChecks = AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->validWordingCheck()
            ->whereBetween('created_at', [$from, $to])
            ->count();

        $analyticsAgg = LearningAnalytic::query()
            ->where('user_id', $user->id)
            ->whereDate('session_date', '>=', $from->toDateString())
            ->whereDate('session_date', '<=', $to->toDateString())
            ->selectRaw(
                'COALESCE(SUM(ayahs_memorised), 0) + COALESCE(SUM(ayahs_reviewed), 0) as ayahs_practised,
                 COUNT(CASE WHEN (COALESCE(ayahs_memorised, 0) + COALESCE(ayahs_reviewed, 0) + COALESCE(sessions_completed, 0)) > 0 THEN 1 END) as active_days'
            )
            ->first();

        $ayahsPractised = (int) ($analyticsAgg->ayahs_practised ?? 0);
        $activeDays = (int) ($analyticsAgg->active_days ?? 0);

        // Fallback: derive practised ayahs from session metadata when analytics lag behind.
        if ($ayahsPractised === 0 && $sessions > 0) {
            $weekSessions = $this->weekSessionsForSummary($weekSessionQuery, $weekSessions);
            $ayahsPractised = (int) $weekSessions->sum(function (UserSession $session) {
                $meta = is_array($session->metadata) ? $session->metadata : [];
                $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];
                $start = (int) ($config['rangeStart'] ?? $config['range_start'] ?? $session->ayah_number ?? 0);
                $end = (int) ($config['rangeEnd'] ?? $config['range_end'] ?? $start);
                if ($start <= 0) {
                    return 0;
                }

                return max(1, $end >= $start ? ($end - $start + 1) : 1);
            });
        }

        if ($activeDays === 0 && $sessions > 0) {
            $weekSessions = $this->weekSessionsForSummary($weekSessionQuery, $weekSessions);
            $activeDays = (int) $weekSessions
                ->map(function (UserSession $session) {
                    $at = $session->ended_at ?? $session->last_activity_at;

                    return $at ? $at->toDateString() : null;
                })
                ->filter()
                ->unique()
                ->count();
        }

        $isEmpty = $sessions === 0 && $aiChecks === 0 && $ayahsPractised === 0;

        return [
            'sessions' => $sessions,
            'ai_checks' => $aiChecks,
            'ayahs_practised' => $ayahsPractised,
            'active_days' => $activeDays,
            'is_empty' => $isEmpty,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ];
    }

    /**
     * @param  Builder<UserSession>  $query
     * @param  Collection<int, UserSession>  $loaded
     * @return Collection<int, UserSession>
     */
    private function weekSessionsForSummary($query, Collection $loaded): Collection
    {
        if ($loaded->isNotEmpty()) {
            return $loaded;
        }

        return $query->get(['id', 'status', 'ended_at', 'last_activity_at', 'ayah_number', 'metadata']);
    }

    /**
     * @return array{items: list<array<string,mixed>>, total: int, has_more: bool}
     */
    private function buildWeaknesses(User $user): array
    {
        if (! app(\App\Services\Billing\EntitlementService::class)->can($user, 'weak_ayahs')) {
            return [
                'mode' => 'locked',
                'items' => [],
                'all_items' => [],
                'total' => 0,
                'history_count' => 0,
                'has_more' => false,
                'view_all_href' => null,
                'empty_title' => 'Alhamdulillah — nothing needs special attention right now.',
                'empty_message' => 'Repeated weak-area history is part of Premium. The latest check is shown.',
                'empty_title_key' => 'weak_empty_title',
                'empty_message_key' => 'weak_locked',
            ];
        }

        $items = collect();

        $assessments = MemorisationAssessment::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(8)
            ->get(['id', 'surah_number', 'surah_name', 'weakness_analysis', 'created_at']);

        foreach ($assessments as $assessment) {
            $analysis = is_array($assessment->weakness_analysis) ? $assessment->weakness_analysis : [];
            $weakAyahs = is_array($analysis['weak_ayahs'] ?? null) ? $analysis['weak_ayahs'] : [];
            $weakPhrases = is_array($analysis['weak_phrases'] ?? null) ? $analysis['weak_phrases'] : [];
            $weakWords = is_array($analysis['weak_words'] ?? null) ? $analysis['weak_words'] : [];
            $surah = (int) $assessment->surah_number;
            $surahName = $assessment->surah_name ?: QuranMetadata::name($surah);

            foreach ($weakAyahs as $ayahNumber) {
                $ayah = (int) $ayahNumber;
                if ($ayah <= 0) {
                    continue;
                }
                $phrase = $this->phraseForAyah($weakPhrases, $ayah)
                    ?: $this->wordForAyah($weakWords, $ayah);
                $key = $surah.':'.$ayah;
                $items->put($key, [
                    'key' => $key,
                    'surah_number' => $surah,
                    'surah_name' => $surahName,
                    'ayah_number' => $ayah,
                    'phrase' => $phrase,
                    'explanation' => $phrase
                        ? 'AI Recite marked «'.$phrase.'» on this ayah. Review that phrase first so the rest of the line can settle.'
                        : 'This ayah still has an open weak mark. A short focused review here is more useful than adding new material.',
                    'explanation_key' => $phrase ? 'weak_explain_phrase' : 'weak_explain_ayah',
                    'status_label' => 'Needs a gentle review',
                    'status_key' => 'status_strengthen',
                    'detected_at' => optional($assessment->created_at)->toIso8601String(),
                    'action_label' => 'Review this ayah',
                    'action_key' => 'action_review',
                    'href' => $this->murajaahReviewHref($surah, $ayah),
                    'source' => 'assessment',
                ]);
            }
        }

        $plans = MemorisationPracticePlan::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [
                MemorisationPracticePlan::STATUS_ACTIVE,
                MemorisationPracticePlan::STATUS_DRAFT,
            ])
            ->latest('id')
            ->limit(3)
            ->get([
                'id',
                'surah_number',
                'priority_ayahs',
                'weak_phrases',
                'weak_words',
                'status',
                'updated_at',
                'created_at',
            ]);

        foreach ($plans as $plan) {
            $surah = (int) $plan->surah_number;
            $surahName = QuranMetadata::name($surah);
            $priorityAyahs = is_array($plan->priority_ayahs) ? $plan->priority_ayahs : [];
            $weakPhrases = is_array($plan->weak_phrases) ? $plan->weak_phrases : [];
            $weakWords = is_array($plan->weak_words) ? $plan->weak_words : [];

            foreach ($priorityAyahs as $entry) {
                $ayah = is_array($entry)
                    ? (int) ($entry['ayah_number'] ?? $entry['ayah'] ?? 0)
                    : (int) $entry;
                if ($ayah <= 0) {
                    continue;
                }
                $key = $surah.':'.$ayah;
                if ($items->has($key)) {
                    continue;
                }
                $phrase = $this->phraseForAyah($weakPhrases, $ayah)
                    ?: $this->wordForAyah($weakWords, $ayah);
                $items->put($key, [
                    'key' => $key,
                    'surah_number' => $surah,
                    'surah_name' => $surahName,
                    'ayah_number' => $ayah,
                    'phrase' => $phrase,
                    'explanation' => 'Your practice plan suggests returning to this ayah with patience.',
                    'explanation_key' => 'weak_explain_plan',
                    'status_label' => 'Worth reviewing',
                    'status_key' => 'status_review',
                    'detected_at' => optional($plan->updated_at ?? $plan->created_at)->toIso8601String(),
                    'action_label' => 'Review this ayah',
                    'action_key' => 'action_review',
                    'href' => $this->murajaahReviewHref($surah, $ayah),
                    'source' => 'practice_plan',
                ]);
            }

            foreach ($this->weakAyahsFromWordRecords($weakWords, $surah) as $entry) {
                $entrySurah = (int) $entry['surah'];
                $ayah = (int) $entry['ayah'];
                if ($entrySurah <= 0 || $ayah <= 0) {
                    continue;
                }
                $key = $entrySurah.':'.$ayah;
                if ($items->has($key)) {
                    continue;
                }
                $phrase = isset($entry['phrase']) ? trim((string) $entry['phrase']) : '';
                $items->put($key, [
                    'key' => $key,
                    'surah_number' => $entrySurah,
                    'surah_name' => QuranMetadata::name($entrySurah),
                    'ayah_number' => $ayah,
                    'phrase' => $phrase !== '' ? $phrase : null,
                    'explanation' => 'Your practice plan highlighted a word here that deserves another look.',
                    'explanation_key' => 'weak_explain_plan',
                    'status_label' => 'Worth reviewing',
                    'status_key' => 'status_review',
                    'detected_at' => optional($plan->updated_at ?? $plan->created_at)->toIso8601String(),
                    'action_label' => 'Review this ayah',
                    'action_key' => 'action_review',
                    'href' => $this->murajaahReviewHref($entrySurah, $ayah),
                    'source' => 'practice_plan',
                ]);
            }
        }

        $attempts = AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(12)
            ->get([
                'id',
                'band',
                'weak_words',
                'word_statuses',
                'ayah_range',
                'plan_snapshot',
                'session_recommendation_id',
                'created_at',
            ]);

        $recommendationSurahs = SessionRecommendation::query()
            ->whereIn(
                'id',
                $attempts->pluck('session_recommendation_id')->filter()->unique()->values()->all()
            )
            ->pluck('surah_number', 'id');

        $attempts = $attempts
            ->filter(function (AiReciteAttempt $attempt) use ($recommendationSurahs) {
                $band = strtolower((string) ($attempt->band ?? ''));
                if (in_array($band, ['weak', 'mixed', 'gentle', 'focused'], true)) {
                    return true;
                }

                $weakWords = is_array($attempt->weak_words) ? $attempt->weak_words : [];
                if ($weakWords !== []) {
                    return true;
                }

                return $this->weakAyahsFromAiReciteAttempt($attempt, $recommendationSurahs) !== [];
            })
            ->take(8)
            ->values();

        $recommendations = SessionRecommendation::query()
            ->where('user_id', $user->id)
            ->whereNotNull('ai_assessment')
            ->latest('id')
            ->limit(8)
            ->get(['id', 'surah_number', 'ai_assessment', 'updated_at', 'created_at']);

        foreach ($recommendations as $recommendation) {
            $assessment = is_array($recommendation->ai_assessment) ? $recommendation->ai_assessment : [];
            $weakAyahs = is_array($assessment['weak_ayahs'] ?? null) ? $assessment['weak_ayahs'] : [];
            $weakWords = is_array($assessment['weak_words'] ?? null) ? $assessment['weak_words'] : [];
            if ($weakAyahs === [] && $weakWords === []) {
                continue;
            }

            $range = is_array($assessment['ayah_range'] ?? null) ? $assessment['ayah_range'] : [];
            $surah = (int) $recommendation->surah_number;
            if ($surah <= 0) {
                $surah = (int) ($range['surah'] ?? $range['surahId'] ?? $range['surah_number'] ?? $range['chapterId'] ?? 0);
            }
            if ($surah <= 0) {
                continue;
            }

            $surahName = QuranMetadata::name($surah);
            $detectedAt = isset($assessment['assessed_at'])
                ? (string) $assessment['assessed_at']
                : optional($recommendation->updated_at ?? $recommendation->created_at)->toIso8601String();

            foreach ($weakAyahs as $ayahNumber) {
                $ayah = (int) $ayahNumber;
                if ($ayah <= 0) {
                    continue;
                }
                $key = $surah.':'.$ayah;
                if ($items->has($key)) {
                    continue;
                }
                $phrase = $this->wordForAyah($weakWords, $ayah);
                $items->put($key, [
                    'key' => $key,
                    'surah_number' => $surah,
                    'surah_name' => $surahName,
                    'ayah_number' => $ayah,
                    'phrase' => $phrase,
                    'explanation' => 'After your last recitation check, this ayah could use a soft review.',
                    'explanation_key' => 'weak_explain_ai',
                    'status_label' => 'Needs a gentle review',
                    'status_key' => 'status_strengthen',
                    'detected_at' => $detectedAt,
                    'action_label' => 'Review this ayah',
                    'action_key' => 'action_review',
                    'href' => $this->murajaahReviewHref($surah, $ayah),
                    'source' => 'ai_assessment',
                ]);
            }

            foreach ($this->weakAyahsFromWordRecords($weakWords, $surah) as $entry) {
                $entrySurah = (int) $entry['surah'];
                $ayah = (int) $entry['ayah'];
                if ($entrySurah <= 0 || $ayah <= 0) {
                    continue;
                }
                $key = $entrySurah.':'.$ayah;
                if ($items->has($key)) {
                    continue;
                }
                $phrase = isset($entry['phrase']) ? trim((string) $entry['phrase']) : '';
                $items->put($key, [
                    'key' => $key,
                    'surah_number' => $entrySurah,
                    'surah_name' => QuranMetadata::name($entrySurah),
                    'ayah_number' => $ayah,
                    'phrase' => $phrase !== '' ? $phrase : null,
                    'explanation' => 'After your last recitation check, this ayah could use a soft review.',
                    'explanation_key' => 'weak_explain_ai',
                    'status_label' => 'Needs a gentle review',
                    'status_key' => 'status_strengthen',
                    'detected_at' => $detectedAt,
                    'action_label' => 'Review this ayah',
                    'action_key' => 'action_review',
                    'href' => $this->murajaahReviewHref($entrySurah, $ayah),
                    'source' => 'ai_assessment',
                ]);
            }
        }

        foreach ($attempts as $attempt) {
            foreach ($this->weakAyahsFromAiReciteAttempt($attempt, $recommendationSurahs) as $entry) {
                $surah = (int) $entry['surah'];
                $ayah = (int) $entry['ayah'];
                if ($surah <= 0 || $ayah <= 0) {
                    continue;
                }
                $key = $surah.':'.$ayah;
                if ($items->has($key)) {
                    continue;
                }
                $phrase = isset($entry['phrase']) ? trim((string) $entry['phrase']) : '';
                $items->put($key, [
                    'key' => $key,
                    'surah_number' => $surah,
                    'surah_name' => QuranMetadata::name($surah),
                    'ayah_number' => $ayah,
                    'phrase' => $phrase !== '' ? $phrase : null,
                    'explanation' => 'After your last recitation check, this part could use a soft review.',
                    'explanation_key' => 'weak_explain_ai',
                    'status_label' => 'Needs a gentle review',
                    'status_key' => 'status_strengthen',
                    'detected_at' => optional($attempt->created_at)->toIso8601String(),
                    'action_label' => 'Review this ayah',
                    'action_key' => 'action_review',
                    'href' => $this->murajaahReviewHref($surah, $ayah),
                    'source' => 'ai_recite',
                ]);
            }
        }

        $reviewing = MemorisationProgress::query()
            ->where('user_id', $user->id)
            ->orderByDesc('updated_at')
            ->limit(20)
            ->get(['surah_number', 'ayah_number', 'status', 'metadata', 'updated_at'])
            ->filter(function (MemorisationProgress $row) {
                if ($row->status === 'reviewing') {
                    return true;
                }
                $meta = is_array($row->metadata) ? $row->metadata : [];

                return ($meta['ai_recite']['weak'] ?? false) === true;
            })
            ->take(6);

        foreach ($reviewing as $row) {
            $key = $row->surah_number.':'.$row->ayah_number;
            if ($items->has($key)) {
                continue;
            }
            $items->put($key, [
                'key' => $key,
                'surah_number' => (int) $row->surah_number,
                'surah_name' => QuranMetadata::name((int) $row->surah_number),
                'ayah_number' => (int) $row->ayah_number,
                'phrase' => null,
                'explanation' => 'A short return to this ayah can help keep it firm, insha’Allah.',
                'explanation_key' => 'weak_explain_progress',
                'status_label' => 'Worth reviewing',
                'status_key' => 'status_review',
                'detected_at' => optional($row->updated_at)->toIso8601String(),
                'action_label' => 'Review this ayah',
                'action_key' => 'action_review',
                'href' => $this->murajaahReviewHref((int) $row->surah_number, (int) $row->ayah_number),
                'source' => 'progress',
            ]);
        }

        $items = $this->mergeWeakSpotHistory($user, $items);

        $sorted = $items->sort(function (array $a, array $b) {
            $rank = static function (array $item): int {
                return match ((string) ($item['history_status'] ?? '')) {
                    MemorisationWeakSpot::STATUS_ACTIVE => 3,
                    MemorisationWeakSpot::STATUS_IMPROVING => 2,
                    MemorisationWeakSpot::STATUS_RESOLVED => 1,
                    default => 0,
                };
            };
            $statusDelta = $rank($b) <=> $rank($a);
            if ($statusDelta !== 0) {
                return $statusDelta;
            }
            $attemptsDelta = ((int) ($b['history_attempts'] ?? 0)) <=> ((int) ($a['history_attempts'] ?? 0));
            if ($attemptsDelta !== 0) {
                return $attemptsDelta;
            }

            return strcmp((string) ($b['detected_at'] ?? ''), (string) ($a['detected_at'] ?? ''));
        })->values();
        $total = $sorted->count();
        $allItems = $this->sortWeaknessItemsByUrgency($this->enrichWeaknessStrengthLabels(
            $user,
            $sorted->values()->all()
        ));
        $previewCount = 2;
        $historyCount = count(array_filter(
            $allItems,
            static fn (array $item): bool => (int) ($item['history_attempts'] ?? 0) > 0
        ));

        return [
            'mode' => 'open',
            'items' => array_slice($allItems, 0, $previewCount),
            'all_items' => $allItems,
            'total' => $total,
            'history_count' => $historyCount,
            'has_more' => $total > $previewCount,
            'view_all_href' => null,
            'empty_title' => 'Alhamdulillah — nothing needs special attention right now.',
            'empty_message' => 'When you complete a memorisation check, Mutqin will gently highlight ayahs that need more care.',
            'empty_title_key' => 'weak_empty_title',
            'empty_message_key' => 'weak_empty_message',
        ];
    }

    /**
     * Overlay persisted weak-spot history (attempt counts, trend, last slipped)
     * onto the dashboard murājaʿah list, and add ayahs that only exist as spots.
     *
     * @param  Collection<string, array<string, mixed>>  $items
     * @return Collection<string, array<string, mixed>>
     */
    private function mergeWeakSpotHistory(User $user, Collection $items): Collection
    {
        $spots = $this->dashboardWeakSpotRows ?? $this->queryDashboardWeakSpotRows($user);

        $byAyah = [];
        foreach ($spots as $spot) {
            $surah = (int) $spot->surah_number;
            $ayah = (int) $spot->ayah_number;
            if ($surah <= 0 || $ayah <= 0) {
                continue;
            }
            $key = $surah.':'.$ayah;
            $meta = is_array($spot->metadata) ? $spot->metadata : [];
            $word = trim((string) ($meta['text'] ?? $meta['word'] ?? $meta['arabic'] ?? ''));
            $rank = match ((string) $spot->status) {
                MemorisationWeakSpot::STATUS_ACTIVE => 3,
                MemorisationWeakSpot::STATUS_IMPROVING => 2,
                default => 1,
            };
            if (! isset($byAyah[$key]) || $rank > (int) ($byAyah[$key]['rank'] ?? 0)) {
                $byAyah[$key] = [
                    'rank' => $rank,
                    'surah' => $surah,
                    'ayah' => $ayah,
                    'status' => (string) $spot->status,
                    'trend' => $spot->trend,
                    'attempts' => (int) $spot->affected_attempt_count,
                    'first' => $spot->first_identified_at,
                    'last' => $spot->last_identified_at,
                    'phrase' => $word !== '' ? $word : null,
                ];

                continue;
            }
            $byAyah[$key]['attempts'] = max((int) $byAyah[$key]['attempts'], (int) $spot->affected_attempt_count);
            if ($word !== '' && empty($byAyah[$key]['phrase'])) {
                $byAyah[$key]['phrase'] = $word;
            }
            if ($spot->last_identified_at && (
                empty($byAyah[$key]['last'])
                || $spot->last_identified_at->gt($byAyah[$key]['last'])
            )) {
                $byAyah[$key]['last'] = $spot->last_identified_at;
            }
            if ($spot->first_identified_at && (
                empty($byAyah[$key]['first'])
                || $spot->first_identified_at->lt($byAyah[$key]['first'])
            )) {
                $byAyah[$key]['first'] = $spot->first_identified_at;
            }
        }

        foreach ($byAyah as $key => $hist) {
            $history = [
                'history_status' => $hist['status'],
                'history_status_key' => 'weak_history_status_'.$hist['status'],
                'history_attempts' => max(1, (int) $hist['attempts']),
                'history_trend' => $hist['trend'],
                'first_identified_at' => optional($hist['first'])->toIso8601String(),
                'last_identified_at' => optional($hist['last'])->toIso8601String(),
            ];
            if ($items->has($key)) {
                $row = $items->get($key);
                $items->put($key, array_merge($row, $history, [
                    'phrase' => $row['phrase'] ?: $hist['phrase'],
                    'detected_at' => $row['detected_at']
                        ?: optional($hist['last'])->toIso8601String(),
                ]));

                continue;
            }
            $items->put($key, array_merge([
                'key' => $key,
                'surah_number' => $hist['surah'],
                'surah_name' => QuranMetadata::name($hist['surah']),
                'ayah_number' => $hist['ayah'],
                'phrase' => $hist['phrase'],
                'explanation' => 'This ayah has slipped in earlier checks. A short return helps it settle.',
                'explanation_key' => 'weak_explain_history',
                'status_label' => $hist['status'] === MemorisationWeakSpot::STATUS_RESOLVED
                    ? 'Settling'
                    : 'Needs a gentle review',
                'status_key' => $hist['status'] === MemorisationWeakSpot::STATUS_RESOLVED
                    ? 'status_review'
                    : 'status_strengthen',
                'detected_at' => optional($hist['last'])->toIso8601String(),
                'action_label' => 'Review this ayah',
                'action_key' => 'action_review',
                'href' => $this->murajaahReviewHref($hist['surah'], $hist['ayah']),
                'source' => 'weak_spot',
            ], $history));
        }

        return $items;
    }

    /**
     * Attach Fragile / Building / Strong from the latest AI Recite covering each ayah.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    /**
     * Fragile before building before strong; then active weak-spot history.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function sortWeaknessItemsByUrgency(array $items): array
    {
        if ($items === []) {
            return [];
        }

        $strengthRank = static fn (?string $strength): int => match (strtolower(trim((string) $strength))) {
            'fragile' => 0,
            'building' => 1,
            'strong' => 2,
            default => 3,
        };

        $historyRank = static fn (array $item): int => match ((string) ($item['history_status'] ?? '')) {
            MemorisationWeakSpot::STATUS_ACTIVE => 0,
            MemorisationWeakSpot::STATUS_IMPROVING => 1,
            MemorisationWeakSpot::STATUS_RESOLVED => 2,
            default => 3,
        };

        usort($items, function (array $a, array $b) use ($strengthRank, $historyRank): int {
            $strengthDelta = $strengthRank($a['strength'] ?? null) <=> $strengthRank($b['strength'] ?? null);
            if ($strengthDelta !== 0) {
                return $strengthDelta;
            }
            $historyDelta = $historyRank($a) <=> $historyRank($b);
            if ($historyDelta !== 0) {
                return $historyDelta;
            }
            $attemptsDelta = ((int) ($b['history_attempts'] ?? 0)) <=> ((int) ($a['history_attempts'] ?? 0));
            if ($attemptsDelta !== 0) {
                return $attemptsDelta;
            }

            return strcmp((string) ($b['detected_at'] ?? ''), (string) ($a['detected_at'] ?? ''));
        });

        return $items;
    }

    private function enrichWeaknessStrengthLabels(User $user, array $items): array
    {
        if ($items === []) {
            return [];
        }

        $attempts = AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(50)
            ->get();

        return array_map(function (array $item) use ($attempts) {
            $strength = $this->resolveAyahStrengthLabel(
                (int) ($item['surah_number'] ?? 0),
                (int) ($item['ayah_number'] ?? 0),
                $attempts
            );
            if ($strength === null) {
                return $item;
            }

            $item['strength'] = $strength;
            $item['strength_label'] = match ($strength) {
                'fragile' => 'Fragile',
                'building' => 'Building',
                'strong' => 'Strong',
                default => null,
            };
            $item['strength_key'] = 'strength_'.$strength;

            return $item;
        }, $items);
    }

    /**
     * @param  Collection<int, AiReciteAttempt>  $attempts
     */
    private function resolveAyahStrengthLabel(int $surah, int $ayah, $attempts): ?string
    {
        if ($surah <= 0 || $ayah <= 0) {
            return null;
        }

        foreach ($attempts as $attempt) {
            if (! $this->aiAttemptCoversAyah($attempt, $surah, $ayah)) {
                continue;
            }

            $band = strtolower(trim((string) ($attempt->band ?? '')));
            $accuracy = (int) ($attempt->accuracy_percent ?? 0);
            $errorCount = $this->countAiAttemptErrorsForAyah($attempt, $surah, $ayah);

            if (
                in_array($band, ['weak', 'gentle', 'red'], true)
                || ($accuracy > 0 && $accuracy < RecitationScoringThresholds::DEVELOPING_ACCURACY_MIN)
                || $errorCount >= 3
            ) {
                return 'fragile';
            }

            if (
                in_array($band, ['mixed', 'focused', 'amber'], true)
                || ($accuracy >= RecitationScoringThresholds::DEVELOPING_ACCURACY_MIN && $accuracy < RecitationScoringThresholds::STRONG_ACCURACY_MIN)
                || $errorCount > 0
            ) {
                return 'building';
            }

            if (in_array($band, ['strong', 'green'], true) || $accuracy >= RecitationScoringThresholds::STRONG_ACCURACY_MIN) {
                return 'strong';
            }

            // Covered by an attempt with no clear band — treat as building.
            return 'building';
        }

        return null;
    }

    /**
     * @return list<array{surah: int, ayah: int, phrase: ?string}>
     */
    private function weakAyahsFromWordRecords(array $words, int $defaultSurah = 0): array
    {
        $byKey = [];
        $add = function (int $surah, int $ayah, ?string $phrase = null) use (&$byKey): void {
            if ($surah <= 0 || $ayah <= 0) {
                return;
            }
            $key = $surah.':'.$ayah;
            if (! isset($byKey[$key])) {
                $byKey[$key] = ['surah' => $surah, 'ayah' => $ayah, 'phrase' => $phrase];

                return;
            }
            if ($phrase && empty($byKey[$key]['phrase'])) {
                $byKey[$key]['phrase'] = $phrase;
            }
        };

        foreach ($words as $word) {
            if (! is_array($word)) {
                continue;
            }
            [$surah, $ayah] = $this->resolveWordAyahRef($word, $defaultSurah, null);
            $text = trim((string) ($word['text'] ?? $word['word'] ?? ''));
            $add($surah, $ayah, $text !== '' ? $text : null);
        }

        return array_values($byKey);
    }

    /**
     * @param  Collection<int|string, int|string>|null  $recommendationSurahs
     * @return list<array{surah: int, ayah: int, phrase: ?string}>
     */
    private function weakAyahsFromAiReciteAttempt(AiReciteAttempt $attempt, $recommendationSurahs = null): array
    {
        $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
        $rangeSurah = (int) ($range['surah'] ?? $range['surahId'] ?? $range['surah_number'] ?? $range['chapterId'] ?? 0);
        if ($rangeSurah <= 0 && $attempt->session_recommendation_id) {
            if ($recommendationSurahs !== null) {
                $rangeSurah = (int) ($recommendationSurahs[$attempt->session_recommendation_id] ?? 0);
            } else {
                $rangeSurah = (int) (SessionRecommendation::query()
                    ->whereKey($attempt->session_recommendation_id)
                    ->value('surah_number') ?? 0);
            }
        }
        $from = (int) ($range['from'] ?? $range['rangeStart'] ?? $range['start'] ?? 0);
        $to = (int) ($range['to'] ?? $range['rangeEnd'] ?? $range['end'] ?? $from);
        $singleAyah = ($from > 0 && ($to <= 0 || $to === $from)) ? $from : null;

        $byKey = [];
        foreach ($this->weakAyahsFromWordRecords(is_array($attempt->weak_words) ? $attempt->weak_words : [], $rangeSurah) as $entry) {
            $byKey[$entry['surah'].':'.$entry['ayah']] = $entry;
        }

        foreach (is_array($attempt->word_statuses) ? $attempt->word_statuses : [] as $status) {
            if (! is_array($status)) {
                continue;
            }
            $tone = strtolower((string) ($status['status'] ?? $status['result'] ?? $status['tone'] ?? ''));
            if (! in_array($tone, ['wrong', 'error', 'missed', 'incorrect', 'weak', 'extra', 'missing', 'partial', 'minor_mistake', 'amber', 'omitted'], true)) {
                continue;
            }
            [$surah, $ayah] = $this->resolveWordAyahRef($status, $rangeSurah, $singleAyah);
            $text = trim((string) ($status['text'] ?? $status['word'] ?? ''));
            $key = $surah.':'.$ayah;
            if ($surah <= 0 || $ayah <= 0) {
                continue;
            }
            if (! isset($byKey[$key])) {
                $byKey[$key] = ['surah' => $surah, 'ayah' => $ayah, 'phrase' => $text !== '' ? $text : null];
            } elseif ($text !== '' && empty($byKey[$key]['phrase'])) {
                $byKey[$key]['phrase'] = $text;
            }
        }

        $snapshot = is_array($attempt->plan_snapshot) ? $attempt->plan_snapshot : [];
        $snapshotWeakAyahs = is_array($snapshot['weak_ayahs'] ?? null)
            ? $snapshot['weak_ayahs']
            : (is_array($snapshot['weakAyahs'] ?? null) ? $snapshot['weakAyahs'] : []);
        foreach ($snapshotWeakAyahs as $ayahNumber) {
            $ayah = (int) $ayahNumber;
            if ($rangeSurah <= 0 || $ayah <= 0) {
                continue;
            }
            $key = $rangeSurah.':'.$ayah;
            if (! isset($byKey[$key])) {
                $byKey[$key] = ['surah' => $rangeSurah, 'ayah' => $ayah, 'phrase' => null];
            }
        }

        return array_values($byKey);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveWordAyahRef(array $word, int $rangeSurah, ?int $singleAyah): array
    {
        $surah = (int) ($word['surahNumber'] ?? $word['surah_number'] ?? $word['surah'] ?? $word['surahId'] ?? $word['chapterId'] ?? 0);
        $ayah = (int) ($word['ayahNumber'] ?? $word['ayah_number'] ?? $word['ayah'] ?? 0);

        $verseKey = trim((string) ($word['verseKey'] ?? $word['verse_key'] ?? $word['key'] ?? ''));
        if ($verseKey !== '' && str_contains($verseKey, ':')) {
            [$keySurah, $keyAyah] = array_map('intval', explode(':', $verseKey, 2));
            if ($keySurah > 0) {
                $surah = $keySurah;
            }
            if ($keyAyah > 0) {
                $ayah = $keyAyah;
            }
        }

        if ($surah <= 0) {
            $surah = $rangeSurah;
        }
        if ($ayah <= 0 && $singleAyah !== null) {
            $ayah = $singleAyah;
        }

        return [$surah, $ayah];
    }

    private function aiAttemptCoversAyah(AiReciteAttempt $attempt, int $surah, int $ayah): bool
    {
        $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
        $rangeSurah = (int) ($range['surah'] ?? $range['surahId'] ?? $range['surah_number'] ?? $range['chapterId'] ?? 0);
        $from = (int) ($range['from'] ?? $range['rangeStart'] ?? $range['start'] ?? 0);
        $to = (int) ($range['to'] ?? $range['rangeEnd'] ?? $range['end'] ?? $from);

        if ($rangeSurah === $surah && $from > 0 && $ayah >= $from && $ayah <= max($from, $to)) {
            return true;
        }

        foreach (is_array($attempt->weak_words) ? $attempt->weak_words : [] as $word) {
            if (! is_array($word)) {
                continue;
            }
            $wordSurah = (int) ($word['surahNumber'] ?? $word['surah_number'] ?? $word['surah'] ?? $rangeSurah);
            $wordAyah = (int) ($word['ayahNumber'] ?? $word['ayah_number'] ?? $word['ayah'] ?? 0);
            if ($wordSurah === $surah && $wordAyah === $ayah) {
                return true;
            }
        }

        foreach (is_array($attempt->word_statuses) ? $attempt->word_statuses : [] as $status) {
            if (! is_array($status)) {
                continue;
            }
            $statusSurah = (int) ($status['surahNumber'] ?? $status['surah_number'] ?? $status['surah'] ?? $rangeSurah);
            $statusAyah = (int) ($status['ayahNumber'] ?? $status['ayah_number'] ?? $status['ayah'] ?? 0);
            if ($statusSurah === $surah && $statusAyah === $ayah) {
                return true;
            }
        }

        return false;
    }

    private function countAiAttemptErrorsForAyah(AiReciteAttempt $attempt, int $surah, int $ayah): int
    {
        $count = 0;
        $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
        $rangeSurah = (int) ($range['surah'] ?? $range['surahId'] ?? $range['surah_number'] ?? $range['chapterId'] ?? 0);

        foreach (is_array($attempt->weak_words) ? $attempt->weak_words : [] as $word) {
            if (! is_array($word)) {
                continue;
            }
            $wordSurah = (int) ($word['surahNumber'] ?? $word['surah_number'] ?? $word['surah'] ?? $rangeSurah);
            $wordAyah = (int) ($word['ayahNumber'] ?? $word['ayah_number'] ?? $word['ayah'] ?? 0);
            if ($wordSurah === $surah && $wordAyah === $ayah) {
                $count++;
            }
        }

        if ($count > 0) {
            return $count;
        }

        foreach (is_array($attempt->word_statuses) ? $attempt->word_statuses : [] as $status) {
            if (! is_array($status)) {
                continue;
            }
            $statusSurah = (int) ($status['surahNumber'] ?? $status['surah_number'] ?? $status['surah'] ?? $rangeSurah);
            $statusAyah = (int) ($status['ayahNumber'] ?? $status['ayah_number'] ?? $status['ayah'] ?? 0);
            if ($statusSurah !== $surah || $statusAyah !== $ayah) {
                continue;
            }
            $tone = strtolower((string) ($status['status'] ?? $status['result'] ?? $status['tone'] ?? ''));
            if (in_array($tone, ['wrong', 'error', 'missed', 'incorrect', 'weak', 'extra', 'missing'], true)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function buildRecentActivity(User $user): array
    {
        $events = collect();

        UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->whereIn('status', [
                UserSessionStatus::Completed->value,
                UserSessionStatus::EndedEarly->value,
                UserSessionStatus::Paused->value,
                UserSessionStatus::Active->value,
            ])
            ->latest('last_activity_at')
            ->limit(12)
            ->get()
            ->each(function (UserSession $session) use ($events) {
                $status = UserSessionStatus::tryFromMixed($session->status);
                $meta = is_array($session->metadata) ? $session->metadata : [];
                $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];
                $surah = (int) ($session->surah_number ?? $config['chapterId'] ?? 0);
                $start = (int) ($config['rangeStart'] ?? 0);
                $end = (int) ($config['rangeEnd'] ?? 0);
                if ($start <= 0 && $session->ayah_number) {
                    $start = (int) $session->ayah_number;
                    $end = $start;
                }

                [$outcomeKey, $at] = match (true) {
                    $status === UserSessionStatus::Completed => [
                        'session_completed',
                        $session->ended_at ?? $session->last_activity_at,
                    ],
                    $status === UserSessionStatus::EndedEarly => [
                        'session_ended_early',
                        $session->ended_at ?? $session->last_activity_at,
                    ],
                    $status === UserSessionStatus::Paused => [
                        'session_saved',
                        $session->paused_at ?? $session->last_activity_at,
                    ],
                    $session->resumed_at !== null && $status === UserSessionStatus::Active => [
                        'session_resumed',
                        $session->resumed_at ?? $session->last_activity_at,
                    ],
                    default => [null, null],
                };

                if (! $outcomeKey || ! $at) {
                    return;
                }

                $hrefQuery = match (true) {
                    in_array($outcomeKey, ['session_saved', 'session_resumed'], true) => [
                        'resume' => 1,
                        'session' => (int) $session->id,
                    ],
                    $surah > 0 && $start > 0 => ['surah' => $surah, 'from' => $start, 'to' => ($end ?: $start)],
                    $surah > 0 && $session->ayah_number => [
                        'surah' => $surah,
                        'from' => (int) $session->ayah_number,
                        'to' => (int) $session->ayah_number,
                    ],
                    default => [],
                };

                $events->push($this->activityEvent([
                    'id' => 'session-'.$session->id,
                    'type' => $outcomeKey,
                    'surah_number' => $surah ?: null,
                    'surah_name' => $surah ? QuranMetadata::name($surah) : null,
                    'ayah_start' => $start > 0 ? $start : null,
                    'ayah_end' => $end > 0 ? $end : null,
                    'outcome_key' => $outcomeKey,
                    'occurred_at' => Carbon::parse($at)->toIso8601String(),
                    'href' => $this->memorisationHref($hrefQuery),
                ]));
            });

        AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(8)
            ->get()
            ->each(function (AiReciteAttempt $attempt) use ($events) {
                $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
                $surah = (int) ($range['surah'] ?? $range['surahId'] ?? $range['surah_number'] ?? 0);
                $from = (int) ($range['from'] ?? $range['start'] ?? $range['ayah_start'] ?? 0);
                $to = (int) ($range['to'] ?? $range['end'] ?? $range['ayah_end'] ?? $from);
                $band = is_string($attempt->band) ? strtolower($attempt->band) : null;
                $accuracy = $attempt->accuracy_percent !== null ? (int) $attempt->accuracy_percent : null;
                $hasResult = ($band !== null && $band !== '') || $accuracy !== null;

                $events->push($this->activityEvent([
                    'id' => 'ai-'.$attempt->id,
                    'type' => 'ai_recite',
                    'surah_number' => $surah ?: null,
                    'surah_name' => $surah ? QuranMetadata::name($surah) : null,
                    'ayah_start' => $from > 0 ? $from : null,
                    'ayah_end' => $to > 0 ? $to : null,
                    'outcome_key' => $hasResult ? 'ai_result' : 'ai_check',
                    'outcome_params' => array_filter([
                        'band' => $band,
                        'accuracy' => $accuracy,
                    ], fn ($value) => $value !== null && $value !== ''),
                    'occurred_at' => optional($attempt->created_at)->toIso8601String(),
                    'href' => $this->memorisationHref(array_filter([
                        'surah' => $surah ?: null,
                        'from' => $from ?: null,
                        'to' => ($to ?: $from) ?: null,
                    ])),
                ]));
            });

        MemorisationAssessment::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(8)
            ->get()
            ->each(function (MemorisationAssessment $assessment) use ($events) {
                $from = (int) $assessment->start_ayah;
                $to = (int) $assessment->end_ayah;

                $events->push($this->activityEvent([
                    'id' => 'assessment-'.$assessment->id,
                    'type' => 'assessment',
                    'surah_number' => (int) $assessment->surah_number ?: null,
                    'surah_name' => $assessment->surah_name ?: QuranMetadata::name((int) $assessment->surah_number),
                    'ayah_start' => $from > 0 ? $from : null,
                    'ayah_end' => $to > 0 ? $to : null,
                    'outcome_key' => 'assessment_completed',
                    'occurred_at' => optional($assessment->created_at)->toIso8601String(),
                    'href' => $this->memorisationHref(array_filter([
                        'surah' => (int) $assessment->surah_number ?: null,
                        'from' => $from ?: null,
                        'to' => ($to ?: $from) ?: null,
                    ])),
                ]));
            });

        SessionRecommendation::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(6)
            ->get()
            ->each(function (SessionRecommendation $recommendation) use ($events) {
                $from = (int) $recommendation->ayah_start;
                $to = (int) $recommendation->ayah_end;

                $events->push($this->activityEvent([
                    'id' => 'recommendation-'.$recommendation->id,
                    'type' => 'recommendation',
                    'surah_number' => (int) $recommendation->surah_number ?: null,
                    'surah_name' => QuranMetadata::name((int) $recommendation->surah_number),
                    'ayah_start' => $from > 0 ? $from : null,
                    'ayah_end' => $to > 0 ? $to : null,
                    'outcome_key' => 'recommendation_ready',
                    'occurred_at' => optional($recommendation->created_at)->toIso8601String(),
                    'href' => $this->memorisationHref(array_filter([
                        'recommendation' => (int) $recommendation->id,
                        'surah' => (int) $recommendation->surah_number ?: null,
                        'from' => $from ?: null,
                        'to' => ($to ?: $from) ?: null,
                    ])),
                ]));
            });

        AyahNote::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(8)
            ->get()
            ->each(function (AyahNote $note) use ($events) {
                $body = trim((string) preg_replace('/\s+/u', ' ', (string) $note->body));
                $snippet = $body !== ''
                    ? (mb_strlen($body) > 96 ? mb_substr($body, 0, 96).'…' : $body)
                    : null;

                $events->push($this->activityEvent([
                    'id' => 'note-'.$note->id,
                    'type' => 'note',
                    'surah_number' => (int) $note->surah_number ?: null,
                    'surah_name' => QuranMetadata::name((int) $note->surah_number),
                    'ayah_start' => (int) $note->ayah_number ?: null,
                    'ayah_end' => (int) $note->ayah_number ?: null,
                    'outcome_key' => $snippet !== null ? 'note_body' : 'note_saved',
                    'outcome_params' => $snippet !== null ? ['body' => $snippet] : [],
                    'occurred_at' => optional($note->created_at)->toIso8601String(),
                    'href' => $this->memorisationHref([
                        'surah' => (int) $note->surah_number,
                        'from' => (int) $note->ayah_number,
                        'to' => (int) $note->ayah_number,
                    ]),
                ]));
            });

        MemorisationProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['memorised', 'mastered'])
            ->where(function ($query) {
                $query->whereNotNull('completed_at')
                    ->orWhere('updated_at', '>=', now()->subDays(60));
            })
            ->orderByDesc('completed_at')
            ->orderByDesc('updated_at')
            ->limit(8)
            ->get()
            ->each(function (MemorisationProgress $row) use ($events) {
                $at = $row->completed_at ?? $row->updated_at;
                $events->push($this->activityEvent([
                    'id' => 'progress-'.$row->id,
                    'type' => 'ayah_memorised',
                    'surah_number' => (int) $row->surah_number ?: null,
                    'surah_name' => QuranMetadata::name((int) $row->surah_number),
                    'ayah_start' => (int) $row->ayah_number ?: null,
                    'ayah_end' => (int) $row->ayah_number ?: null,
                    'outcome_key' => 'ayah_memorised',
                    'occurred_at' => optional($at)->toIso8601String(),
                    'href' => $this->memorisationHref([
                        'surah' => (int) $row->surah_number,
                        'from' => (int) $row->ayah_number,
                        'to' => (int) $row->ayah_number,
                    ]),
                ]));
            });

        return $events
            ->filter(fn ($event) => ! empty($event['occurred_at']))
            ->sortByDesc('occurred_at')
            ->unique(fn ($event) => ($event['id'] ?? $event['type']).'|'.$event['occurred_at'])
            ->take(5)
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRetention(
        User $user,
        ?UserSession $unfinished,
        ?SessionRecommendation $openRecommendation,
        ?MemorisationPracticePlan $activePlan,
    ): array {
        $streakState = $this->calculateStreakState($user);
        $streak = (int) ($streakState['days'] ?? 0);
        $lastActivity = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->latest('last_activity_at')
            ->value('last_activity_at');

        $upcomingReview = null;
        $recommendationType = RecommendationType::tryFrom(
            (string) ($openRecommendation?->recommendation_type ?? '')
        );
        $isReviewRecommendation = $recommendationType
            && (
                $recommendationType->isRepeat()
                || $recommendationType === RecommendationType::Resume
            );

        if ($openRecommendation && $isReviewRecommendation) {
            $upcomingReview = [
                'recommendation_id' => (int) $openRecommendation->id,
                'surah_number' => $openRecommendation->surah_number,
                'surah_name' => QuranMetadata::name((int) $openRecommendation->surah_number),
                'ayah_start' => $openRecommendation->ayah_start,
                'ayah_end' => $openRecommendation->ayah_end,
                'technique' => $openRecommendation->recommended_technique,
                'detected_at' => optional($openRecommendation->created_at)->toIso8601String(),
                'message' => 'A short review will help keep these ayahs firm.',
            ];
        } elseif ($activePlan) {
            $upcomingReview = [
                'recommendation_id' => null,
                'surah_number' => $activePlan->surah_number,
                'surah_name' => QuranMetadata::name((int) $activePlan->surah_number),
                'ayah_start' => $activePlan->start_ayah,
                'ayah_end' => $activePlan->end_ayah,
                'technique' => $this->planTechnique($activePlan),
                'detected_at' => optional($activePlan->updated_at)->toIso8601String(),
                'message' => 'Continue your practice plan with a short review.',
            ];
        }

        $todaysFocus = null;
        if ($unfinished) {
            $surah = (int) $unfinished->surah_number;
            $todaysFocus = [
                'label' => 'Continue where you left off',
                'detail' => ($surah ? QuranMetadata::name($surah) : 'Your session')
                    .($unfinished->ayah_number ? ' · Ayah '.$unfinished->ayah_number : ''),
            ];
        } elseif ($upcomingReview) {
            $todaysFocus = [
                'label' => 'Today’s focus',
                'detail' => trim(($upcomingReview['surah_name'] ?? '').' · review'),
            ];
        } elseif ($openRecommendation) {
            $todaysFocus = [
                'label' => 'Latest recommendation',
                'detail' => QuranMetadata::name((int) $openRecommendation->surah_number)
                    .' · Ayahs '.$openRecommendation->ayah_start.'–'.$openRecommendation->ayah_end,
            ];
        }

        return [
            'streak_days' => $streak,
            'streak_broken' => (bool) ($streakState['broken'] ?? false),
            'streak_has_history' => (bool) ($streakState['has_history'] ?? false),
            'last_activity_at' => $lastActivity ? Carbon::parse($lastActivity)->toIso8601String() : null,
            'todays_focus' => $todaysFocus,
            'upcoming_review' => $upcomingReview,
            'incomplete_session' => $unfinished ? [
                'surah_name' => QuranMetadata::name((int) $unfinished->surah_number),
                'ayah_number' => $unfinished->ayah_number,
                'status' => UserSessionStatus::tryFromMixed($unfinished->status)?->value,
            ] : null,
            'latest_recommendation' => $openRecommendation ? [
                'surah_name' => QuranMetadata::name((int) $openRecommendation->surah_number),
                'ayah_start' => $openRecommendation->ayah_start,
                'ayah_end' => $openRecommendation->ayah_end,
                'technique' => $openRecommendation->recommended_technique,
            ] : null,
        ];
    }

    private function countSavedSessions(User $user): int
    {
        // Prefer the normalised lifecycle table — avoids decoding the full sync blob
        // on every dashboard build.
        $lifecycleCount = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->whereIn('status', [
                UserSessionStatus::Active->value,
                UserSessionStatus::Paused->value,
                UserSessionStatus::Interrupted->value,
            ])
            ->count();

        if ($lifecycleCount > 0) {
            return $lifecycleCount;
        }

        $sync = MemorisationSyncState::query()
            ->where('user_id', $user->id)
            ->first(['state']);
        if ($sync?->state) {
            $state = json_decode($sync->state, true);
            if (is_array($state)) {
                $saved = $state['savedSessions'] ?? null;
                if (! is_array($saved) && is_array($state['workspaceState'] ?? null)) {
                    $saved = $state['workspaceState']['savedSessions'] ?? null;
                }
                if (is_array($saved)) {
                    return count(array_filter($saved, fn ($row) => is_array($row) && ! empty($row['id'])));
                }
            }
        }

        return 0;
    }

    /**
     * @return array{days: int, broken: bool, has_history: bool}
     */
    private function calculateStreakState(User $user): array
    {
        $dates = LearningAnalytic::query()
            ->where('user_id', $user->id)
            ->where(function ($query) {
                $query->where('ayahs_memorised', '>', 0)
                    ->orWhere('sessions_completed', '>', 0)
                    ->orWhere('ayahs_reviewed', '>', 0)
                    ->orWhere('total_minutes', '>', 0);
            })
            ->orderByDesc('session_date')
            ->limit(90)
            ->pluck('session_date')
            ->map(fn ($date) => $this->toDateStringOrNull($date))
            ->filter()
            ->unique()
            ->values();

        if ($dates->isEmpty()) {
            // Fall back to distinct session activity days.
            $dates = UserSession::query()
                ->where('user_id', $user->id)
                ->where('is_onboarding_example', false)
                ->whereNotNull('last_activity_at')
                ->orderByDesc('last_activity_at')
                ->limit(90)
                ->pluck('last_activity_at')
                ->map(fn ($date) => $this->toDateStringOrNull($date))
                ->filter()
                ->unique()
                ->values();
        }

        if ($dates->isEmpty()) {
            return [
                'days' => 0,
                'broken' => false,
                'has_history' => false,
            ];
        }

        $cursor = now()->startOfDay();
        $yesterday = $cursor->copy()->subDay()->toDateString();
        $mostRecent = $dates->first();

        // No session yesterday (and none today) — streak is broken.
        if ($mostRecent !== $cursor->toDateString() && $mostRecent !== $yesterday) {
            return [
                'days' => 0,
                'broken' => true,
                'has_history' => true,
            ];
        }

        if ($mostRecent === $yesterday) {
            $cursor = $cursor->subDay();
        }

        $streak = 0;
        $set = $dates->flip();
        while ($set->has($cursor->toDateString())) {
            $streak++;
            $cursor->subDay();
        }

        return [
            'days' => $streak,
            'broken' => false,
            'has_history' => true,
        ];
    }

    private function calculateStreak(User $user): int
    {
        return (int) ($this->calculateStreakState($user)['days'] ?? 0);
    }

    private function rangeCompletionPercent(User $user, int $surah, int $start, int $end): ?int
    {
        if ($surah <= 0 || $start <= 0 || $end < $start) {
            return null;
        }

        return $this->completionPercentFromRemembered(
            $this->mainPosition->rememberedInRange($user, [
                'surah_number' => $surah,
                'ayah_start' => $start,
                'ayah_end' => $end,
            ])
        );
    }

    /**
     * @param  array{remembered_count?: int, range_ayah_count?: int}  $remembered
     */
    private function completionPercentFromRemembered(array $remembered): ?int
    {
        $total = (int) ($remembered['range_ayah_count'] ?? 0);
        if ($total <= 0) {
            return null;
        }

        return (int) round(((int) ($remembered['remembered_count'] ?? 0) / $total) * 100);
    }

    /**
     * @return Collection<int, MemorisationWeakSpot>
     */
    private function queryDashboardWeakSpotRows(User $user): Collection
    {
        return MemorisationWeakSpot::query()
            ->where('user_id', $user->id)
            ->where(function ($query) {
                $query->whereIn('status', [
                    MemorisationWeakSpot::STATUS_ACTIVE,
                    MemorisationWeakSpot::STATUS_IMPROVING,
                ])->orWhere(function ($resolved) {
                    $resolved->where('status', MemorisationWeakSpot::STATUS_RESOLVED)
                        ->where('last_identified_at', '>=', now()->subDays(21));
                });
            })
            ->orderByDesc('last_identified_at')
            ->limit(120)
            ->get();
    }

    private function planCompletionPercent(MemorisationPracticePlan $plan): ?int
    {
        $completion = is_array($plan->completion_data) ? $plan->completion_data : [];
        if (isset($completion['percent'])) {
            return max(0, min(100, (int) $completion['percent']));
        }
        if (isset($completion['completion_percent'])) {
            return max(0, min(100, (int) $completion['completion_percent']));
        }

        $priority = is_array($plan->priority_ayahs) ? $plan->priority_ayahs : [];
        if ($priority === []) {
            return null;
        }

        $done = 0;
        foreach ($priority as $entry) {
            if (is_array($entry) && ! empty($entry['completed'])) {
                $done++;
            }
        }

        return (int) round(($done / count($priority)) * 100);
    }

    private function planTechnique(MemorisationPracticePlan $plan): ?string
    {
        $techniques = is_array($plan->techniques) ? $plan->techniques : [];
        if ($techniques === []) {
            return null;
        }
        $first = $techniques[0];
        if (is_string($first)) {
            return $first;
        }
        if (is_array($first)) {
            return (string) ($first['name'] ?? $first['label'] ?? $first['id'] ?? '');
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function techniqueLabel(?string $mode, array $meta): ?string
    {
        $fromMeta = $meta['technique'] ?? $meta['recommended_technique'] ?? null;
        if (is_string($fromMeta) && $fromMeta !== '') {
            return $fromMeta;
        }

        return $mode ? ucfirst(str_replace('_', ' ', $mode)) : null;
    }

    /**
     * @param  list<array<string, mixed>>  $phrases
     */
    private function phraseForAyah(array $phrases, int $ayah): ?string
    {
        foreach ($phrases as $phrase) {
            if (! is_array($phrase)) {
                continue;
            }
            if ((int) ($phrase['ayah_number'] ?? $phrase['ayahNumber'] ?? 0) === $ayah) {
                $text = trim((string) ($phrase['text'] ?? ''));
                if ($text !== '') {
                    return $text;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<array<string, mixed>>  $words
     */
    private function wordForAyah(array $words, int $ayah): ?string
    {
        foreach ($words as $word) {
            if (! is_array($word)) {
                continue;
            }
            if ((int) ($word['ayah_number'] ?? $word['ayahNumber'] ?? $word['ayah'] ?? 0) === $ayah) {
                $text = trim((string) ($word['text'] ?? $word['word'] ?? $word['target_word'] ?? ''));
                if ($text !== '') {
                    return $text;
                }
            }
        }

        return null;
    }

    private function toDateStringOrNull(mixed $date): ?string
    {
        if ($date === null || $date === '') {
            return null;
        }

        try {
            return Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function utf8Safe(mixed $value): mixed
    {
        if (is_string($value)) {
            if (! mb_check_encoding($value, 'UTF-8')) {
                $converted = @mb_convert_encoding($value, 'UTF-8', 'UTF-8');

                return is_string($converted) ? $converted : '';
            }

            return $value;
        }

        if (is_array($value)) {
            $safe = [];
            foreach ($value as $key => $item) {
                $safeKey = is_string($key) ? (string) $this->utf8Safe($key) : $key;
                $safe[$safeKey] = $this->utf8Safe($item);
            }

            return $safe;
        }

        if (is_float($value) && ! is_finite($value)) {
            return null;
        }

        return $value;
    }

    private function firstName(User $user): string
    {
        $name = trim((string) ($user->name ?? ''));
        if ($name === '') {
            return 'friend';
        }

        $parts = preg_split('/\s+/', $name) ?: [];

        return $parts[0] ?: 'friend';
    }

    /**
     * Deep-link into a muraja'ah revision session (not setup offcanvas / AI check).
     */
    private function murajaahReviewHref(int $surah, int $ayah): string
    {
        return $this->memorisationHref([
            'surah' => $surah,
            'from' => $ayah,
            'to' => $ayah,
            'review' => 1,
            'return' => 'dashboard',
        ]);
    }

    /**
     * Build a memorisation workspace URL with actionable query params.
     *
     * @param  array<string, scalar|null>  $query
     */
    private function memorisationHref(array $query = []): string
    {
        $base = route('memorisation');
        $clean = [];
        foreach ($query as $key => $value) {
            if ($value === null || $value === '' || $value === false) {
                continue;
            }
            $clean[$key] = $value;
        }

        if ($clean === []) {
            return $base;
        }

        return $base.'?'.http_build_query($clean);
    }
}
