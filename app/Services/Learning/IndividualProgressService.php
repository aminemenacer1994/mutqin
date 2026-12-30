<?php

namespace App\Services\Learning;

use App\Enums\UserSessionStatus;
use App\Models\AiReciteAttempt;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationProgress;
use App\Models\MemorisationWeakSpot;
use App\Models\MemorisationWeakSpotOccurrence;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Achievements\AchievementCatalog;
use App\Services\Achievements\AchievementService;
use App\Services\Achievements\PracticeEvidenceService;
use App\Services\Billing\EntitlementService;
use App\Support\QuranMetadata;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Individual Progress reads stored memorisation, revision, and AI wording checks.
 * It does not invent history, and it does not treat listening or an open session
 * as a confirmed memorisation.
 */
class IndividualProgressService
{
    public const RECENT_DAYS = 3;

    public const READY_DAYS = 7;

    public const ATTENTION_DAYS = 21;

    public const DEFAULT_RANGE_LENGTH = 5;

    public const MIN_RECURRENCE = 2;

    public const MIN_CHART_ACTIVE_DAYS = 2;

    private const SESSION_SCAN_LIMIT = 400;

    private const ATTEMPT_SCAN_LIMIT = 200;

    public function __construct(
        private readonly EntitlementService $entitlements,
        private readonly AchievementService $achievements,
        private readonly AchievementCatalog $catalog,
        private readonly PracticeEvidenceService $evidence,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $user, string $window = 'month'): array
    {
        $window = in_array($window, ['week', 'month', 'all'], true) ? $window : 'month';
        $bounds = $this->bounds($window);
        $access = $this->access($user);
        $progress = $this->confirmedProgress($user);
        $sessions = $this->sessions($user);
        $attempts = $this->attempts($user);
        $spots = $this->weakSpots($user);
        $preferences = $this->preferences($user, $sessions);
        $revisionIndex = $this->revisionIndex($sessions['revision']);
        $recurringAyahs = $this->recurringAyahKeys($spots);

        $memorisation = $this->memorisation($user, $progress, $sessions, $preferences);
        $revision = $this->revision($user, $progress, $sessions, $revisionIndex, $recurringAyahs, $preferences, $access['smart_revision']);
        $ai = $this->ai($attempts, $access['trends']);
        $weak = $this->weakAreas($user, $spots, $attempts, $access['weak_area_analysis']);

        return [
            'window' => $window,
            'from' => $bounds['from']?->toDateString(),
            'to' => $bounds['to']?->toDateString(),
            'access' => $access,
            'rules' => $this->rules($preferences['range_length']),
            'overview' => $this->overview(
                $user,
                $window,
                $bounds,
                $progress,
                $sessions,
                $attempts,
                $memorisation,
                $revision,
                $ai,
                $access,
            ),
            'memorisation' => $memorisation,
            'revision' => $revision,
            'ai' => $ai,
            'weak' => $weak,
            'retention' => $this->retention($sessions, $revision, $memorisation),
        ];
    }

    /**
     * @param  array{all: list<UserSession>, revision: list<UserSession>, memorisation: list<UserSession>, unfinished: list<UserSession>, capped: bool}  $sessions
     * @param  array<string, mixed>  $revision
     * @param  array<string, mixed>  $memorisation
     * @return array<string, mixed>
     */
    private function retention(array $sessions, array $revision, array $memorisation): array
    {
        $dates = [];
        $sessionRows = [];
        foreach ([$sessions['all'] ?? [], $sessions['unfinished'] ?? []] as $group) {
            foreach ($group as $session) {
                $sessionRows[] = $session;
            }
        }
        foreach ($sessionRows as $session) {
            $stamp = $session->last_activity_at ?? $session->ended_at ?? $session->started_at;
            if ($stamp) {
                $dates[Carbon::parse($stamp)->toDateString()] = true;
            }
        }
        $days = array_keys($dates);
        rsort($days);
        $streak = 0;
        $cursor = Carbon::today();
        if ($days !== [] && $days[0] !== $cursor->toDateString() && $days[0] !== $cursor->copy()->subDay()->toDateString()) {
            $streak = 0;
        } else {
            if ($days !== [] && $days[0] === $cursor->copy()->subDay()->toDateString()) {
                $cursor = $cursor->subDay();
            }
            foreach ($days as $day) {
                if ($day !== $cursor->toDateString()) {
                    break;
                }
                $streak++;
                $cursor = $cursor->subDay();
            }
        }

        $unfinished = $memorisation['unfinished'][0] ?? null;
        $upcoming = is_array($revision['recommendations'][0] ?? null) ? $revision['recommendations'][0] : null;
        $todaysFocus = null;
        if (is_array($unfinished)) {
            $todaysFocus = [
                'label' => 'Continue where you left off',
                'detail' => (string) ($unfinished['label'] ?? $unfinished['surah_name'] ?? 'Your session'),
            ];
        } elseif (is_array($upcoming)) {
            $todaysFocus = [
                'label' => 'Today’s focus',
                'detail' => (string) ($upcoming['label'] ?? $upcoming['surah_name'] ?? 'Review'),
            ];
        }

        return [
            'streak_days' => $streak,
            'todays_focus' => $todaysFocus,
            'upcoming_review' => $upcoming,
            'incomplete_session' => is_array($unfinished) ? $unfinished : null,
            'saved_href' => '/memorisation?panel=saved',
            'ai_recite_href' => $this->hrefById(0, 'test', 0, 0, 0, ['setup' => 1]),
            'progressive_hiding_href' => '/memorisation?setup=1&technique=blur&goal=memorise',
            'hifz_plan_href' => '/memorisation?panel=hifz',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function access(User $user): array
    {
        $snapshot = $this->entitlements->snapshot($user);
        $analytics = (string) ($snapshot['features']['analytics'] ?? 'basic');
        $achievements = (string) ($snapshot['features']['achievements'] ?? 'basic');
        $advanced = $analytics === 'advanced';
        $weakAyahs = ($snapshot['features']['weak_ayahs'] ?? $advanced) === true;

        return [
            'analytics' => $advanced ? 'advanced' : 'basic',
            'achievements' => $achievements === 'all' ? 'all' : 'basic',
            'trends' => $advanced,
            'weak_area_analysis' => $weakAyahs,
            'smart_revision' => $advanced,
            'upgrade_prompt' => (bool) ($snapshot['upgrade_prompt'] ?? false),
        ];
    }

    /**
     * @return array{from: ?Carbon, to: ?Carbon}
     */
    private function bounds(string $window): array
    {
        if ($window === 'all') {
            return ['from' => null, 'to' => null];
        }

        $days = $window === 'week' ? 7 : 30;

        return [
            'from' => now()->subDays($days - 1)->startOfDay(),
            'to' => now()->endOfDay(),
        ];
    }

    /**
     * @return Collection<int, MemorisationProgress>
     */
    private function confirmedProgress(User $user): Collection
    {
        return MemorisationProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['memorised', 'mastered'])
            ->orderBy('surah_number')
            ->orderBy('ayah_number')
            ->get(['surah_number', 'ayah_number', 'status', 'completed_at', 'updated_at']);
    }

    /**
     * @return array{all: Collection<int, UserSession>, revision: list<UserSession>, memorisation: list<UserSession>, unfinished: list<UserSession>, capped: bool}
     */
    private function sessions(User $user): array
    {
        $base = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false);

        $completedCount = (clone $base)
            ->where('status', UserSessionStatus::Completed->value)
            ->count();

        $completed = (clone $base)
            ->where('status', UserSessionStatus::Completed->value)
            ->orderByDesc('ended_at')
            ->orderByDesc('id')
            ->limit(self::SESSION_SCAN_LIMIT)
            ->get([
                'id',
                'surah_number',
                'ayah_number',
                'memorisation_mode',
                'status',
                'session_duration_seconds',
                'ended_at',
                'last_activity_at',
                'started_at',
                'metadata',
            ]);

        $unfinished = (clone $base)
            ->whereIn('status', UserSessionStatus::unfinishedDatabaseValues())
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get([
                'id',
                'surah_number',
                'ayah_number',
                'memorisation_mode',
                'status',
                'session_duration_seconds',
                'ended_at',
                'last_activity_at',
                'started_at',
                'metadata',
            ]);

        $revision = [];
        $memorisation = [];
        foreach ($completed as $session) {
            if ($this->isTestSession($session)) {
                continue;
            }
            if ($this->evidence->isRevisionSession($session)) {
                $revision[] = $session;
            } elseif ($this->isMemorisationPractice($session)) {
                $memorisation[] = $session;
            }
        }

        $open = [];
        foreach ($unfinished as $session) {
            if ($this->isMemorisationPractice($session)) {
                $open[] = $session;
            }
        }

        return [
            'all' => $completed,
            'revision' => $revision,
            'memorisation' => $memorisation,
            'unfinished' => $open,
            'capped' => $completedCount > self::SESSION_SCAN_LIMIT,
        ];
    }

    /**
     * @return array{valid: Collection<int, AiReciteAttempt>, recent: Collection<int, AiReciteAttempt>, capped: bool}
     */
    private function attempts(User $user): array
    {
        $aggregate = AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->validWordingCheck()
            ->selectRaw('count(*) as valid_count, avg(accuracy_percent) as average_accuracy, max(accuracy_percent) as best_accuracy')
            ->first();
        $validCount = (int) ($aggregate->valid_count ?? 0);

        $valid = AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->validWordingCheck()
            ->with('assessment:id,model_version,algorithm_version,status,surah_number,start_ayah,end_ayah,overall_accuracy,failure_reason')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::ATTEMPT_SCAN_LIMIT)
            ->get();

        $recent = AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->with('assessment:id,model_version,algorithm_version,status,surah_number,start_ayah,end_ayah,overall_accuracy,failure_reason')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        return [
            'valid' => $valid,
            'valid_count' => $validCount,
            'average' => $validCount > 0 ? (int) round((float) $aggregate->average_accuracy) : null,
            'best' => $validCount > 0 ? (int) $aggregate->best_accuracy : null,
            'recent' => $recent,
            'capped' => $validCount > self::ATTEMPT_SCAN_LIMIT,
        ];
    }

    /**
     * @return Collection<int, MemorisationWeakSpot>
     */
    private function weakSpots(User $user): Collection
    {
        return MemorisationWeakSpot::query()
            ->where('user_id', $user->id)
            ->where(function ($query) {
                $query->whereNull('teacher_review_status')
                    ->orWhere('teacher_review_status', '!=', MemorisationWeakSpot::REVIEW_DISMISSED);
            })
            ->orderByDesc('last_identified_at')
            ->limit(80)
            ->get();
    }

    /**
     * @param  array{memorisation: list<UserSession>, revision: list<UserSession>, unfinished: list<UserSession>}  $sessions
     * @return array{range_length: int, range_length_source: string, query: array<string, scalar>}
     */
    private function preferences(User $user, array $sessions): array
    {
        $stored = is_array($user->practice_preferences) ? $user->practice_preferences : [];
        $preferred = (int) ($stored['preferred_ayah_count'] ?? 0);
        $source = 'default';
        if ($preferred >= 1 && $preferred <= 20) {
            $source = 'practice_preferences.preferred_ayah_count';
        } else {
            $preferred = self::DEFAULT_RANGE_LENGTH;
        }

        $query = [];
        $latest = $sessions['memorisation'][0] ?? $sessions['revision'][0] ?? null;
        if ($latest instanceof UserSession) {
            $config = $this->config($latest);
            $reciter = (string) ($config['reciter'] ?? '');
            if (preg_match('/^ar\.[a-z0-9]+$/i', $reciter) === 1) {
                $query['reciter'] = $reciter;
            }
            $speed = (float) ($config['speed'] ?? $config['playback_speed'] ?? 0);
            $speedKey = rtrim(rtrim(number_format($speed, 2, '.', ''), '0'), '.');
            if (in_array($speedKey, ['0.5', '0.75', '1', '1.25', '1.5', '2'], true)) {
                $query['speed'] = $speedKey;
            }
            $repetitions = (int) ($config['repetitions'] ?? $config['repetitionsPerStep'] ?? 0);
            if ($repetitions >= 1 && $repetitions <= 10) {
                $query['repetitions'] = $repetitions;
            }
        }

        return [
            'range_length' => $preferred,
            'range_length_source' => $source,
            'query' => $query,
        ];
    }

    /**
     * @param  list<UserSession>  $sessions
     * @return array<string, Carbon>
     */
    private function revisionIndex(array $sessions): array
    {
        $index = [];
        foreach ($sessions as $session) {
            $at = $this->occurredAt($session);
            if ($at === null) {
                continue;
            }
            foreach ($this->ayahKeys($session) as $key) {
                if (! isset($index[$key]) || $at->greaterThan($index[$key])) {
                    $index[$key] = $at->copy();
                }
            }
        }

        return $index;
    }

    /**
     * @param  Collection<int, MemorisationWeakSpot>  $spots
     * @return array<string, true>
     */
    private function recurringAyahKeys(Collection $spots): array
    {
        $keys = [];
        foreach ($spots as $spot) {
            if ($spot->recurrenceState() !== MemorisationWeakSpot::STATE_RECURRING) {
                continue;
            }
            $surah = (int) $spot->surah_number;
            $ayah = (int) $spot->ayah_number;
            if ($surah > 0 && $ayah > 0) {
                $keys[$surah.':'.$ayah] = true;
            }
        }

        return $keys;
    }

    /**
     * @param  Collection<int, MemorisationProgress>  $progress
     * @param  array{memorisation: list<UserSession>, unfinished: list<UserSession>, capped: bool}  $sessions
     * @param  array{range_length: int, query: array<string, scalar>}  $preferences
     * @return array<string, mixed>
     */
    private function memorisation(User $user, Collection $progress, array $sessions, array $preferences): array
    {
        $bySurah = [];
        $seen = [];
        foreach ($progress as $row) {
            $surah = (int) $row->surah_number;
            $ayah = (int) $row->ayah_number;
            if ($surah < 1 || $ayah < 1) {
                continue;
            }
            $key = $surah.':'.$ayah;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $bySurah[$surah][] = $ayah;
        }

        $surahs = [];
        foreach ($bySurah as $surah => $ayahs) {
            $limit = QuranMetadata::ayahCount((int) $surah);
            $unique = array_values(array_unique($ayahs));
            sort($unique);
            $count = count($unique);
            $surahs[] = [
                'surah_number' => (int) $surah,
                'surah_name' => QuranMetadata::name((int) $surah),
                'surah_name_ar' => QuranMetadata::arabicName((int) $surah),
                'memorised' => $count,
                'total' => $limit,
                'percent' => $limit ? (int) round(100 * $count / $limit) : null,
                'ranges' => $this->collapse((int) $surah, $unique),
            ];
        }

        $practised = [];
        $duration = 0;
        $durationSamples = 0;
        foreach ($sessions['memorisation'] as $session) {
            $range = $this->rangeOf($session);
            if ($range['surah'] > 0) {
                $practised[$range['surah']] = true;
            }
            $seconds = (int) ($session->session_duration_seconds ?? 0);
            if ($seconds > 0) {
                $duration += $seconds;
                $durationSamples++;
            }
        }

        $unfinished = [];
        foreach ($sessions['unfinished'] as $session) {
            $range = $this->rangeOf($session);
            if ($range['surah'] < 1 || $range['from'] < 1) {
                continue;
            }
            $unfinished[] = array_merge($this->passage($range['surah'], $range['from'], $range['to']), [
                'session_id' => (int) $session->id,
                'at' => $this->occurredAt($session)?->toIso8601String(),
                'href' => $this->href($user, 'memorise', 0, 0, 0, [
                    'resume' => 1,
                    'session' => (int) $session->id,
                ]),
            ]);
        }

        $recent = [];
        foreach (array_slice($sessions['memorisation'], 0, 8) as $session) {
            $range = $this->rangeOf($session);
            if ($range['surah'] < 1) {
                continue;
            }
            $recent[] = array_merge($this->passage($range['surah'], $range['from'], $range['to']), [
                'at' => $this->occurredAt($session)?->toIso8601String(),
                'duration_seconds' => ((int) $session->session_duration_seconds) > 0 ? (int) $session->session_duration_seconds : null,
                'href' => $this->href($user, 'memorise', $range['surah'], $range['from'], $range['to'], $preferences['query']),
            ]);
        }

        $continue = $unfinished[0] ?? null;
        if ($continue === null && isset($sessions['memorisation'][0])) {
            $range = $this->rangeOf($sessions['memorisation'][0]);
            if ($range['surah'] > 0) {
                $continue = array_merge($this->passage($range['surah'], $range['from'], $range['to']), [
                    'href' => $this->href($user, 'memorise', $range['surah'], $range['from'], $range['to'], $preferences['query']),
                ]);
            }
        }

        return [
            'confirmed' => count($seen),
            'surahs_practised' => count($practised),
            'duration_seconds' => $durationSamples > 0 ? $duration : null,
            'sessions_capped' => (bool) $sessions['capped'],
            'surahs' => $surahs,
            'unfinished' => $unfinished,
            'recent' => $recent,
            'continue_href' => $continue['href'] ?? $this->href($user, 'memorise', 0, 0, 0, ['setup' => 1]),
            'start_href' => $this->href($user, 'memorise', 0, 0, 0, ['setup' => 1]),
        ];
    }

    /**
     * @param  Collection<int, MemorisationProgress>  $progress
     * @param  array{revision: list<UserSession>, capped: bool}  $sessions
     * @param  array<string, Carbon>  $revisionIndex
     * @param  array<string, true>  $recurringAyahs
     * @param  array{range_length: int, range_length_source: string, query: array<string, scalar>}  $preferences
     * @return array<string, mixed>
     */
    private function revision(User $user, Collection $progress, array $sessions, array $revisionIndex, array $recurringAyahs, array $preferences, bool $smart): array
    {
        $ayahs = [];
        $seen = [];
        foreach ($progress as $row) {
            $surah = (int) $row->surah_number;
            $ayah = (int) $row->ayah_number;
            $key = $surah.':'.$ayah;
            if ($surah < 1 || $ayah < 1 || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $last = $revisionIndex[$key] ?? null;
            $ayahs[] = [
                'surah' => $surah,
                'ayah' => $ayah,
                'status' => $this->revisionStatus($last, isset($recurringAyahs[$key])),
                'last' => $last,
            ];
        }

        $revisedKeys = [];
        foreach ($sessions['revision'] as $session) {
            foreach ($this->ayahKeys($session) as $key) {
                $revisedKeys[$key] = true;
            }
        }

        $lastRevised = null;
        foreach ($sessions['revision'] as $session) {
            $at = $this->occurredAt($session);
            if ($at !== null && ($lastRevised === null || $at->greaterThan($lastRevised))) {
                $lastRevised = $at->copy();
            }
        }

        $recommendations = null;
        if ($smart) {
            $recommendations = $this->recommendations($user, $ayahs, $preferences);
        }

        $statuses = [
            'recently_revised' => 0,
            'ready_to_revisit' => 0,
            'needs_attention' => 0,
            'not_yet_revised' => 0,
        ];
        $rows = [];
        foreach ($ayahs as $ayah) {
            $statuses[$ayah['status']]++;
            if (count($rows) >= 12) {
                continue;
            }
            if (! in_array($ayah['status'], ['needs_attention', 'ready_to_revisit', 'not_yet_revised'], true)) {
                continue;
            }
            $passage = $this->passage($ayah['surah'], $ayah['ayah'], $ayah['ayah']);
            $rows[] = array_merge($passage, [
                'status' => $ayah['status'],
                'last_revised_at' => $ayah['last']?->toIso8601String(),
                'href' => $this->href($user, 'revise', $ayah['surah'], $ayah['ayah'], $ayah['ayah'], $preferences['query']),
            ]);
        }

        return [
            'unique_ayahs' => count($revisedKeys),
            'sessions' => count($sessions['revision']),
            'sessions_capped' => (bool) ($sessions['capped'] ?? false),
            'last_revised_at' => $lastRevised?->toIso8601String(),
            'statuses' => $statuses,
            'ranges' => $rows,
            'recommendations' => $recommendations,
            'history' => $this->historyWithOwner($user, $sessions['revision'], $preferences),
            'start_href' => $this->href($user, 'revise', 0, 0, 0, ['setup' => 1]),
        ];
    }

    /**
     * @param  list<UserSession>  $sessions
     * @param  array{query: array<string, scalar>}  $preferences
     * @return list<array<string, mixed>>
     */
    private function historyWithOwner(User $user, array $sessions, array $preferences): array
    {
        $history = [];
        foreach (array_slice($sessions, 0, 12) as $session) {
            $range = $this->rangeOf($session);
            if ($range['surah'] < 1) {
                continue;
            }
            $history[] = array_merge($this->passage($range['surah'], $range['from'], $range['to']), [
                'at' => $this->occurredAt($session)?->toIso8601String(),
                'href' => $this->href($user, 'revise', $range['surah'], $range['from'], $range['to'], $preferences['query']),
            ]);
        }

        return $history;
    }

    /**
     * @param  list<array{surah: int, ayah: int, status: string, last: ?Carbon}>  $ayahs
     * @param  array{range_length: int, query: array<string, scalar>}  $preferences
     * @return list<array<string, mixed>>
     */
    private function recommendations(User $user, array $ayahs, array $preferences): array
    {
        $rank = [
            'needs_attention' => 0,
            'ready_to_revisit' => 1,
            'not_yet_revised' => 2,
        ];
        $picked = array_values(array_filter($ayahs, fn (array $ayah) => isset($rank[$ayah['status']])));
        usort($picked, function (array $a, array $b) use ($rank) {
            $byStatus = $rank[$a['status']] <=> $rank[$b['status']];
            if ($byStatus !== 0) {
                return $byStatus;
            }
            $aLast = $a['last']?->getTimestamp() ?? 0;
            $bLast = $b['last']?->getTimestamp() ?? 0;

            return $aLast <=> $bLast;
        });

        $groups = [];
        foreach ($picked as $ayah) {
            $placed = false;
            foreach ($groups as &$group) {
                $same = $group['surah'] === $ayah['surah'] && $group['status'] === $ayah['status'];
                $touches = $ayah['ayah'] === $group['to'] + 1;
                if ($same && $touches && ($group['to'] - $group['from'] + 1) < $preferences['range_length']) {
                    $group['to'] = $ayah['ayah'];
                    $placed = true;
                    break;
                }
            }
            unset($group);
            if (! $placed) {
                $groups[] = [
                    'surah' => $ayah['surah'],
                    'from' => $ayah['ayah'],
                    'to' => $ayah['ayah'],
                    'status' => $ayah['status'],
                ];
            }
            if (count($groups) >= 3) {
                break;
            }
        }

        $items = [];
        foreach (array_slice($groups, 0, 3) as $group) {
            $items[] = array_merge($this->passage($group['surah'], $group['from'], $group['to']), [
                'status' => $group['status'],
                'reason' => $group['status'],
                'href' => $this->href($user, 'revise', $group['surah'], $group['from'], $group['to'], $preferences['query']),
            ]);
        }

        return $items;
    }

    /**
     * @param  array{valid: Collection<int, AiReciteAttempt>, recent: Collection<int, AiReciteAttempt>, capped: bool}  $attempts
     * @return array<string, mixed>
     */
    private function ai(array $attempts, bool $trends): array
    {
        $latest = null;
        foreach ($attempts['valid'] as $attempt) {
            if ($attempt->accuracy_percent === null) {
                continue;
            }
            $latest = (int) $attempt->accuracy_percent;
            break;
        }

        $results = [];
        foreach ($attempts['recent'] as $attempt) {
            $row = $this->attemptRow($attempt);
            if ($row === null) {
                continue;
            }
            $results[] = $row;
            if (count($results) >= 12) {
                break;
            }
        }

        $failed = 0;
        foreach ($results as $row) {
            if (! empty($row['failed'])) {
                $failed++;
            }
        }

        return [
            'completed' => (int) $attempts['valid_count'] + $failed,
            'latest' => $latest,
            'average' => $trends ? $attempts['average'] : null,
            'best' => $trends ? $attempts['best'] : null,
            'attempts_capped' => (bool) $attempts['capped'],
            'trends' => $trends ? $this->trends($attempts['valid']) : null,
            'results' => $results,
            'start_href' => $this->hrefById(0, 'test', 0, 0, 0, ['setup' => 1]),
            'disclaimer' => true,
        ];
    }

    /**
     * @param  Collection<int, AiReciteAttempt>  $valid
     * @return list<array<string, mixed>>
     */
    private function trends(Collection $valid): array
    {
        $groups = [];
        foreach ($valid as $attempt) {
            $model = trim((string) ($attempt->assessment?->model_version ?? ''));
            if ($model === '' || $attempt->accuracy_percent === null) {
                continue;
            }
            $range = $this->attemptRange($attempt);
            if ($range['surah'] < 1 || $range['from'] < 1) {
                continue;
            }
            $key = $range['surah'].':'.$range['from'].'-'.$range['to'].'|'.$model;
            $groups[$key] ??= [
                'passage' => $this->passage($range['surah'], $range['from'], $range['to']),
                'model_version' => $model,
                'scores' => [],
            ];
            $groups[$key]['scores'][] = [
                'at' => optional($attempt->created_at)?->toIso8601String(),
                'score' => (int) $attempt->accuracy_percent,
                'stamp' => optional($attempt->created_at)?->getTimestamp() ?? 0,
            ];
        }

        $trends = [];
        foreach ($groups as $group) {
            if (count($group['scores']) < 2) {
                continue;
            }
            usort($group['scores'], fn (array $a, array $b) => $a['stamp'] <=> $b['stamp']);
            $first = (int) $group['scores'][0]['score'];
            $last = (int) $group['scores'][count($group['scores']) - 1]['score'];
            $delta = $last - $first;
            $direction = 'steady';
            if ($delta >= 3) {
                $direction = 'improving';
            } elseif ($delta <= -3) {
                $direction = 'slipping';
            }
            $trends[] = array_merge($group['passage'], [
                'model_version' => $group['model_version'],
                'attempts' => count($group['scores']),
                'first' => $first,
                'latest' => $last,
                'direction' => $direction,
                'scope' => 'same_range_and_model',
            ]);
        }

        usort($trends, fn (array $a, array $b) => $b['attempts'] <=> $a['attempts']);

        return array_slice($trends, 0, 5);
    }

    /**
     * @param  Collection<int, MemorisationWeakSpot>  $spots
     * @param  array{valid: Collection<int, AiReciteAttempt>, recent: Collection<int, AiReciteAttempt>}  $attempts
     * @return array<string, mixed>
     */
    private function weakAreas(User $user, Collection $spots, array $attempts, bool $advanced): array
    {
        if (! $advanced) {
            return [
                // Do not serialize ayah-level weakness data to Free accounts.
                // The latest assessment remains available in its result modal.
                'mode' => 'locked',
                'items' => [],
                'resolved' => [],
            ];
        }

        $active = [];
        $resolved = [];
        foreach ($spots as $spot) {
            $surah = (int) $spot->surah_number;
            $ayah = (int) $spot->ayah_number;
            if ($surah < 1 || $ayah < 1) {
                continue;
            }
            $key = $surah.':'.$ayah;
            $state = $spot->recurrenceState();
            if ($state === MemorisationWeakSpot::STATE_RESOLVED) {
                $resolved[$key] ??= [];
                $resolved[$key][] = $spot;

                continue;
            }
            $active[$key] ??= [];
            $active[$key][] = $spot;
        }

        $items = [];
        foreach ($active as $group) {
            $row = $this->ayahWeakRow($user, $group, $attempts['valid']);
            if ($row !== null) {
                $items[] = $row;
            }
        }
        usort($items, fn (array $a, array $b) => strcmp((string) ($b['last_identified_at'] ?? ''), (string) ($a['last_identified_at'] ?? '')));

        $resolvedRows = [];
        foreach ($resolved as $group) {
            $row = $this->ayahWeakRow($user, $group, $attempts['valid'], true);
            if ($row !== null) {
                $resolvedRows[] = $row;
            }
        }
        usort($resolvedRows, fn (array $a, array $b) => strcmp((string) ($b['last_identified_at'] ?? ''), (string) ($a['last_identified_at'] ?? '')));

        return [
            'mode' => 'repeated',
            'items' => array_slice($items, 0, 20),
            'resolved' => array_slice($resolvedRows, 0, 8),
        ];
    }

    /**
     * @param  Collection<int, AiReciteAttempt>  $valid
     * @return list<array<string, mixed>>
     */
    private function latestFlags(Collection $valid): array
    {
        $attempt = $valid->first();
        if (! $attempt instanceof AiReciteAttempt) {
            return [];
        }
        $range = $this->attemptRange($attempt);
        $words = $this->storedWords($attempt);
        $byAyah = [];
        foreach ($words as $word) {
            $state = $this->wordState($word);
            if (! in_array($state, ['mismatch', 'uncertain', 'skipped'], true)) {
                continue;
            }
            $ayah = (int) ($word['ayah_number'] ?? $word['ayah'] ?? $range['from']);
            if ($ayah < 1) {
                continue;
            }
            $byAyah[$ayah] ??= [];
            $byAyah[$ayah][] = $word;
        }

        $items = [];
        foreach ($byAyah as $ayah => $flagged) {
            $states = array_map(fn (array $word) => $this->wordState($word), $flagged);
            $onlyUncertain = $states !== [] && count(array_filter($states, fn (string $state) => $state !== 'uncertain')) === 0;
            $items[] = array_merge($this->passage($range['surah'], (int) $ayah, (int) $ayah), [
                'status' => 'needs_practice',
                'persistent' => false,
                'uncertain_only' => $onlyUncertain,
                'affected_words' => $this->affectedWordsFromFlagged($flagged),
                'flagged_checks' => 1,
                'last_identified_at' => optional($attempt->created_at)?->toIso8601String(),
                'latest_accuracy' => $attempt->accuracy_percent === null ? null : (int) $attempt->accuracy_percent,
                'reference_text' => $this->referenceText($words, (int) $ayah),
                'words' => $this->publicWords($words, (int) $ayah),
                'word_index' => $this->firstIndex($flagged),
                'attempt_id' => (int) $attempt->id,
                'href_revise' => $this->hrefById((int) $attempt->user_id, 'revise', $range['surah'], (int) $ayah, (int) $ayah, []),
                'href_practise' => $this->hrefById((int) $attempt->user_id, 'memorise', $range['surah'], (int) $ayah, (int) $ayah, []),
                'href_retest' => $this->hrefById((int) $attempt->user_id, 'test', $range['surah'], (int) $ayah, (int) $ayah, [
                    'prior_assessment' => (int) ($attempt->memorisation_assessment_id ?? 0),
                ]),
            ]);
        }

        return $items;
    }

    /**
     * @param  list<MemorisationWeakSpot>  $spots
     * @param  Collection<int, AiReciteAttempt>  $valid
     * @return array<string, mixed>|null
     */
    private function ayahWeakRow(User $user, array $spots, Collection $valid, bool $resolved = false): ?array
    {
        if ($spots === []) {
            return null;
        }

        usort($spots, fn (MemorisationWeakSpot $a, MemorisationWeakSpot $b) => ($b->last_identified_at?->getTimestamp() ?? 0)
            <=> ($a->last_identified_at?->getTimestamp() ?? 0));

        $primary = $spots[0];
        $surah = (int) $primary->surah_number;
        $ayah = (int) $primary->ayah_number;
        if ($surah < 1 || $ayah < 1) {
            return null;
        }

        $states = array_map(fn (MemorisationWeakSpot $spot) => $spot->recurrenceState(), $spots);
        $status = $this->weakGroupStatus($states, $resolved);
        $persistent = ! $resolved && in_array(MemorisationWeakSpot::STATE_RECURRING, $states, true);

        $attempt = $this->attemptCovering($valid, $surah, $ayah);
        $words = $attempt instanceof AiReciteAttempt ? $this->storedWords($attempt) : [];
        $range = $attempt instanceof AiReciteAttempt
            ? $this->attemptRange($attempt)
            : ['surah' => $surah, 'from' => $ayah, 'to' => $ayah];

        $flagged = array_values(array_filter($words, function (array $word) use ($ayah) {
            $state = $this->wordState($word);
            if (! in_array($state, ['mismatch', 'uncertain', 'skipped'], true)) {
                return false;
            }
            $wordAyah = (int) ($word['ayah_number'] ?? $word['ayah'] ?? $ayah);

            return $wordAyah < 1 || $wordAyah === $ayah;
        }));
        $wordStates = array_map(fn (array $word) => $this->wordState($word), $flagged);
        $uncertainOnly = ! $resolved
            && $wordStates !== []
            && count(array_filter($wordStates, fn (string $state) => $state !== 'uncertain')) === 0
            && ! in_array(MemorisationWeakSpot::STATE_RECURRING, $states, true);

        $lastIdentified = null;
        foreach ($spots as $spot) {
            $at = $spot->last_identified_at;
            if ($at !== null && ($lastIdentified === null || $at->greaterThan($lastIdentified))) {
                $lastIdentified = $at->copy();
            }
        }

        $priorAssessment = 0;
        foreach ($spots as $spot) {
            $id = (int) ($spot->last_assessment_id ?? 0);
            if ($id > 0) {
                $priorAssessment = $id;
                break;
            }
        }

        $affectedWords = $this->affectedWordsFromSpots($spots);
        $wordIndex = $affectedWords[0]['word_index'] ?? $this->firstIndex($flagged);

        return array_merge($this->passage($surah, $ayah, $ayah), [
            'status' => $status,
            'persistent' => $persistent,
            'uncertain_only' => $uncertainOnly,
            'affected_words' => $affectedWords,
            'spot_type' => (string) $primary->spot_type,
            'word_index' => $wordIndex,
            'flagged_checks' => $this->distinctAssessmentAttempts($spots),
            'last_identified_at' => $lastIdentified?->toIso8601String(),
            'latest_accuracy' => $attempt?->accuracy_percent === null ? null : (int) $attempt->accuracy_percent,
            'reference_text' => $this->referenceText($words, $ayah),
            'words' => $this->publicWords($words, $ayah),
            'attempt_id' => $attempt instanceof AiReciteAttempt ? (int) $attempt->id : null,
            'action' => $persistent ? 'revise' : 'retest',
            'href_revise' => $this->hrefById((int) $user->id, 'revise', $surah, $ayah, $ayah, []),
            'href_practise' => $this->hrefById((int) $user->id, 'memorise', $surah, $ayah, $ayah, []),
            'href_retest' => $this->hrefById((int) $user->id, 'test', $surah, $ayah, $ayah, [
                'prior_assessment' => $priorAssessment,
            ]),
        ]);
    }

    /**
     * @param  list<string>  $states
     */
    private function weakGroupStatus(array $states, bool $resolved): string
    {
        if ($resolved) {
            return 'no_longer_flagged';
        }
        if (in_array(MemorisationWeakSpot::STATE_IMPROVING, $states, true)
            && ! in_array(MemorisationWeakSpot::STATE_RECURRING, $states, true)
            && ! in_array(MemorisationWeakSpot::STATE_INSUFFICIENT, $states, true)) {
            return 'improving';
        }

        return 'needs_practice';
    }

    /**
     * @param  list<MemorisationWeakSpot>  $spots
     * @return list<array<string, mixed>>
     */
    private function affectedWordsFromSpots(array $spots): array
    {
        $rows = [];
        $seen = [];
        foreach ($spots as $spot) {
            $index = $spot->word_index;
            $key = $index === null ? 'ayah:'.$spot->id : 'word:'.(int) $index;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $rows[] = [
                'spot_id' => (int) $spot->id,
                'spot_type' => (string) $spot->spot_type,
                'word_index' => $index === null ? null : (int) $index,
                'affected_attempt_count' => (int) $spot->affected_attempt_count,
            ];
        }

        usort($rows, fn (array $a, array $b) => ($a['word_index'] ?? PHP_INT_MAX) <=> ($b['word_index'] ?? PHP_INT_MAX));

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $flagged
     * @return list<array<string, mixed>>
     */
    private function affectedWordsFromFlagged(array $flagged): array
    {
        $rows = [];
        $seen = [];
        foreach ($flagged as $word) {
            $index = $word['ayah_word_index'] ?? $word['word_index'] ?? null;
            if ($index === null || $index === '') {
                continue;
            }
            $key = (int) $index;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $rows[] = [
                'spot_id' => null,
                'spot_type' => 'word',
                'word_index' => $key,
                'affected_attempt_count' => 1,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<MemorisationWeakSpot>  $spots
     */
    private function distinctAssessmentAttempts(array $spots): int
    {
        if ($spots === []) {
            return 0;
        }

        $spotIds = array_map(fn (MemorisationWeakSpot $spot) => (int) $spot->id, $spots);
        $fromOccurrences = (int) MemorisationWeakSpotOccurrence::query()
            ->whereIn('weak_spot_id', $spotIds)
            ->whereNotNull('assessment_id')
            ->distinct()
            ->count('assessment_id');

        if ($fromOccurrences > 0) {
            return $fromOccurrences;
        }

        $assessmentIds = [];
        foreach ($spots as $spot) {
            foreach (['last_assessment_id', 'source_assessment_id'] as $column) {
                $id = (int) ($spot->{$column} ?? 0);
                if ($id > 0) {
                    $assessmentIds[$id] = true;
                }
            }
        }

        if ($assessmentIds !== []) {
            return count($assessmentIds);
        }

        $max = 0;
        foreach ($spots as $spot) {
            $max = max($max, (int) $spot->affected_attempt_count);
        }

        return max(1, $max);
    }

    /**
     * @param  Collection<int, AiReciteAttempt>  $valid
     */
    private function attemptCovering(Collection $valid, int $surah, int $ayah): ?AiReciteAttempt
    {
        foreach ($valid as $attempt) {
            $range = $this->attemptRange($attempt);
            if ($range['surah'] === $surah && $ayah >= $range['from'] && $ayah <= $range['to']) {
                return $attempt;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, MemorisationProgress>  $progress
     * @param  array{memorisation: list<UserSession>, revision: list<UserSession>, unfinished: list<UserSession>}  $sessions
     * @param  array{valid: Collection<int, AiReciteAttempt>, recent: Collection<int, AiReciteAttempt>}  $attempts
     * @param  array<string, mixed>  $memorisation
     * @param  array<string, mixed>  $revision
     * @param  array<string, mixed>  $ai
     * @param  array{from: ?Carbon, to: ?Carbon}  $bounds
     * @param  array<string, mixed>  $access
     * @return array<string, mixed>
     */
    private function overview(
        User $user,
        string $window,
        array $bounds,
        Collection $progress,
        array $sessions,
        array $attempts,
        array $memorisation,
        array $revision,
        array $ai,
        array $access,
    ): array {
        $memorised = 0;
        $seen = [];
        foreach ($progress as $row) {
            $key = (int) $row->surah_number.':'.(int) $row->ayah_number;
            if (isset($seen[$key]) || (int) $row->surah_number < 1) {
                continue;
            }
            $seen[$key] = true;
            $at = $row->completed_at ?? $row->updated_at;
            if ($this->inWindow($at, $bounds['from'], $bounds['to'])) {
                $memorised++;
            }
        }

        $revised = [];
        $events = [];
        foreach (array_merge($sessions['memorisation'], $sessions['revision']) as $session) {
            $at = $this->occurredAt($session);
            if (! $this->inWindow($at, $bounds['from'], $bounds['to'])) {
                continue;
            }
            $kind = $this->evidence->isRevisionSession($session) ? 'revise' : 'memorise';
            if ($kind === 'revise') {
                foreach ($this->ayahKeys($session) as $key) {
                    $revised[$key] = true;
                }
            }
            $range = $this->rangeOf($session);
            $events[] = [
                'kind' => $kind,
                'at' => $at?->toIso8601String(),
                'stamp' => $at?->getTimestamp() ?? 0,
                'passage' => $range['surah'] > 0 ? $this->passage($range['surah'], $range['from'], $range['to']) : null,
                'accuracy' => null,
            ];
        }

        $periodQuery = AiReciteAttempt::query()
            ->where('user_id', $user->id)
            ->validWordingCheck();
        if ($bounds['from'] !== null && $bounds['to'] !== null) {
            $periodQuery->whereBetween('created_at', [$bounds['from'], $bounds['to']]);
        }
        $periodCount = (clone $periodQuery)->count();
        $periodAverage = $periodCount > 0 ? (int) round((float) (clone $periodQuery)->avg('accuracy_percent')) : null;

        foreach ($attempts['valid'] as $attempt) {
            $at = $attempt->created_at;
            if (! $this->inWindow($at, $bounds['from'], $bounds['to'])) {
                continue;
            }
            $range = $this->attemptRange($attempt);
            $events[] = [
                'kind' => 'test',
                'at' => optional($at)?->toIso8601String(),
                'stamp' => optional($at)?->getTimestamp() ?? 0,
                'passage' => $range['surah'] > 0 ? $this->passage($range['surah'], $range['from'], $range['to']) : null,
                'accuracy' => $attempt->accuracy_percent === null ? null : (int) $attempt->accuracy_percent,
                'attempt_id' => (int) $attempt->id,
            ];
        }

        usort($events, fn (array $a, array $b) => $b['stamp'] <=> $a['stamp']);

        return [
            'memorised' => $window === 'all' ? (int) $memorisation['confirmed'] : $memorised,
            'revised' => count($revised),
            'wording_match' => ($access['trends'] ?? false) ? $periodAverage : ($ai['latest'] ?? null),
            'wording_match_kind' => ($access['trends'] ?? false) ? 'average' : 'latest',
            'chart' => ($access['trends'] ?? false) ? $this->chart($events, $window) : ['sufficient' => false, 'buckets' => [], 'locked' => true],
            'next' => $this->nextAction($user, $memorisation, $revision, $ai, $sessions),
            'recent' => array_slice($events, 0, 3),
            'achievements' => $this->achievementSummary($user, $access['achievements'] === 'all'),
        ];
    }

    /**
     * @param  list<array{stamp: int}>  $events
     * @return array<string, mixed>
     */
    private function chart(array $events, string $window): array
    {
        $end = now()->startOfDay();
        if ($window === 'week') {
            $start = $end->copy()->subDays(6);
            $buckets = $this->dailyBuckets($start, $end);
        } elseif ($window === 'month') {
            $start = $end->copy()->subDays(29)->startOfWeek(Carbon::MONDAY);
            $buckets = $this->weeklyBuckets($start, $end);
        } else {
            $start = $end->copy()->subWeeks(7)->startOfWeek(Carbon::MONDAY);
            $buckets = $this->weeklyBuckets($start, $end);
        }

        foreach ($events as $event) {
            $stamp = (int) ($event['stamp'] ?? 0);
            if ($stamp <= 0) {
                continue;
            }
            $day = Carbon::createFromTimestamp($stamp)->startOfDay();
            if ($day->lt($start)) {
                continue;
            }
            $key = $window === 'week'
                ? $day->toDateString()
                : $day->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            if (isset($buckets[$key])) {
                $buckets[$key]['value']++;
            }
        }

        $active = 0;
        foreach ($buckets as $bucket) {
            if ($bucket['value'] > 0) {
                $active++;
            }
        }

        return [
            'sufficient' => $active >= self::MIN_CHART_ACTIVE_DAYS,
            'grain' => $window === 'week' ? 'day' : 'week',
            'buckets' => array_values($buckets),
        ];
    }

    /**
     * @return array<string, array{key: string, label: string, value: int}>
     */
    private function dailyBuckets(Carbon $start, Carbon $end): array
    {
        $buckets = [];
        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $buckets[$cursor->toDateString()] = [
                'key' => $cursor->toDateString(),
                'label' => $cursor->format('D j'),
                'value' => 0,
            ];
            $cursor->addDay();
        }

        return $buckets;
    }

    /**
     * @return array<string, array{key: string, label: string, value: int}>
     */
    private function weeklyBuckets(Carbon $start, Carbon $end): array
    {
        $buckets = [];
        $cursor = $start->copy()->startOfWeek(Carbon::MONDAY);
        while ($cursor->lte($end)) {
            $key = $cursor->toDateString();
            $buckets[$key] = [
                'key' => $key,
                'label' => $cursor->format('j M'),
                'value' => 0,
            ];
            $cursor->addWeek();
        }

        return $buckets;
    }

    /**
     * @param  array<string, mixed>  $memorisation
     * @param  array<string, mixed>  $revision
     * @param  array<string, mixed>  $ai
     * @param  array{unfinished: list<UserSession>}  $sessions
     * @return array<string, mixed>
     */
    private function nextAction(User $user, array $memorisation, array $revision, array $ai, array $sessions): array
    {
        $open = $memorisation['unfinished'][0] ?? null;
        if (is_array($open) && ! empty($open['href'])) {
            return [
                'kind' => 'continue',
                'href' => $open['href'],
                'passage' => $open,
            ];
        }

        $recommendation = is_array($revision['recommendations'] ?? null) ? ($revision['recommendations'][0] ?? null) : null;
        if (is_array($recommendation) && ! empty($recommendation['href'])) {
            return [
                'kind' => 'revise',
                'href' => $recommendation['href'],
                'passage' => $recommendation,
            ];
        }

        if ((int) $memorisation['confirmed'] === 0) {
            return [
                'kind' => 'memorise',
                'href' => $memorisation['start_href'],
                'passage' => null,
            ];
        }

        $needs = null;
        foreach ($revision['ranges'] ?? [] as $range) {
            if (($range['status'] ?? '') === 'not_yet_revised' || ($range['status'] ?? '') === 'needs_attention') {
                $needs = $range;
                break;
            }
        }
        if (is_array($needs) && (int) $revision['sessions'] === 0) {
            return [
                'kind' => 'revise',
                'href' => $needs['href'],
                'passage' => $needs,
            ];
        }

        if ((int) $ai['completed'] === 0 && (int) $memorisation['confirmed'] > 0) {
            $range = $memorisation['surahs'][0]['ranges'][0] ?? null;
            if (is_array($range)) {
                return [
                    'kind' => 'test',
                    'href' => $this->href($user, 'test', (int) $range['surah_number'], (int) $range['from'], (int) $range['to'], []),
                    'passage' => $range,
                ];
            }
        }

        if (is_array($needs)) {
            return [
                'kind' => 'revise',
                'href' => $needs['href'],
                'passage' => $needs,
            ];
        }

        return [
            'kind' => 'memorise',
            'href' => $memorisation['continue_href'] ?: $memorisation['start_href'],
            'passage' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function achievementSummary(User $user, bool $allLevels): array
    {
        try {
            $widget = $this->achievements->dashboardWidget($user);
        } catch (\Throwable $error) {
            report($error);

            return ['earned' => 0, 'recent' => [], 'next' => null];
        }

        $recent = [];
        foreach (array_slice($widget['recent_unlocked'] ?? [], 0, 3) as $item) {
            if (! is_array($item) || empty($item['id'])) {
                continue;
            }
            $recent[] = ['id' => (string) $item['id']];
        }

        $earnedIds = [];
        foreach ($widget['items'] ?? [] as $item) {
            if (! is_array($item) || ($item['state'] ?? '') !== 'unlocked' || empty($item['id'])) {
                continue;
            }
            $earnedIds[] = (string) $item['id'];
        }

        $next = null;
        $candidate = $widget['next'] ?? null;
        if (is_array($candidate) && ! empty($candidate['id'])) {
            $id = (string) $candidate['id'];
            $allowed = $this->catalog->userMayEarn($user, $id, $this->entitlements);
            $basic = $this->catalog->accessLevel($id) === 'basic';
            if ($allowed && ($basic || $allLevels)) {
                $next = ['id' => $id];
            }
        }

        return [
            'earned' => count($earnedIds),
            'earned_ids' => $earnedIds,
            'recent' => $recent,
            'next' => $next,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(int $rangeLength): array
    {
        return [
            'recent_days' => self::RECENT_DAYS,
            'ready_days' => self::READY_DAYS,
            'attention_days' => self::ATTENTION_DAYS,
            'range_length' => $rangeLength,
            'min_recurrence' => self::MIN_RECURRENCE,
            'min_chart_active_days' => self::MIN_CHART_ACTIVE_DAYS,
            'comparison' => 'same_surah_same_ayah_range_same_model',
        ];
    }

    private function isMemorisationPractice(UserSession $session): bool
    {
        if ($this->evidence->isRevisionSession($session) || $this->isTestSession($session)) {
            return false;
        }
        $mode = strtolower(trim((string) $session->memorisation_mode));

        return ! in_array($mode, ['listen', 'listening', 'nazra'], true);
    }

    private function isTestSession(UserSession $session): bool
    {
        $goal = $this->sessionGoal($session);

        return in_array($goal, ['test', 'recite', 'ai', 'ai_check'], true);
    }

    private function sessionGoal(UserSession $session): string
    {
        $config = $this->config($session);

        return strtolower(trim((string) ($config['sessionGoal'] ?? $config['goal'] ?? '')));
    }

    /**
     * @return array<string, mixed>
     */
    private function config(UserSession $session): array
    {
        $meta = is_array($session->metadata) ? $session->metadata : [];
        $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];

        return array_merge($meta, $config);
    }

    /**
     * @return array{surah: int, from: int, to: int}
     */
    private function rangeOf(UserSession $session): array
    {
        $config = $this->config($session);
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
            return ['surah' => 0, 'from' => 0, 'to' => 0];
        }

        return ['surah' => $surah, 'from' => $start, 'to' => min($end, $limit)];
    }

    /**
     * @return list<string>
     */
    private function ayahKeys(UserSession $session): array
    {
        $range = $this->rangeOf($session);
        if ($range['surah'] < 1) {
            return [];
        }
        $keys = [];
        for ($ayah = $range['from']; $ayah <= $range['to']; $ayah++) {
            $keys[] = $range['surah'].':'.$ayah;
        }

        return $keys;
    }

    /**
     * @param  list<int>  $ayahs
     * @return list<array<string, mixed>>
     */
    private function collapse(int $surah, array $ayahs): array
    {
        $ranges = [];
        $start = null;
        $prev = null;
        foreach ($ayahs as $ayah) {
            if ($start === null) {
                $start = $prev = $ayah;

                continue;
            }
            if ($ayah === $prev + 1) {
                $prev = $ayah;

                continue;
            }
            $ranges[] = $this->passage($surah, $start, $prev);
            $start = $prev = $ayah;
        }
        if ($start !== null && $prev !== null) {
            $ranges[] = $this->passage($surah, $start, $prev);
        }

        return $ranges;
    }

    /**
     * @return array<string, mixed>
     */
    private function passage(int $surah, int $from, int $to): array
    {
        if ($to < $from) {
            $to = $from;
        }

        return [
            'surah_number' => $surah,
            'surah_name' => QuranMetadata::name($surah),
            'surah_name_ar' => QuranMetadata::arabicName($surah),
            'from' => $from,
            'to' => $to,
            'label' => QuranMetadata::passageLabel($surah, $from, $to),
        ];
    }

    private function revisionStatus(?Carbon $last, bool $recurring): string
    {
        if ($last === null) {
            return 'not_yet_revised';
        }
        $days = $last->copy()->startOfDay()->diffInDays(now()->startOfDay());
        if ($days <= self::RECENT_DAYS) {
            return 'recently_revised';
        }
        if ($recurring || $days >= self::ATTENTION_DAYS) {
            return 'needs_attention';
        }
        if ($days >= self::READY_DAYS) {
            return 'ready_to_revisit';
        }

        return 'recently_revised';
    }

    private function occurredAt(UserSession $session): ?Carbon
    {
        $at = $session->ended_at ?? $session->last_activity_at ?? $session->started_at;

        return $at instanceof Carbon ? $at : ($at ? Carbon::parse($at) : null);
    }

    private function inWindow(mixed $at, ?Carbon $from, ?Carbon $to): bool
    {
        if ($from === null || $to === null) {
            return true;
        }
        if ($at === null) {
            return false;
        }
        $moment = $at instanceof Carbon ? $at : Carbon::parse($at);

        return $moment->betweenIncluded($from, $to);
    }

    /**
     * @param  array<string, scalar>  $extra
     */
    private function href(User $user, string $goal, int $surah, int $from, int $to, array $extra = []): string
    {
        return $this->hrefById((int) $user->id, $goal, $surah, $from, $to, $extra);
    }

    /**
     * @param  array<string, scalar>  $extra
     */
    private function hrefById(int $userId, string $goal, int $surah, int $from, int $to, array $extra = []): string
    {
        unset($userId);
        $goal = in_array($goal, ['memorise', 'revise', 'test'], true) ? $goal : 'memorise';
        $query = [
            'goal' => $goal,
            'return' => 'dashboard',
            'return_tab' => 'progress',
        ];
        if ($surah > 0 && $from > 0) {
            $query['surah'] = $surah;
            $query['from'] = $from;
            $query['to'] = max($from, $to);
        } else {
            $query['setup'] = 1;
        }
        foreach ($extra as $key => $value) {
            if ($value === null || $value === '' || $value === 0) {
                continue;
            }
            $query[$key] = $value;
        }

        return route('memorisation').'?'.http_build_query($query);
    }

    /**
     * @return array{surah: int, from: int, to: int}
     */
    private function attemptRange(AiReciteAttempt $attempt): array
    {
        $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
        $surah = (int) ($range['surah'] ?? $range['surah_number'] ?? $attempt->assessment?->surah_number ?? 0);
        $from = (int) ($range['from'] ?? $range['start'] ?? $range['ayah_start'] ?? $attempt->assessment?->start_ayah ?? 0);
        $to = (int) ($range['to'] ?? $range['end'] ?? $range['ayah_end'] ?? $attempt->assessment?->end_ayah ?? $from);
        if ($to < $from) {
            $to = $from;
        }
        $limit = QuranMetadata::ayahCount($surah);
        if ($surah < 1 || $from < 1 || $limit === null) {
            return ['surah' => 0, 'from' => 0, 'to' => 0];
        }

        return ['surah' => $surah, 'from' => $from, 'to' => min($to, $limit)];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function attemptRow(AiReciteAttempt $attempt): ?array
    {
        if (! $this->isListedAttempt($attempt)) {
            return null;
        }
        $range = $this->attemptRange($attempt);
        if ($range['surah'] < 1) {
            return null;
        }
        $words = $this->storedWords($attempt);
        $counts = ['matched' => 0, 'close' => 0, 'skipped' => 0];
        $order = 0;
        foreach ($words as $word) {
            $state = $this->wordState($word);
            if ($state === 'matched') {
                $counts['matched']++;
            } elseif ($state === 'uncertain') {
                $counts['close']++;
            } elseif ($state === 'skipped') {
                $counts['skipped']++;
            }
            if (! empty($word['out_of_order']) || strtolower((string) ($word['status'] ?? '')) === 'out_of_order') {
                $order++;
            }
        }
        $failed = $this->isFailedAttempt($attempt);
        $scored = ! $failed && $attempt->accuracy_percent !== null && in_array((string) $attempt->band, ['strong', 'mixed', 'weak'], true);
        $expires = $attempt->audio_expires_at;
        $audioLive = (string) $attempt->audio_path !== '' && ($expires === null || $expires->isFuture());
        $duration = (int) ($attempt->audio_duration_ms ?: $attempt->duration_ms ?: 0);

        return array_merge($this->passage($range['surah'], $range['from'], $range['to']), [
            'id' => (int) $attempt->id,
            'at' => optional($attempt->created_at)?->toIso8601String(),
            'accuracy' => $scored ? (int) $attempt->accuracy_percent : null,
            'scored' => $scored,
            'failed' => $failed,
            'matched' => $counts['matched'],
            'close' => $counts['close'],
            'skipped' => $counts['skipped'],
            'order' => $order,
            'duration_ms' => $duration > 0 ? $duration : null,
            'has_audio' => $audioLive,
            'model_version' => $attempt->assessment?->model_version,
            'reference_text' => $this->referenceText($words, 0),
            'words' => $this->publicWords($words, 0),
            'href_retest' => $this->hrefById((int) $attempt->user_id, 'test', $range['surah'], $range['from'], $range['to'], [
                'prior_assessment' => (int) ($attempt->memorisation_assessment_id ?? 0),
            ]),
            'href_revise' => $this->hrefById((int) $attempt->user_id, 'revise', $range['surah'], $range['from'], $range['to'], []),
        ]);
    }

    private function isListedAttempt(AiReciteAttempt $attempt): bool
    {
        if ($this->isFailedAttempt($attempt)) {
            return true;
        }

        return $attempt->accuracy_percent !== null && in_array((string) $attempt->band, ['strong', 'mixed', 'weak'], true);
    }

    private function isFailedAttempt(AiReciteAttempt $attempt): bool
    {
        $status = (string) ($attempt->assessment?->status ?? '');
        if ($status === MemorisationAssessment::STATUS_FAILED) {
            return true;
        }

        return $attempt->accuracy_percent === null && $status === MemorisationAssessment::STATUS_FAILED;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function storedWords(AiReciteAttempt $attempt): array
    {
        $words = is_array($attempt->word_statuses) ? $attempt->word_statuses : [];

        return array_values(array_filter($words, 'is_array'));
    }

    /**
     * @param  array<string, mixed>  $word
     */
    private function wordState(array $word): string
    {
        $status = strtolower((string) ($word['status'] ?? $word['result_type'] ?? ''));
        if (in_array($status, ['correct', 'match', 'matched', 'green', 'ok'], true)) {
            return 'matched';
        }
        if (in_array($status, ['minor_mistake', 'close_match', 'partial', 'uncertain', 'amber', 'low_confidence'], true)) {
            return 'uncertain';
        }
        if (in_array($status, ['missing', 'omitted', 'skipped', 'deletion', 'black'], true)) {
            return 'skipped';
        }
        if (in_array($status, ['wrong', 'incorrect', 'substitution', 'red', 'out_of_order'], true)) {
            return 'mismatch';
        }

        return 'unassessed';
    }

    /**
     * @param  list<array<string, mixed>>  $words
     */
    private function referenceText(array $words, int $ayah): string
    {
        $tokens = [];
        foreach ($words as $word) {
            $wordAyah = (int) ($word['ayah_number'] ?? $word['ayah'] ?? 0);
            if ($ayah > 0 && $wordAyah > 0 && $wordAyah !== $ayah) {
                continue;
            }
            if ($this->wordState($word) === 'extra') {
                continue;
            }
            $text = trim((string) ($word['text'] ?? $word['expected'] ?? $word['expected_word'] ?? $word['target_word'] ?? ''));
            if ($text !== '') {
                $tokens[] = $text;
            }
        }

        return implode(' ', $tokens);
    }

    /**
     * @param  list<array<string, mixed>>  $words
     * @return list<array<string, mixed>>
     */
    private function publicWords(array $words, int $ayah): array
    {
        $rows = [];
        foreach ($words as $word) {
            $wordAyah = (int) ($word['ayah_number'] ?? $word['ayah'] ?? 0);
            if ($ayah > 0 && $wordAyah > 0 && $wordAyah !== $ayah) {
                continue;
            }
            $rows[] = [
                'text' => (string) ($word['text'] ?? $word['expected'] ?? $word['expected_word'] ?? ''),
                'expected' => (string) ($word['expected'] ?? $word['expected_word'] ?? $word['text'] ?? ''),
                'status' => (string) ($word['status'] ?? $word['result_type'] ?? ''),
                'ayah_number' => $wordAyah,
                'ayah_word_index' => $word['ayah_word_index'] ?? $word['word_index'] ?? $word['index'] ?? null,
                'out_of_order' => (bool) ($word['out_of_order'] ?? false),
                'confidence' => $word['confidence'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $words
     */
    private function firstIndex(array $words): ?int
    {
        foreach ($words as $word) {
            $index = $word['ayah_word_index'] ?? $word['word_index'] ?? null;
            if ($index !== null && $index !== '') {
                return (int) $index;
            }
        }

        return null;
    }
}
