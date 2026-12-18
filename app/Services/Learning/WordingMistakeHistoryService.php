<?php

namespace App\Services\Learning;

use App\Enums\TeacherNoteKind;
use App\Models\AiReciteAttempt;
use App\Models\TeacherNote;
use App\Models\TeacherRecitationFeedbackSegment;
use App\Models\TeacherRecitationReview;
use App\Models\User;
use App\Services\Teacher\TeacherAssignmentMessageAudioService;
use App\Services\Teacher\TeacherRecitationFeedbackSegmentAudioService;
use App\Support\RecitationAlignmentStatus;
use App\Support\ScoredAttemptIdentity;
use Illuminate\Support\Collection;

/**
 * Reuses stored wording-match assessments. Nothing here calls an AI API,
 * and uncertain or Tajweed flags are never treated as confirmed mistakes.
 */
final class WordingMistakeHistoryService
{
    public function __construct(
        private readonly TeacherAssignmentMessageAudioService $audio,
        private readonly TeacherRecitationFeedbackSegmentAudioService $segmentAudio,
    ) {}

    /**
     * @return array{
     *     recurring: array<string, true>,
     *     corrected: list<array{ayah: int, word_index: int}>,
     *     repeated_ayahs: list<int>
     * }
     */
    public function forAttempt(AiReciteAttempt $attempt): array
    {
        $empty = ['recurring' => [], 'corrected' => [], 'repeated_ayahs' => []];
        $attempt->loadMissing([
            'assessment:id,model_version,algorithm_version,practice_mode,status',
            'assignmentRecipient.assignment:id,hifz_category,activity,kind',
        ]);
        if (! $this->isReliableAttempt($attempt)) {
            return $empty;
        }

        $currentWords = $this->positionedWords($attempt);
        if ($currentWords === []) {
            return $empty;
        }

        $previous = $this->comparablePreviousAttempts($attempt);
        if ($previous->isEmpty()) {
            return $empty;
        }

        $previousFlags = [];
        foreach ($previous as $row) {
            foreach ($this->positionedWords($row) as $key => $word) {
                if ($this->isReliableMistake($word['state'])) {
                    $previousFlags[$key] = true;
                }
            }
        }

        $recurring = [];
        $corrected = [];
        $repeatedAyahs = [];
        foreach ($currentWords as $key => $word) {
            $seenBefore = isset($previousFlags[$key]);
            if ($seenBefore && $this->isReliableMistake($word['state'])) {
                $recurring[$key] = true;
                $repeatedAyahs[$word['ayah']] = $word['ayah'];
            }
            if ($seenBefore && $word['state'] === RecitationAlignmentStatus::MATCHED) {
                $corrected[] = [
                    'ayah' => $word['ayah'],
                    'word_index' => $word['word_index'],
                ];
            }
        }

        sort($repeatedAyahs);

        return [
            'recurring' => $recurring,
            'corrected' => $corrected,
            'repeated_ayahs' => array_values($repeatedAyahs),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $mistakes
     * @return list<array<string, mixed>>
     */
    public function annotateMistakes(AiReciteAttempt $attempt, array $mistakes): array
    {
        $history = $this->forAttempt($attempt);
        $surah = $this->attemptRange($attempt)['surah'];
        foreach ($mistakes as $index => $mistake) {
            $ayah = (int) ($mistake['ayah'] ?? 0);
            $wordIndex = $mistake['word_index'] ?? $mistake['wordIndex'] ?? null;
            if ($ayah < 1 || $wordIndex === null || $wordIndex === '') {
                continue;
            }
            $key = $this->positionKey($surah, $ayah, (int) $wordIndex);
            if (isset($history['recurring'][$key])) {
                $mistakes[$index]['previous_recitation'] = true;
            }
        }

        return $mistakes;
    }

    /**
     * @param  list<array<string, mixed>>  $words
     * @return list<array<string, mixed>>
     */
    public function annotateWords(AiReciteAttempt $attempt, array $words): array
    {
        $history = $this->forAttempt($attempt);
        $surah = $this->attemptRange($attempt)['surah'];
        foreach ($words as $index => $word) {
            $ayah = (int) ($word['ayah'] ?? $word['ayah_number'] ?? 0);
            $wordIndex = $word['word_index'] ?? $word['ayah_word_index'] ?? null;
            if ($ayah < 1 || $wordIndex === null || $wordIndex === '') {
                continue;
            }
            $state = RecitationAlignmentStatus::classify($word);
            if (! $this->isReliableMistake($state)) {
                continue;
            }
            $key = $this->positionKey($surah, $ayah, (int) $wordIndex);
            if (isset($history['recurring'][$key])) {
                $words[$index]['previous_recitation'] = true;
            }
        }

        return $words;
    }

    /**
     * Previous teacher feedback for the same student and overlapping passage.
     *
     * @return array<string, mixed>|null
     */
    public function previousPassageFeedback(
        User $student,
        int $surah,
        int $ayahStart,
        int $ayahEnd,
        ?int $teacherId = null,
        ?int $excludeAttemptId = null,
    ): ?array {
        if ($surah < 1 || $ayahStart < 1) {
            return null;
        }
        $ayahEnd = max($ayahStart, $ayahEnd);

        $notes = TeacherNote::query()
            ->where('student_id', $student->id)
            ->where('kind', TeacherNoteKind::Feedback->value)
            ->when($teacherId, fn ($query) => $query->where('teacher_id', $teacherId))
            ->with(['assignment:id,teacher_id,surah_number,ayah_start,ayah_end', 'teacher:id,name'])
            ->latest('id')
            ->limit(40)
            ->get();

        foreach ($notes as $note) {
            if (! $note instanceof TeacherNote) {
                continue;
            }
            if ($this->noteBelongsToAttempt($note, $excludeAttemptId)) {
                continue;
            }
            if (! $this->noteOverlapsPassage($note, $surah, $ayahStart, $ayahEnd)) {
                continue;
            }
            $presented = $this->presentNote($note);
            if ($presented !== null) {
                return $presented;
            }
        }

        $segment = $this->previousSegmentFeedback($student, $surah, $ayahStart, $ayahEnd, $teacherId, $excludeAttemptId);
        if ($segment !== null) {
            return $segment;
        }

        return $this->previousReviewFeedback($student, $surah, $ayahStart, $ayahEnd, $teacherId, $excludeAttemptId);
    }

    /**
     * @return list<int>
     */
    public function repeatedMistakeAyahs(AiReciteAttempt $attempt): array
    {
        return $this->forAttempt($attempt)['repeated_ayahs'];
    }

    public function positionKey(int $surah, int $ayah, int $wordIndex): string
    {
        return $surah.':'.$ayah.':'.$wordIndex;
    }

    /**
     * @return Collection<int, AiReciteAttempt>
     */
    private function comparablePreviousAttempts(AiReciteAttempt $attempt): Collection
    {
        $range = $this->attemptRange($attempt);
        $rows = AiReciteAttempt::query()
            ->validWordingCheck()
            ->where('user_id', $attempt->user_id)
            ->where('id', '!=', $attempt->id)
            ->when($attempt->created_at, fn ($query) => $query->where('created_at', '<=', $attempt->created_at))
            ->with(['assessment:id,model_version,algorithm_version,practice_mode,status', 'assignmentRecipient.assignment:id,hifz_category,activity,kind'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(40)
            ->get();

        return ScoredAttemptIdentity::unique($rows)
            ->filter(function (AiReciteAttempt $row) use ($attempt, $range) {
                if ((int) $row->id === (int) $attempt->id) {
                    return false;
                }
                if ($row->created_at && $attempt->created_at && $row->created_at->gt($attempt->created_at)) {
                    return false;
                }
                if ($row->created_at && $attempt->created_at && $row->created_at->eq($attempt->created_at) && (int) $row->id > (int) $attempt->id) {
                    return false;
                }

                return $this->isComparable($attempt, $row, $range);
            })
            ->values();
    }

    /**
     * @param  array{surah: int, from: int, to: int}  $range
     */
    private function isComparable(AiReciteAttempt $current, AiReciteAttempt $previous, array $range): bool
    {
        if (! $this->isReliableAttempt($previous)) {
            return false;
        }
        $other = $this->attemptRange($previous);
        if ($other['surah'] !== $range['surah'] || $range['surah'] < 1) {
            return false;
        }
        if ($other['to'] < $range['from'] || $other['from'] > $range['to']) {
            return false;
        }
        if ($this->recitationCondition($current) !== $this->recitationCondition($previous)) {
            return false;
        }

        $currentAlgo = $this->algorithmKey($current);
        $previousAlgo = $this->algorithmKey($previous);
        if ($currentAlgo !== '' && $previousAlgo !== '' && $currentAlgo !== $previousAlgo) {
            return false;
        }

        return true;
    }

    private function isReliableAttempt(AiReciteAttempt $attempt): bool
    {
        if ($attempt->accuracy_percent === null || ! in_array((string) $attempt->band, ['strong', 'mixed', 'weak'], true)) {
            return false;
        }
        $statuses = is_array($attempt->word_statuses) ? $attempt->word_statuses : [];
        if ($statuses === []) {
            return false;
        }
        $counts = RecitationAlignmentStatus::countStatuses($statuses);

        return (int) ($counts['evaluated'] ?? 0) > 0;
    }

    /**
     * @return array<string, array{ayah: int, word_index: int, state: string}>
     */
    private function positionedWords(AiReciteAttempt $attempt): array
    {
        $range = $this->attemptRange($attempt);
        $words = [];
        foreach (is_array($attempt->word_statuses) ? $attempt->word_statuses : [] as $word) {
            if (! is_array($word)) {
                continue;
            }
            $ayah = (int) ($word['ayah_number'] ?? $word['ayah'] ?? 0);
            $index = $this->wordIndex($word);
            if ($ayah < 1 || $index === null) {
                continue;
            }
            $words[$this->positionKey($range['surah'], $ayah, $index)] = [
                'ayah' => $ayah,
                'word_index' => $index,
                'state' => RecitationAlignmentStatus::classify($word),
            ];
        }

        return $words;
    }

    /**
     * @param  array<string, mixed>  $word
     */
    private function wordIndex(array $word): ?int
    {
        foreach (['ayah_word_index', 'ayahWordIndex', 'word_index', 'wordIndex'] as $key) {
            if (! array_key_exists($key, $word) || $word[$key] === null || $word[$key] === '') {
                continue;
            }
            if (! is_numeric($word[$key])) {
                continue;
            }
            $index = (int) $word[$key];
            if ($index >= 0 && $index <= 80) {
                return $index;
            }
        }

        return RecitationAlignmentStatus::expectedIndex($word);
    }

    private function isReliableMistake(string $state): bool
    {
        return in_array($state, [
            RecitationAlignmentStatus::MISMATCH,
            RecitationAlignmentStatus::SKIPPED,
        ], true);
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

    private function recitationCondition(AiReciteAttempt $attempt): string
    {
        $mode = trim((string) ($attempt->assessment?->practice_mode ?? ''));
        if ($mode !== '') {
            return $mode;
        }

        return $attempt->peek_used ? 'reading' : 'memorising';
    }

    private function algorithmKey(AiReciteAttempt $attempt): string
    {
        $assessment = $attempt->assessment;
        if ($assessment === null) {
            return '';
        }
        $model = trim((string) ($assessment->model_version ?? ''));
        $algorithm = trim((string) ($assessment->algorithm_version ?? ''));
        if ($model === '' && $algorithm === '') {
            return '';
        }

        return $model.'|'.$algorithm;
    }

    private function noteOverlapsPassage(TeacherNote $note, int $surah, int $ayahStart, int $ayahEnd): bool
    {
        $noteSurah = (int) ($note->surah_number ?: $note->assignment?->surah_number ?: 0);
        $noteStart = (int) ($note->ayah_start ?: $note->assignment?->ayah_start ?: 0);
        $noteEnd = (int) ($note->ayah_end ?: $note->assignment?->ayah_end ?: $noteStart);
        if ($noteSurah !== $surah || $noteStart < 1) {
            return false;
        }
        $noteEnd = max($noteStart, $noteEnd);

        return $noteEnd >= $ayahStart && $noteStart <= $ayahEnd;
    }

    private function noteBelongsToAttempt(TeacherNote $note, ?int $excludeAttemptId): bool
    {
        if ($excludeAttemptId === null) {
            return false;
        }
        $review = TeacherRecitationReview::query()
            ->where('feedback_note_id', $note->id)
            ->first(['ai_recite_attempt_id']);

        return $review !== null && (int) $review->ai_recite_attempt_id === $excludeAttemptId;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentNote(TeacherNote $note): ?array
    {
        $body = trim((string) $note->body);
        $audio = $this->audio->payload($note);
        $hasAudio = (bool) ($audio['available'] ?? false);
        if ($body === '' && ! $hasAudio) {
            return null;
        }

        return [
            'note_id' => (int) $note->id,
            'teacher_id' => (int) $note->teacher_id,
            'teacher_name' => $note->teacher?->name,
            'body' => $body !== '' ? $body : null,
            'audio' => $hasAudio ? $audio : null,
            'created_at' => $note->created_at?->toIso8601String(),
            'surah_number' => $note->surah_number ? (int) $note->surah_number : ($note->assignment?->surah_number ? (int) $note->assignment->surah_number : null),
            'ayah_start' => $note->ayah_start ? (int) $note->ayah_start : ($note->assignment?->ayah_start ? (int) $note->assignment->ayah_start : null),
            'ayah_end' => $note->ayah_end ? (int) $note->ayah_end : ($note->assignment?->ayah_end ? (int) $note->assignment->ayah_end : null),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function previousSegmentFeedback(
        User $student,
        int $surah,
        int $ayahStart,
        int $ayahEnd,
        ?int $teacherId,
        ?int $excludeAttemptId,
    ): ?array {
        $attemptIds = $this->passageAttemptIds($student, $surah, $ayahStart, $ayahEnd, $excludeAttemptId);
        if ($attemptIds === []) {
            return null;
        }

        $segment = TeacherRecitationFeedbackSegment::query()
            ->where('student_id', $student->id)
            ->whereIn('ai_recite_attempt_id', $attemptIds)
            ->when($teacherId, fn ($query) => $query->where('teacher_id', $teacherId))
            ->orderByDesc('id')
            ->first();
        if (! $segment instanceof TeacherRecitationFeedbackSegment) {
            return null;
        }
        $body = trim((string) $segment->body);
        $audio = $this->segmentAudio->payload($segment);
        $hasAudio = (bool) ($audio['available'] ?? false);
        if ($body === '' && ! $hasAudio) {
            return null;
        }

        return [
            'note_id' => null,
            'teacher_id' => (int) $segment->teacher_id,
            'teacher_name' => null,
            'body' => $body !== '' ? $body : null,
            'audio' => $hasAudio ? $audio : null,
            'created_at' => $segment->created_at?->toIso8601String(),
            'surah_number' => $surah,
            'ayah_start' => $ayahStart,
            'ayah_end' => $ayahEnd,
            'segment' => true,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function previousReviewFeedback(
        User $student,
        int $surah,
        int $ayahStart,
        int $ayahEnd,
        ?int $teacherId,
        ?int $excludeAttemptId,
    ): ?array {
        $attemptIds = $this->passageAttemptIds($student, $surah, $ayahStart, $ayahEnd, $excludeAttemptId);
        if ($attemptIds === []) {
            return null;
        }

        $review = TeacherRecitationReview::query()
            ->whereIn('ai_recite_attempt_id', $attemptIds)
            ->when($teacherId, fn ($query) => $query->where('teacher_id', $teacherId))
            ->whereNotNull('feedback_note_id')
            ->with('feedbackNote.teacher:id,name')
            ->latest('id')
            ->first();
        $note = $review?->feedbackNote;
        if (! $note instanceof TeacherNote) {
            return null;
        }

        return $this->presentNote($note);
    }

    /**
     * @return list<int>
     */
    private function passageAttemptIds(User $student, int $surah, int $ayahStart, int $ayahEnd, ?int $excludeAttemptId): array
    {
        return AiReciteAttempt::query()
            ->where('user_id', $student->id)
            ->when($excludeAttemptId, fn ($query) => $query->where('id', '!=', $excludeAttemptId))
            ->latest('id')
            ->limit(40)
            ->get(['id', 'ayah_range'])
            ->filter(function (AiReciteAttempt $attempt) use ($surah, $ayahStart, $ayahEnd) {
                $range = $this->attemptRange($attempt);

                return $range['surah'] === $surah
                    && $range['to'] >= $ayahStart
                    && $range['from'] <= $ayahEnd;
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }
}
