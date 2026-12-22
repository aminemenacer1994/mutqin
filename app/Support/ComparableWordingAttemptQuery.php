<?php

namespace App\Support;

use App\Models\AiReciteAttempt;
use App\Models\User;
use App\Services\Learning\StudentCircleService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Eligible AI wording attempts for same-passage trends and before/after comparisons.
 * Groups share surah range, learning category, recitation condition, and scoring versions.
 */
final class ComparableWordingAttemptQuery
{
    public function __construct(
        private readonly StudentCircleService $circle,
    ) {}

    /**
     * Distinct eligible attempts in chronological order (created_at, id).
     *
     * @return Collection<int, AiReciteAttempt>
     */
    public function eligibleAttempts(User $student, ?Carbon $from, ?Carbon $to): Collection
    {
        $teacherIds = $this->teacherIdsForStudent($student);

        return ScoredAttemptIdentity::unique(
            $this->baseQuery($student, $from, $to)->get()
        )->filter(fn (AiReciteAttempt $attempt) => $this->attemptInScope($attempt, $teacherIds))
            ->sortBy(fn (AiReciteAttempt $attempt) => [
                $attempt->created_at?->getTimestamp() ?? 0,
                $attempt->id,
            ])->values();
    }

    /**
     * @return Builder<AiReciteAttempt>
     */
    public function baseQuery(User $student, ?Carbon $from, ?Carbon $to): Builder
    {
        return AiReciteAttempt::query()
            ->validWordingCheck()
            ->where('user_id', $student->id)
            ->when($from, fn ($query) => $query->where('created_at', '>=', $from))
            ->when($to, fn ($query) => $query->where('created_at', '<=', $to))
            ->with([
                'assignmentRecipient.assignment:id,teacher_id,hifz_category,activity,kind',
                'assessment:id,model_version,algorithm_version,practice_mode,status,overall_accuracy',
            ])
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * @return array{surah: int, from: int, to: int}
     */
    public static function attemptRange(AiReciteAttempt $attempt): array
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

    public static function groupKey(AiReciteAttempt $attempt): ?string
    {
        $range = self::attemptRange($attempt);
        if ($range['surah'] < 1 || $range['from'] < 1) {
            return null;
        }

        $assessment = $attempt->assessment;
        $model = trim((string) ($assessment?->model_version ?? 'legacy'));
        $algorithm = trim((string) ($assessment?->algorithm_version ?? ''));

        return implode('|', [
            $range['surah'],
            $range['from'],
            $range['to'],
            self::learningCategory($attempt),
            self::recitationCondition($attempt),
            $model,
            $algorithm,
        ]);
    }

    public static function learningCategory(AiReciteAttempt $attempt): string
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

    public static function recitationCondition(AiReciteAttempt $attempt): string
    {
        $mode = trim((string) ($attempt->assessment?->practice_mode ?? ''));
        if ($mode !== '') {
            return $mode;
        }

        return $attempt->peek_used ? 'reading' : 'memorising';
    }

    /**
     * @return Collection<int, int>
     */
    private function teacherIdsForStudent(User $student): Collection
    {
        return collect($this->circle->present($student)['teachers'] ?? [])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values();
    }

    /**
     * @param  Collection<int, int>  $teacherIds
     */
    public function attemptInScope(AiReciteAttempt $attempt, Collection $teacherIds): bool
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
}