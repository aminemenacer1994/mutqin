<?php

namespace App\Services\Learning;

use App\Enums\AssignmentStatus;
use App\Models\AiReciteAttempt;
use App\Models\TeacherRecitationAssessment;
use App\Models\User;
use App\Support\QuranMetadata;
use App\Support\RecitationAlignmentStatus;
use App\Support\ScoredAttemptIdentity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Before-and-after recitation comparisons for the teacher Progress tab.
 * Wording-match only — not Tajweed or teacher pronunciation grades.
 */
final class StudentRecitationImprovementService
{
    private const MAX_PASSAGES = 8;

    public function __construct(
        private readonly StudentCircleService $circle,
        private readonly AiReciteAttemptAudioService $audio,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(User $student, ?Carbon $from, ?Carbon $to): array
    {
        $teacherIds = collect($this->circle->present($student)['teachers'] ?? [])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values();

        $attempts = ScoredAttemptIdentity::unique(
            AiReciteAttempt::query()
                ->validWordingCheck()
                ->where('user_id', $student->id)
                ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
                ->when($to, fn ($query) => $query->where('created_at', '<=', $to))
                ->with([
                    'assignmentRecipient.assignment:id,teacher_id,hifz_category,activity,kind',
                    'assessment:id,model_version,algorithm_version,practice_mode,status,overall_accuracy',
                ])
                ->orderBy('created_at')
                ->orderBy('id')
                ->get()
        )->filter(fn (AiReciteAttempt $attempt) => $this->attemptInScope($attempt, $teacherIds))
            ->sortBy(fn (AiReciteAttempt $attempt) => [
                $attempt->created_at?->getTimestamp() ?? 0,
                $attempt->id,
            ])->values();

        if ($attempts->isEmpty()) {
            return [
                'source' => 'ai_word_match',
                'is_tajweed' => false,
                'passages' => [],
            ];
        }

        $reviewedAttemptIds = $this->teacherReviewedAttemptIds($attempts);

        $groups = [];
        foreach ($attempts as $attempt) {
            $range = $this->attemptRange($attempt);
            if ($range['surah'] < 1 || $range['from'] < 1) {
                continue;
            }
            $key = $this->comparableGroupKey($attempt, $range);
            $groups[$key] ??= [
                'surah_number' => $range['surah'],
                'ayah_start' => $range['from'],
                'ayah_end' => $range['to'],
                'label' => QuranMetadata::name($range['surah']).' · '.$range['from'].($range['to'] !== $range['from'] ? '–'.$range['to'] : ''),
                'learning_category' => $this->learningCategory($attempt),
                'condition' => $this->recitationCondition($attempt),
                'attempts' => [],
            ];
            $groups[$key]['attempts'][] = $attempt;
        }

        $passages = [];
        foreach ($groups as $key => $group) {
            $rows = $group['attempts'];
            if ($rows === []) {
                continue;
            }
            $baseline = $rows[0];
            $latest = $rows[count($rows) - 1];
            $status = count($rows) < 2 ? 'awaiting_another' : 'comparable';
            $passages[] = $this->passagePayload(
                $key,
                $group,
                $baseline,
                $latest,
                count($rows),
                $status,
                $reviewedAttemptIds,
            );
        }

        usort($passages, function (array $a, array $b) {
            $rank = ['comparable' => 0, 'recordings_only' => 1, 'awaiting_another' => 2];
            $byStatus = ($rank[$a['status'] ?? ''] ?? 3) <=> ($rank[$b['status'] ?? ''] ?? 3);
            if ($byStatus !== 0) {
                return $byStatus;
            }
            $aAt = strtotime((string) ($a['latest_at'] ?? $a['baseline_at'] ?? '')) ?: 0;
            $bAt = strtotime((string) ($b['latest_at'] ?? $b['baseline_at'] ?? '')) ?: 0;

            return $bAt <=> $aAt;
        });

        return [
            'source' => 'ai_word_match',
            'is_tajweed' => false,
            'passages' => array_slice($passages, 0, self::MAX_PASSAGES),
        ];
    }

    /**
     * @param  list<AiReciteAttempt>  $rows
     */
    private function passagePayload(
        string $key,
        array $group,
        AiReciteAttempt $baseline,
        AiReciteAttempt $latest,
        int $attemptCount,
        string $status,
        Collection $reviewedAttemptIds,
    ): array {
        $alignment = ($status === 'awaiting_another' || (int) $baseline->id === (int) $latest->id)
            ? $this->emptyWording()
            : $this->wordingComparison($baseline, $latest);
        $recordingsOnly = $status === 'comparable'
            && $alignment['comparison'] === 'unavailable'
            && ($this->audio->hasPlayableAudio($baseline) || $this->audio->hasPlayableAudio($latest));

        if ($recordingsOnly) {
            $status = 'recordings_only';
        }

        return [
            'key' => $key,
            'label' => $group['label'],
            'surah_number' => (int) $group['surah_number'],
            'ayah_start' => (int) $group['ayah_start'],
            'ayah_end' => (int) $group['ayah_end'],
            'learning_category' => $group['learning_category'],
            'condition' => $group['condition'] ?? 'memorising',
            'status' => $status,
            'attempt_count' => $attemptCount,
            'baseline_at' => $baseline->created_at?->toIso8601String(),
            'latest_at' => $latest->created_at?->toIso8601String(),
            'baseline' => $this->recordingSide($baseline, $reviewedAttemptIds),
            'latest' => $status === 'awaiting_another' ? null : $this->recordingSide($latest, $reviewedAttemptIds),
            'wording' => $alignment,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function recordingSide(AiReciteAttempt $attempt, Collection $reviewedAttemptIds): array
    {
        $recipient = $attempt->assignmentRecipient;
        $recipientStatus = $recipient?->status instanceof AssignmentStatus
            ? $recipient->status->value
            : ($recipient?->status ? (string) $recipient->status : null);

        return [
            'attempt_id' => (int) $attempt->id,
            'at' => $attempt->created_at?->toIso8601String(),
            'audio' => $this->audio->payload($attempt),
            'review_state' => $this->reviewState($attempt, $reviewedAttemptIds),
            'teacher_reviewed' => $this->reviewState($attempt, $reviewedAttemptIds) === 'reviewed',
            'recipient_status' => $recipientStatus,
            'peek_used' => (bool) $attempt->peek_used,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyWording(): array
    {
        return [
            'comparison' => 'unavailable',
            'baseline_mistakes' => null,
            'latest_mistakes' => null,
            'delta' => null,
            'corrected' => [],
            'recurring' => [],
            'new' => [],
        ];
    }

    private function wordingComparison(AiReciteAttempt $baseline, AiReciteAttempt $latest): array
    {
        $baselineReliable = $this->hasReliableAlignment($baseline);
        $latestReliable = $this->hasReliableAlignment($latest);
        $baselineMistakes = $this->wordingMistakeCount($baseline);
        $latestMistakes = $this->wordingMistakeCount($latest);

        if (! $baselineReliable && ! $latestReliable && $baselineMistakes === null && $latestMistakes === null) {
            return $this->emptyWording();
        }

        $baselineMap = $baselineReliable && $this->flaggedWordsArePositioned($baseline)
            ? $this->flaggedWordMap($baseline)
            : null;
        $latestMap = $latestReliable && $this->flaggedWordsArePositioned($latest)
            ? $this->flaggedWordMap($latest)
            : null;
        $positional = is_array($baselineMap) && is_array($latestMap);

        $corrected = [];
        $recurring = [];
        $new = [];
        if ($positional) {
            foreach ($baselineMap as $wordKey => $item) {
                if (! isset($latestMap[$wordKey])) {
                    $corrected[] = $item;
                } else {
                    $recurring[] = $item;
                }
            }
            foreach ($latestMap as $wordKey => $item) {
                if (! isset($baselineMap[$wordKey])) {
                    $new[] = $item;
                }
            }
        }

        $comparison = $positional ? 'full' : 'counts_only';
        $delta = ($baselineMistakes !== null && $latestMistakes !== null)
            ? $latestMistakes - $baselineMistakes
            : null;

        return [
            'comparison' => $comparison,
            'baseline_mistakes' => $baselineMistakes,
            'latest_mistakes' => $latestMistakes,
            'delta' => $delta,
            'corrected' => array_slice($corrected, 0, 12),
            'recurring' => array_slice($recurring, 0, 12),
            'new' => array_slice($new, 0, 12),
        ];
    }

    /**
     * @param  Collection<int, AiReciteAttempt>  $attempts
     * @return Collection<int, int>
     */
    private function teacherReviewedAttemptIds(Collection $attempts): Collection
    {
        $ids = $attempts->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ids === []) {
            return collect();
        }

        $fromAssessments = TeacherRecitationAssessment::query()
            ->whereIn('ai_recite_attempt_id', $ids)
            ->pluck('ai_recite_attempt_id');

        $fromApprovals = $attempts
            ->filter(function (AiReciteAttempt $attempt) {
                $recipient = $attempt->assignmentRecipient;
                if ($recipient === null) {
                    return false;
                }
                $status = $recipient->status instanceof AssignmentStatus
                    ? $recipient->status->value
                    : (string) $recipient->status;

                return $status === AssignmentStatus::Completed->value;
            })
            ->pluck('id');

        return $fromAssessments->merge($fromApprovals)->map(fn ($id) => (int) $id)->unique()->values();
    }

    /**
     * @param  Collection<int, int>  $teacherIds
     */
    private function attemptInScope(AiReciteAttempt $attempt, Collection $teacherIds): bool
    {
        $recipient = $attempt->assignmentRecipient;
        if ($recipient === null) {
            return true;
        }
        $teacherId = (int) ($recipient->assignment?->teacher_id ?? 0);
        if ($teacherId <= 0 || $teacherIds->isEmpty()) {
            return true;
        }

        return $teacherIds->contains($teacherId);
    }

    /**
     * @param  Collection<int, int>  $reviewedAttemptIds
     */
    private function reviewState(AiReciteAttempt $attempt, Collection $reviewedAttemptIds): string
    {
        if ($reviewedAttemptIds->contains((int) $attempt->id)) {
            return 'reviewed';
        }
        $recipient = $attempt->assignmentRecipient;
        $status = $recipient?->status instanceof AssignmentStatus
            ? $recipient->status->value
            : ($recipient?->status ? (string) $recipient->status : '');
        if ($status === AssignmentStatus::AwaitingConfirmation->value) {
            return 'submitted';
        }

        return 'unreviewed';
    }

    /**
     * @return array{surah: int, from: int, to: int}
     */
    private function attemptRange(AiReciteAttempt $attempt): array
    {
        $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
        $surah = (int) ($range['surah'] ?? $range['surah_number'] ?? 0);
        $from = (int) ($range['from'] ?? $range['start'] ?? $range['ayah_start'] ?? 0);
        $to = (int) ($range['to'] ?? $range['end'] ?? $range['ayah_end'] ?? $from);

        return [
            'surah' => $surah,
            'from' => $from,
            'to' => max($from, $to),
        ];
    }

    /**
     * @param  array{surah: int, from: int, to: int}  $range
     */
    private function comparableGroupKey(AiReciteAttempt $attempt, array $range): string
    {
        $assessment = $attempt->assessment;
        $model = trim((string) ($assessment?->model_version ?? 'legacy'));
        $algorithm = trim((string) ($assessment?->algorithm_version ?? ''));

        return implode('|', [
            $range['surah'],
            $range['from'],
            $range['to'],
            $this->learningCategory($attempt),
            $this->recitationCondition($attempt),
            $model,
            $algorithm,
        ]);
    }

    private function learningCategory(AiReciteAttempt $attempt): string
    {
        $assignment = $attempt->assignmentRecipient?->assignment;
        if ($assignment && filled($assignment->hifz_category)) {
            return (string) $assignment->hifz_category;
        }

        $snapshot = is_array($attempt->plan_snapshot) ? $attempt->plan_snapshot : [];
        if (filled($snapshot['hifz_category'] ?? null)) {
            return (string) $snapshot['hifz_category'];
        }

        $activity = (string) ($assignment?->activity ?? $snapshot['activity'] ?? '');
        if ($activity !== '') {
            return $activity;
        }

        return 'practice';
    }

    private function recitationCondition(AiReciteAttempt $attempt): string
    {
        $mode = trim((string) ($attempt->assessment?->practice_mode ?? ''));
        if ($mode !== '') {
            return $mode;
        }

        return $attempt->peek_used ? 'reading' : 'memorising';
    }

    private function hasReliableAlignment(AiReciteAttempt $attempt): bool
    {
        $statuses = is_array($attempt->word_statuses) ? $attempt->word_statuses : [];
        if ($statuses === []) {
            return false;
        }
        $counts = RecitationAlignmentStatus::countStatuses($statuses);

        return (int) ($counts['evaluated'] ?? 0) > 0;
    }

    private function wordingMistakeCount(AiReciteAttempt $attempt): ?int
    {
        $statuses = is_array($attempt->word_statuses) ? $attempt->word_statuses : null;
        if ($statuses === null) {
            return null;
        }

        return RecitationAlignmentStatus::flaggedCount($statuses);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function flaggedWordsArePositioned(AiReciteAttempt $attempt): bool
    {
        foreach (is_array($attempt->word_statuses) ? $attempt->word_statuses : [] as $word) {
            if (! is_array($word)) {
                continue;
            }
            if (! RecitationAlignmentStatus::isFlagged(RecitationAlignmentStatus::classify($word))) {
                continue;
            }
            if ($this->wordPositionKey($word) === null) {
                return false;
            }
        }

        return true;
    }

    private function flaggedWordMap(AiReciteAttempt $attempt): array
    {
        $map = [];
        foreach (is_array($attempt->word_statuses) ? $attempt->word_statuses : [] as $word) {
            if (! is_array($word)) {
                continue;
            }
            if (! RecitationAlignmentStatus::isFlagged(RecitationAlignmentStatus::classify($word))) {
                continue;
            }
            $key = $this->wordPositionKey($word);
            if ($key === null) {
                continue;
            }
            $map[$key] = [
                'ayah' => (int) explode(':', $key, 2)[0],
                'word_index' => (int) explode(':', $key, 2)[1],
                'expected' => RecitationAlignmentStatus::expectedText($word) ?: null,
                'detected' => RecitationAlignmentStatus::detectedText($word) ?: null,
            ];
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>  $word
     */
    private function wordPositionKey(array $word): ?string
    {
        $ayah = (int) ($word['ayah_number'] ?? $word['ayah'] ?? 0);
        $index = isset($word['ayah_word_index'])
            ? (int) $word['ayah_word_index']
            : (isset($word['word_index']) ? (int) $word['word_index'] : -1);
        if ($ayah < 1 || $index < 0) {
            return null;
        }

        return $ayah.':'.$index;
    }
}