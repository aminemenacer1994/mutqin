<?php

namespace App\Services\Teacher\AssignmentSuggestions;

use App\Enums\AssignmentSuggestionIntent;
use App\Support\AssignmentSuggestionPreferenceKeys;
use App\Support\QuranMetadata;
use Illuminate\Support\Carbon;

/**
 * Deterministic next-assignment rules.
 *
 * Teacher assessment and star rating outrank wording-match, confidence, and
 * weak-spot counts. Missing or conflicting evidence does not advance the
 * student. The next surah comes from the learning plan, or from
 * QuranMetadata::nextSurah — never from surah number + 1.
 *
 * This class only returns a suggestion array. It does not write assignments.
 */
final class RuleBasedAssignmentSuggestionEngine implements AssignmentSuggestionEngine
{
    private const ACTIVITIES = ['nazra', 'hifz', 'tajweed', 'revision'];

    private const CATEGORIES = ['sabaq', 'sabqi', 'manzil'];

    private const RATINGS = ['needs_work', 'sound', 'strong'];

    public function suggest(array $signals): ?array
    {
        if (empty($signals['approved'])) {
            return null;
        }

        $assessment = is_array($signals['assessment'] ?? null) ? $signals['assessment'] : [];
        if (empty($assessment['complete'])) {
            return null;
        }

        $assignment = is_array($signals['assignment'] ?? null) ? $signals['assignment'] : [];
        $surah = (int) ($assignment['surah_number'] ?? 0);
        $start = (int) ($assignment['ayah_start'] ?? 0);
        $end = (int) ($assignment['ayah_end'] ?? 0);
        if (! $this->validRange($surah, $start, $end)) {
            return null;
        }

        $verdict = $this->teacherVerdict($assessment);
        if ($verdict === 'incomplete') {
            return null;
        }

        if ($verdict === 'weak') {
            return $this->repair($signals, $assignment, $surah, $start, $end);
        }

        $confirmed = $this->weakAyahs($signals, $start, $end, confirmedOnly: true);
        if ($confirmed !== []) {
            return $this->targeted($signals, $assignment, $surah, $confirmed, 'teacher_confirmed_weak_ayahs');
        }

        if ($verdict === 'cautious' || $this->conflicts($signals)) {
            $code = $verdict === 'cautious' ? 'cautious_teacher_rating' : 'conflicting_signals';

            return $this->consolidation($signals, $assignment, $surah, $start, $end, $code);
        }

        $count = (int) QuranMetadata::ayahCount($surah);
        $coversSurah = $start === 1 && $end === $count;
        if ($coversSurah
            && ! $this->isRevision($assignment)
            && empty($signals['prior_full_surah_revision'])
            && $this->shouldOfferFullSurahRevision($signals, $verdict)) {
            return $this->fullSurah($signals, $assignment, $surah, $count);
        }

        return $this->progression($signals, $assignment, $surah, $start, $end);
    }

    /**
     * @param  array<string, mixed>  $assessment
     */
    private function teacherVerdict(array $assessment): string
    {
        $ratings = [];
        foreach (['memorisation', 'tajweed', 'pronunciation', 'fluency'] as $area) {
            $rating = $assessment[$area] ?? null;
            if (is_string($rating) && in_array($rating, self::RATINGS, true)) {
                $ratings[$area] = $rating;
            }
        }

        $stars = $this->stars($assessment);
        if ($ratings === [] && $stars === null) {
            return 'incomplete';
        }

        foreach ($ratings as $rating) {
            if ($rating === 'needs_work') {
                return 'weak';
            }
        }

        if ($stars !== null && $stars <= 2) {
            return 'weak';
        }

        $memorisation = $ratings['memorisation'] ?? null;
        if ($memorisation === 'strong') {
            return 'ready';
        }
        if ($memorisation === 'sound') {
            return $stars === 3 ? 'cautious' : 'ready';
        }
        if ($stars !== null && $stars >= 4) {
            return 'ready';
        }
        if ($stars === 3) {
            return 'cautious';
        }

        return 'incomplete';
    }

    /**
     * @param  array<string, mixed>  $assessment
     */
    private function stars(array $assessment): ?int
    {
        if (! isset($assessment['stars']) || ! is_numeric($assessment['stars'])) {
            return null;
        }
        $stars = (int) $assessment['stars'];

        return $stars >= 1 && $stars <= 5 ? $stars : null;
    }

    /**
     * @param  array<string, mixed>  $signals
     */
    private function conflicts(array $signals): bool
    {
        $match = $signals['word_match_percent'] ?? null;
        if (is_numeric($match) && (int) $match < 60) {
            return true;
        }
        if (($signals['confidence'] ?? null) === 'low') {
            return true;
        }

        return ($signals['wants_revision'] ?? null) === true;
    }

    /**
     * @param  array<string, mixed>  $signals
     * @param  array<string, mixed>  $assignment
     */
    private function repair(array $signals, array $assignment, int $surah, int $start, int $end): ?array
    {
        $weak = $this->weakAyahs($signals, $start, $end, confirmedOnly: false);
        if ($weak !== []) {
            return $this->targeted($signals, $assignment, $surah, $weak, 'teacher_assessment_needs_work');
        }

        $activity = $this->repairActivity($signals, $assignment);

        return $this->consolidation($signals, $assignment, $surah, $start, $end, 'teacher_assessment_needs_work', $activity);
    }

    /**
     * @param  array<string, mixed>  $signals
     * @param  array<string, mixed>  $assignment
     */
    private function repairActivity(array $signals, array $assignment): string
    {
        $assessment = is_array($signals['assessment'] ?? null) ? $signals['assessment'] : [];
        if (($assessment['tajweed'] ?? null) === 'needs_work' && ($assessment['memorisation'] ?? null) !== 'needs_work') {
            return 'tajweed';
        }

        return $this->activity($assignment, 'hifz');
    }

    /**
     * @param  array<string, mixed>  $signals
     * @return list<int>
     */
    private function weakAyahs(array $signals, int $start, int $end, bool $confirmedOnly): array
    {
        $rows = is_array($signals['weak_ayahs'] ?? null) ? $signals['weak_ayahs'] : [];
        $ayahs = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $confirmed = (bool) ($row['teacher_confirmed'] ?? false);
            if ($confirmedOnly && ! $confirmed) {
                continue;
            }
            $ayah = (int) ($row['ayah'] ?? 0);
            if ($ayah < $start || $ayah > $end) {
                continue;
            }
            $ayahs[$ayah] = $ayah;
        }
        $ayahs = array_values($ayahs);
        sort($ayahs);

        return $ayahs;
    }

    /**
     * @param  array<string, mixed>  $signals
     * @param  array<string, mixed>  $assignment
     * @param  list<int>  $ayahs
     */
    private function targeted(array $signals, array $assignment, int $surah, array $ayahs, string $code): ?array
    {
        if ($ayahs === []) {
            return null;
        }
        $min = $ayahs[0];
        $max = $ayahs[array_key_last($ayahs)];
        if (($max - $min + 1) > 8) {
            $max = $min;
        }

        $label = QuranMetadata::passageLabel($surah, $min, $max);
        $reason = $code === 'teacher_confirmed_weak_ayahs'
            ? 'Teacher-confirmed weak ayahs in '.$label.' come before a new portion.'
            : 'Teacher assessment needs more work on '.$label.', ahead of the automatic wording check.';

        return $this->proposal(
            $signals,
            AssignmentSuggestionIntent::TargetedRevision->value,
            $surah,
            $min,
            $max,
            'revision',
            'sabqi',
            $this->kind($assignment),
            $this->repetitions($signals, AssignmentSuggestionIntent::TargetedRevision->value),
            null,
            $reason,
            $code,
            null,
        );
    }

    /**
     * @param  array<string, mixed>  $signals
     * @param  array<string, mixed>  $assignment
     */
    private function consolidation(
        array $signals,
        array $assignment,
        int $surah,
        int $start,
        int $end,
        string $code,
        ?string $activity = null,
    ): ?array {
        $activity ??= $this->activity($assignment, 'hifz');
        $label = QuranMetadata::passageLabel($surah, $start, $end);
        $reason = match ($code) {
            'conflicting_signals' => 'Teacher review and the other signals disagree for '.$label.'. Repeat it before moving on.',
            'cautious_teacher_rating' => 'The teacher rating for '.$label.' is not strong enough to move on yet.',
            default => 'Teacher assessment asks to stay on '.$label.' before a new portion.',
        };

        return $this->proposal(
            $signals,
            AssignmentSuggestionIntent::Consolidation->value,
            $surah,
            $start,
            $end,
            $activity,
            $this->category($assignment, 'sabaq'),
            $this->kind($assignment),
            $this->repetitions($signals, AssignmentSuggestionIntent::Consolidation->value),
            null,
            $reason,
            $code,
            null,
        );
    }

    /**
     * @param  array<string, mixed>  $signals
     * @param  array<string, mixed>  $assignment
     */
    private function fullSurah(array $signals, array $assignment, int $surah, int $count): ?array
    {
        $name = QuranMetadata::name($surah) ?? 'this surah';

        return $this->proposal(
            $signals,
            AssignmentSuggestionIntent::FullSurahRevision->value,
            $surah,
            1,
            $count,
            'revision',
            'manzil',
            $this->kind($assignment),
            $this->repetitions($signals, AssignmentSuggestionIntent::FullSurahRevision->value),
            null,
            'Teacher review of the whole of '.$name.' was successful. Revise the full surah before starting another.',
            'full_surah_completed',
            null,
        );
    }

    /**
     * @param  array<string, mixed>  $signals
     * @param  array<string, mixed>  $assignment
     */
    private function progression(array $signals, array $assignment, int $surah, int $start, int $end): ?array
    {
        $prefs = $this->prefs($signals);
        $progression = (string) ($prefs[AssignmentSuggestionPreferenceKeys::SURAH_PROGRESSION] ?? 'learning_plan');
        $planned = $progression !== 'quran_path'
            ? $this->plannedNext($signals, $surah, $start, $end)
            : null;
        if ($planned !== null) {
            return $planned;
        }

        $span = $this->span($signals, $end - $start + 1);
        $count = (int) QuranMetadata::ayahCount($surah);
        if ($end < $count) {
            $nextStart = $end + 1;
            $nextEnd = min($count, $nextStart + $span - 1);
            $label = QuranMetadata::passageLabel($surah, $nextStart, $nextEnd);

            return $this->proposal(
                $signals,
                AssignmentSuggestionIntent::Progression->value,
                $surah,
                $nextStart,
                $nextEnd,
                $this->forwardActivity($assignment),
                'sabaq',
                $this->kind($assignment),
                $this->repetitions($signals, AssignmentSuggestionIntent::Progression->value),
                null,
                'Teacher review supports continuing with '.$label.' in the same surah.',
                'continue_surah',
                'same_surah',
            );
        }

        $next = QuranMetadata::nextSurah($surah);
        if ($next === null) {
            return null;
        }
        $nextSurah = (int) $next['id'];
        $nextCount = (int) $next['ayah_count'];
        $nextEnd = min($nextCount, $span);
        if ($nextEnd < 1) {
            return null;
        }
        $from = QuranMetadata::name($surah) ?? 'the completed surah';
        $to = $next['name'];

        return $this->proposal(
            $signals,
            AssignmentSuggestionIntent::Progression->value,
            $nextSurah,
            1,
            $nextEnd,
            $this->forwardActivity($assignment),
            'sabaq',
            $this->kind($assignment),
            $this->repetitions($signals, AssignmentSuggestionIntent::Progression->value),
            null,
            'Teacher review of '.$from.' was successful. The next surah on this path is '.$to.'.',
            'next_surah_on_path',
            'quran_path',
        );
    }

    /**
     * @param  array<string, mixed>  $signals
     */
    private function plannedNext(array $signals, int $surah, int $start, int $end): ?array
    {
        $plan = is_array($signals['plan'] ?? null) ? $signals['plan'] : [];
        $item = is_array($plan['next_item'] ?? null) ? $plan['next_item'] : null;
        if ($item === null) {
            return null;
        }

        $nextSurah = (int) ($item['surah_number'] ?? 0);
        $nextStart = (int) ($item['ayah_start'] ?? 0);
        $nextEnd = (int) ($item['ayah_end'] ?? 0);
        if (! $this->validRange($nextSurah, $nextStart, $nextEnd)) {
            return null;
        }
        if ($nextSurah === $surah && $nextStart === $start && $nextEnd === $end) {
            return null;
        }

        $count = (int) QuranMetadata::ayahCount($nextSurah);
        $activity = $this->activity($item, 'hifz');
        $category = $this->category($item, 'sabaq');
        $full = $nextStart === 1 && $nextEnd === $count && ($activity === 'revision' || in_array($category, ['sabqi', 'manzil'], true));
        $revision = $activity === 'revision' || in_array($category, ['sabqi', 'manzil'], true);
        $intent = $full
            ? AssignmentSuggestionIntent::FullSurahRevision->value
            : ($revision ? AssignmentSuggestionIntent::TargetedRevision->value : AssignmentSuggestionIntent::Progression->value);
        $repetitions = isset($item['repetition_target']) && (int) $item['repetition_target'] > 0
            ? min(20, (int) $item['repetition_target'])
            : $this->repetitions($signals, $intent);
        $label = QuranMetadata::passageLabel($nextSurah, $nextStart, $nextEnd);

        return $this->proposal(
            $signals,
            $intent,
            $nextSurah,
            $nextStart,
            $nextEnd,
            $full ? 'revision' : $activity,
            $full ? 'manzil' : $category,
            $this->kind($item),
            $repetitions,
            $this->date($item['due_on'] ?? null),
            'The learning plan sets '.$label.' as the next lesson.',
            'learning_plan',
            'learning_plan',
        );
    }

    /**
     * @param  array<string, mixed>  $signals
     * @return array<string, mixed>|null
     */
    private function proposal(
        array $signals,
        string $intent,
        int $surah,
        int $start,
        int $end,
        string $activity,
        string $category,
        string $kind,
        int $repetitions,
        ?string $preferredDue,
        string $reason,
        string $code,
        ?string $surahSource,
    ): ?array {
        if (! $this->validRange($surah, $start, $end)) {
            return null;
        }
        if (! in_array($intent, AssignmentSuggestionIntent::values(), true)) {
            return null;
        }
        if (! in_array($activity, self::ACTIVITIES, true)) {
            $activity = 'hifz';
        }
        if (! in_array($category, self::CATEGORIES, true)) {
            $category = 'sabaq';
        }

        $assessment = is_array($signals['assessment'] ?? null) ? $signals['assessment'] : [];
        $assignment = is_array($signals['assignment'] ?? null) ? $signals['assignment'] : [];

        return [
            'intent' => $intent,
            'surah_number' => $surah,
            'ayah_start' => $start,
            'ayah_end' => $end,
            'activity' => $activity,
            'hifz_category' => $category,
            'kind' => in_array($kind, ['practice', 'ai_recite'], true) ? $kind : 'practice',
            'repetition_target' => max(1, min(20, $repetitions)),
            'suggested_due_on' => $this->dueOn($signals, $preferredDue),
            'reason' => mb_substr($reason, 0, 500),
            'evidence' => [
                'engine' => 'rules',
                'code' => $code,
                'creates_assignment' => false,
                'teacher_memorisation' => $assessment['memorisation'] ?? null,
                'teacher_tajweed' => $assessment['tajweed'] ?? null,
                'stars' => $this->stars($assessment),
                'word_match_percent' => is_numeric($signals['word_match_percent'] ?? null) ? (int) $signals['word_match_percent'] : null,
                'confidence' => $signals['confidence'] ?? null,
                'previous_repetitions' => isset($assignment['repetition_target']) ? (int) $assignment['repetition_target'] : null,
                'previous_surah' => (int) ($assignment['surah_number'] ?? 0),
                'previous_ayah_start' => (int) ($assignment['ayah_start'] ?? 0),
                'previous_ayah_end' => (int) ($assignment['ayah_end'] ?? 0),
                'next_surah_source' => $surahSource,
                'teacher_priority' => $code === 'teacher_assessment_needs_work' || $code === 'teacher_confirmed_weak_ayahs',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $signals
     */
    private function dueOn(array $signals, ?string $preferredDue): ?string
    {
        $today = $this->date($signals['today'] ?? null) ?? Carbon::today()->toDateString();
        if ($preferredDue !== null && $preferredDue >= $today) {
            return $preferredDue;
        }

        $schedule = is_array($signals['schedule'] ?? null) ? $signals['schedule'] : [];
        $lesson = $this->date($schedule['next_lesson_on'] ?? null);
        if ($lesson !== null && $lesson >= $today) {
            return $lesson;
        }

        $plan = is_array($signals['plan'] ?? null) ? $signals['plan'] : [];
        $cadence = $plan['cadence'] ?? null;
        $base = $this->date($signals['completed_on'] ?? null) ?? $today;
        if ($cadence === 'weekly') {
            return Carbon::parse($base)->addDays(7)->toDateString();
        }
        if ($cadence === 'monthly') {
            return Carbon::parse($base)->addDays(30)->toDateString();
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $signals
     */
    private function span(array $signals, int $completedSpan): int
    {
        $pace = is_array($signals['pace'] ?? null) ? $signals['pace'] : [];
        $typical = isset($pace['typical_span']) ? (int) $pace['typical_span'] : 0;
        $span = $typical >= 1 && $typical <= 20 ? $typical : max(1, $completedSpan);
        $span = max(1, min(10, $span));
        $prefs = $this->prefs($signals);
        $learningPace = (string) ($prefs[AssignmentSuggestionPreferenceKeys::LEARNING_PACE] ?? 'steady');
        if ($learningPace === 'slow') {
            $span = max(1, intdiv($span, 2));
        } elseif ($learningPace === 'fast') {
            $span = min(10, $span + 1);
        }
        $rate = $pace['on_time_rate'] ?? null;
        if ($this->adaptsToPerformance($signals)
            && is_numeric($rate)
            && (float) $rate < 0.5) {
            $span = max(1, intdiv($span, 2));
        }

        return $span;
    }

    /**
     * @param  array<string, mixed>  $signals
     */
    private function repetitions(array $signals, string $intent): int
    {
        $assignment = is_array($signals['assignment'] ?? null) ? $signals['assignment'] : [];
        $previous = (int) ($assignment['repetition_target'] ?? 0);
        $prefs = $this->prefs($signals);
        $preferred = $this->preferredRepetitions($prefs, $intent);
        $fromAssignment = $previous >= 1;
        if ($fromAssignment) {
            $base = min(20, $previous);
        } elseif ($preferred !== null) {
            $base = $preferred;
        } else {
            $base = 1;
        }

        if ($intent === AssignmentSuggestionIntent::Consolidation->value) {
            return min(10, $base + 1);
        }
        if ($intent === AssignmentSuggestionIntent::TargetedRevision->value) {
            return min(10, max($preferred ?? 3, $base));
        }
        if ($intent === AssignmentSuggestionIntent::FullSurahRevision->value) {
            return min(10, $preferred ?? $base);
        }

        if ($fromAssignment) {
            return $base;
        }

        if (! $this->adaptsToPerformance($signals)) {
            return $preferred ?? $base;
        }

        $assessment = is_array($signals['assessment'] ?? null) ? $signals['assessment'] : [];
        $match = $signals['word_match_percent'] ?? null;
        $strong = ($assessment['memorisation'] ?? null) === 'strong'
            && $this->stars($assessment) === 5
            && is_numeric($match)
            && (int) $match >= 90
            && ($signals['confidence'] ?? null) !== 'low';
        if ($strong && $base > 1) {
            return $base - 1;
        }

        return $preferred ?? $base;
    }

    /**
     * @param  array<string, mixed>  $assignment
     */
    private function isRevision(array $assignment): bool
    {
        return $this->activity($assignment, '') === 'revision'
            || in_array($this->category($assignment, ''), ['sabqi', 'manzil'], true);
    }

    /**
     * @param  array<string, mixed>  $assignment
     */
    private function forwardActivity(array $assignment): string
    {
        $activity = $this->activity($assignment, 'hifz');

        return in_array($activity, ['nazra', 'hifz', 'tajweed'], true) ? $activity : 'hifz';
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function activity(array $source, string $fallback): string
    {
        $activity = $source['activity'] ?? null;

        return is_string($activity) && in_array($activity, self::ACTIVITIES, true) ? $activity : $fallback;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function category(array $source, string $fallback): string
    {
        $category = $source['hifz_category'] ?? null;

        return is_string($category) && in_array($category, self::CATEGORIES, true) ? $category : $fallback;
    }

    /**
     * @param  array<string, mixed>  $source
     */
    private function kind(array $source): string
    {
        $kind = $source['kind'] ?? 'practice';

        return is_string($kind) && in_array($kind, ['practice', 'ai_recite'], true) ? $kind : 'practice';
    }

    private function validRange(int $surah, int $start, int $end): bool
    {
        $count = QuranMetadata::ayahCount($surah);

        return $count !== null && $start >= 1 && $end >= $start && $end <= $count;
    }

    /**
     * @param  array<string, mixed>  $signals
     * @return array<string, mixed>
     */
    private function prefs(array $signals): array
    {
        $prefs = $signals['suggestion_preferences'] ?? null;

        return is_array($prefs) ? $prefs : [];
    }

    private function adaptsToPerformance(array $signals): bool
    {
        $prefs = $this->prefs($signals);
        $flag = $prefs[AssignmentSuggestionPreferenceKeys::ADAPT_TO_PERFORMANCE] ?? true;

        return $flag !== false;
    }

    private function preferredRepetitions(array $prefs, string $intent): ?int
    {
        if (in_array($intent, [
            AssignmentSuggestionIntent::TargetedRevision->value,
            AssignmentSuggestionIntent::FullSurahRevision->value,
        ], true)) {
            $value = $prefs[AssignmentSuggestionPreferenceKeys::REVISION_REPETITIONS] ?? null;

            return is_numeric($value) ? (int) $value : null;
        }

        $value = $prefs[AssignmentSuggestionPreferenceKeys::MEMORISATION_REPETITIONS] ?? null;

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @param  array<string, mixed>  $signals
     */
    private function shouldOfferFullSurahRevision(array $signals, string $verdict): bool
    {
        $prefs = $this->prefs($signals);
        $frequency = (string) ($prefs[AssignmentSuggestionPreferenceKeys::REVISION_FREQUENCY] ?? 'normal');
        if ($frequency === 'high') {
            return true;
        }
        if ($frequency === 'low') {
            return $verdict === 'ready' && ! $this->conflicts($signals);
        }

        return true;
    }

    private function date(mixed $value): ?string
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        try {
            $parsed = Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }

        return $parsed === $value ? $parsed : null;
    }
}
