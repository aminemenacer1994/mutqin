<?php

namespace App\Services\Memorisation;

use App\Models\AiReciteAttempt;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationAttemptComparison;
use App\Models\MemorisationPracticePlan;
use App\Models\MemorisationWeakSpot;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Billing\EntitlementService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

class MemorisationHistoryQueryService
{
    /**
     * @return array<string, mixed>
     */
    public function attemptDetail(User $user, MemorisationAssessment $assessment): array
    {
        $this->assertOwned($user, (int) $assessment->user_id);
        $assessment->load(['wordResults', 'practicePlan', 'asFollowUpComparisons', 'followUpComparisons']);

        return [
            'assessment' => app(RecitationAssessmentService::class)->transformAssessment($assessment),
            'word_results' => $assessment->wordResults->map(fn ($word) => [
                'id' => $word->id,
                'surah_number' => $word->surah_number,
                'ayah_number' => $word->ayah_number,
                'word_index' => $word->word_index,
                'verse_key' => $word->verse_key,
                'expected_position' => $word->expected_position,
                'detected_token' => $word->detected_token,
                'result_type' => $word->result_type,
                'confidence' => $word->confidence,
                'retry_count' => $word->retry_count,
                'first_result_type' => $word->first_result_type,
                'final_result_type' => $word->final_result_type,
                'out_of_order' => $word->out_of_order,
                'first_detected_at' => optional($word->first_detected_at)?->toIso8601String(),
                'final_detected_at' => optional($word->final_detected_at)?->toIso8601String(),
            ])->values()->all(),
            'practice_plan' => $assessment->practicePlan
                ? app(RecitationAssessmentService::class)->transformPlan($assessment->practicePlan)
                : null,
            'comparisons' => $assessment->asFollowUpComparisons
                ->concat($assessment->followUpComparisons)
                ->unique('id')
                ->values()
                ->map(fn ($comparison) => $this->transformComparison($comparison))
                ->all(),
        ];
    }

    /**
     * @param  array{surah_number?: int|null, from?: string|null, to?: string|null}  $filters
     */
    public function attemptHistory(User $user, int $perPage = 20, array $filters = []): LengthAwarePaginator
    {
        $query = MemorisationAssessment::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $surah = (int) ($filters['surah_number'] ?? 0);
        if ($surah >= 1 && $surah <= 114) {
            $query->where('surah_number', $surah);
        }

        $from = $this->historyDate($filters['from'] ?? null);
        if ($from !== null) {
            $query->where('created_at', '>=', $from->copy()->startOfDay());
        }

        $to = $this->historyDate($filters['to'] ?? null);
        if ($to !== null) {
            $query->where('created_at', '<=', $to->copy()->endOfDay());
        }

        $paginator = $query->paginate(max(1, min(100, $perPage)));
        $assessmentIds = $paginator->getCollection()->pluck('id')->filter()->values();
        $attemptIds = $assessmentIds->isEmpty()
            ? collect()
            : AiReciteAttempt::query()
                ->where('user_id', $user->id)
                ->whereIn('memorisation_assessment_id', $assessmentIds)
                ->orderByDesc('id')
                ->get(['id', 'memorisation_assessment_id'])
                ->unique('memorisation_assessment_id')
                ->pluck('id', 'memorisation_assessment_id');

        return $paginator->through(function (MemorisationAssessment $assessment) use ($attemptIds) {
            $attemptId = $attemptIds[$assessment->id] ?? null;

            return [
                'id' => $assessment->id,
                'attempt_id' => $attemptId !== null ? (int) $attemptId : null,
                'surah_number' => $assessment->surah_number,
                'surah_name' => $assessment->surah_name,
                'start_ayah' => $assessment->start_ayah,
                'end_ayah' => $assessment->end_ayah,
                'status' => $assessment->status,
                'match_result' => $assessment->match_result,
                'accuracy' => $assessment->overall_accuracy,
                'practice_mode' => $assessment->practice_mode,
                'model_version' => $assessment->model_version,
                'algorithm_version' => $assessment->algorithm_version,
                'user_session_id' => $assessment->user_session_id,
                'started_at' => optional($assessment->started_at)?->toIso8601String(),
                'completed_at' => optional($assessment->completed_at)?->toIso8601String(),
                'created_at' => optional($assessment->created_at)?->toIso8601String(),
            ];
        });
    }

    public function sessionAttemptHistory(User $user, int $perPage = 20): LengthAwarePaginator
    {
        return UserSession::query()
            ->where('user_id', $user->id)
            ->withCount([
                'assessments as assessment_count' => fn ($q) => $q->where('user_id', $user->id),
            ])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(max(1, min(100, $perPage)));
    }

    public function weakSpotHistory(User $user, int $perPage = 30, ?string $status = null): LengthAwarePaginator
    {
        $query = MemorisationWeakSpot::query()
            ->where('user_id', $user->id)
            ->orderByDesc('last_identified_at')
            ->orderByDesc('id');

        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        return $query->withCount('occurrences')
            ->paginate(max(1, min(100, $perPage)))
            ->through(fn (MemorisationWeakSpot $spot) => app(\App\Services\Teacher\RecitationDifficultyService::class)
                ->present($spot, includeHistory: false));
    }

    public function recommendationHistory(User $user, int $perPage = 20): LengthAwarePaginator
    {
        return MemorisationPracticePlan::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(max(1, min(100, $perPage)))
            ->through(fn (MemorisationPracticePlan $plan) => app(RecitationAssessmentService::class)->transformPlan($plan));
    }

    /**
     * @return array<string, mixed>
     */
    public function comparisonDetail(User $user, MemorisationAttemptComparison $comparison): array
    {
        $this->assertOwned($user, (int) $comparison->user_id);

        return $this->transformComparison($comparison->load(['previousAssessment', 'followUpAssessment', 'practicePlan']));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function comparisonForPair(User $user, int $previousId, int $followUpId): ?array
    {
        $comparison = MemorisationAttemptComparison::query()
            ->where('user_id', $user->id)
            ->where('previous_assessment_id', $previousId)
            ->where('follow_up_assessment_id', $followUpId)
            ->first();

        return $comparison ? $this->transformComparison($comparison) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function dashboardSummary(User $user): array
    {
        $assessmentBase = MemorisationAssessment::query()->where('user_id', $user->id);
        $completed = (clone $assessmentBase)->where('status', MemorisationAssessment::STATUS_COMPLETED)->count();
        $failed = (clone $assessmentBase)->where('status', MemorisationAssessment::STATUS_FAILED)->count();
        $avgAccuracy = (clone $assessmentBase)
            ->validScored()
            ->avg('overall_accuracy');

        $activeWeak = MemorisationWeakSpot::query()
            ->where('user_id', $user->id)
            ->where('status', MemorisationWeakSpot::STATUS_ACTIVE)
            ->count();
        $improvingWeak = MemorisationWeakSpot::query()
            ->where('user_id', $user->id)
            ->where('status', MemorisationWeakSpot::STATUS_IMPROVING)
            ->count();

        $plans = MemorisationPracticePlan::query()->where('user_id', $user->id);
        $acceptedPlans = (clone $plans)->whereNotNull('accepted_at')->count();
        $completedPlans = (clone $plans)->where('status', MemorisationPracticePlan::STATUS_COMPLETED)->count();
        $dismissedPlans = (clone $plans)->whereNotNull('dismissed_at')->count();

        $recentComparisons = MemorisationAttemptComparison::query()
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get()
            ->map(fn ($c) => $this->transformComparison($c))
            ->values()
            ->all();

        $entitlements = app(EntitlementService::class);
        $weakUnlocked = $entitlements->can($user, 'weak_ayahs');
        $comparisonsUnlocked = $entitlements->can($user, 'analytics.advanced');

        $topWeakAyahs = $weakUnlocked
            ? MemorisationWeakSpot::query()
                ->where('user_id', $user->id)
                ->where('status', MemorisationWeakSpot::STATUS_ACTIVE)
                ->orderByDesc('affected_attempt_count')
                ->orderByDesc('last_identified_at')
                ->limit(8)
                ->get(['id', 'spot_type', 'surah_number', 'ayah_number', 'word_index', 'severity', 'affected_attempt_count', 'trend'])
            : collect();

        return [
            'attempts' => [
                'completed' => $completed,
                'failed' => $failed,
                'average_accuracy' => $avgAccuracy !== null ? round((float) $avgAccuracy, 1) : null,
            ],
            'weak_spots' => [
                'mode' => $weakUnlocked ? 'open' : 'locked',
                'active' => $weakUnlocked ? $activeWeak : 0,
                'improving' => $weakUnlocked ? $improvingWeak : 0,
                'top' => $topWeakAyahs,
            ],
            'recommendations' => [
                'accepted' => $acceptedPlans,
                'completed' => $completedPlans,
                'dismissed' => $dismissedPlans,
                'follow_through_rate' => $acceptedPlans > 0
                    ? round(($completedPlans / $acceptedPlans) * 100, 1)
                    : null,
            ],
            'recent_comparisons' => $comparisonsUnlocked ? $recentComparisons : [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function transformComparison(MemorisationAttemptComparison $comparison): array
    {
        return [
            'id' => $comparison->id,
            'previous_assessment_id' => $comparison->previous_assessment_id,
            'follow_up_assessment_id' => $comparison->follow_up_assessment_id,
            'practice_plan_id' => $comparison->practice_plan_id,
            'accuracy_delta' => $comparison->accuracy_delta,
            'improved_count' => $comparison->improved_count,
            'unchanged_count' => $comparison->unchanged_count,
            'new_weak_count' => $comparison->new_weak_count,
            'improved_items' => $comparison->improved_items ?? [],
            'unchanged_items' => $comparison->unchanged_items ?? [],
            'new_weak_items' => $comparison->new_weak_items ?? [],
            'summary_key' => $comparison->summary_key,
            'summary' => $comparison->summary,
            'metrics' => $comparison->metrics,
            'created_at' => optional($comparison->created_at)?->toIso8601String(),
        ];
    }

    private function assertOwned(User $user, int $ownerId): void
    {
        if ((int) $user->id !== $ownerId) {
            abort(404);
        }
    }

    private function historyDate(mixed $value): ?Carbon
    {
        $value = trim((string) $value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $date = Carbon::createFromFormat('!Y-m-d', $value);
        } catch (\Throwable) {
            return null;
        }

        return $date instanceof Carbon && $date->format('Y-m-d') === $value ? $date : null;
    }
}
