<?php

namespace App\Services\Parent;

use App\Enums\TeacherNoteKind;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherNote;
use App\Models\TeacherRecitationReview;
use App\Models\User;
use App\Services\Teacher\TeacherAssignmentMessageAudioService;
use App\Support\QuranMetadata;
use Illuminate\Support\Collection;

/**
 * Published teacher feedback visible to authorised guardians — never private notes
 * or non-feedback message kinds.
 */
class ParentGuardianFeedbackPresenter
{
    public function __construct(
        private readonly TeacherAssignmentMessageAudioService $audio,
        private readonly ParentGuardianFeedbackAcknowledgementService $acknowledgements,
    ) {}

    /**
     * @param  list<int>  $studentIds
     * @return Collection<int, array<string, mixed>>
     */
    public function recentForStudents(array $studentIds, int $limit = 8, ?User $parent = null): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        $notes = TeacherNote::query()
            ->whereIn('student_id', $studentIds)
            ->where('kind', TeacherNoteKind::Feedback->value)
            ->whereNull('parent_user_id')
            ->where(function ($query) {
                $query->where(function ($inner) {
                    $inner->whereNotNull('body')->where('body', '!=', '');
                })->orWhereNotNull('audio_path');
            })
            ->with([
                'teacher:id,name',
                'student:id,name',
                'assignment:id,activity,surah_number,ayah_start,ayah_end,teacher_id',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max($limit, 8) * 2)
            ->get();

        if ($notes->isEmpty()) {
            return collect();
        }

        $recipientIndex = $this->recipientIndex($notes);
        $noteIds = $notes->pluck('id')->map(fn ($id) => (int) $id)->all();
        $attemptByNote = $this->attemptIdsByFeedbackNote($noteIds);
        $seenAtByNote = $parent instanceof User
            ? $this->acknowledgements->acknowledgedAtByNoteForParent((int) $parent->id, $noteIds)
            : [];

        return $notes
            ->map(fn (TeacherNote $note) => $this->present($note, $recipientIndex, $attemptByNote, $seenAtByNote))
            ->filter(fn (array $row) => ($row['excerpt'] !== '' || ($row['audio']['available'] ?? false)) && $row['child_name'] !== null)
            ->take($limit)
            ->values();
    }

    /**
     * @param  array<string, int>  $recipientIndex
     * @param  array<int, int>  $attemptByNote
     * @param  array<int, string>  $seenAtByNote
     * @return array<string, mixed>
     */
    private function present(TeacherNote $note, array $recipientIndex, array $attemptByNote, array $seenAtByNote = []): array
    {
        $body = trim((string) $note->body);
        $assignment = $note->assignment;
        $assignmentId = $note->teacher_assignment_id ? (int) $note->teacher_assignment_id : null;
        $recipientId = $assignmentId !== null
            ? ($recipientIndex[$this->recipientKey((int) $note->student_id, $assignmentId)] ?? null)
            : null;
        $noteId = (int) $note->id;
        $attemptId = $attemptByNote[$noteId] ?? null;

        $surah = $assignment
            ? (int) $assignment->surah_number
            : (int) ($note->surah_number ?? 0);
        $ayahStart = $assignment
            ? (int) $assignment->ayah_start
            : (int) ($note->ayah_start ?? 0);
        $ayahEnd = $assignment
            ? (int) ($assignment->ayah_end ?: $assignment->ayah_start)
            : (int) ($note->ayah_end ?: $note->ayah_start ?: 0);

        $seenAt = $seenAtByNote[$noteId] ?? null;
        $guardianTracksSeen = $seenAtByNote !== [];
        $unread = $guardianTracksSeen ? $seenAt === null : $note->read_at === null;

        return [
            'id' => $noteId,
            'child_id' => (int) $note->student_id,
            'child_name' => $note->student?->name,
            'teacher_id' => (int) $note->teacher_id,
            'teacher_name' => $note->teacher?->name,
            'teacher_assignment_id' => $assignmentId,
            'recipient_id' => $recipientId,
            'attempt_id' => $attemptId,
            'activity' => $assignment?->activity,
            'surah_name' => $surah > 0 ? QuranMetadata::name($surah) : null,
            'ayah_start' => $ayahStart > 0 ? $ayahStart : null,
            'ayah_end' => $ayahEnd > 0 ? $ayahEnd : null,
            'excerpt' => $body !== '' ? mb_substr($body, 0, 180) : '',
            'audio' => $this->audio->payload($note),
            'seen' => $seenAt !== null,
            'seen_at' => $seenAt,
            'unread' => $unread,
            'can_mark_seen' => $guardianTracksSeen,
            'at' => $note->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, TeacherNote>  $notes
     * @return array<string, int>
     */
    private function recipientIndex(Collection $notes): array
    {
        $assignmentIds = $notes
            ->pluck('teacher_assignment_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $studentIds = $notes->pluck('student_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        if ($assignmentIds === [] || $studentIds === []) {
            return [];
        }

        $index = [];
        TeacherAssignmentRecipient::query()
            ->whereIn('teacher_assignment_id', $assignmentIds)
            ->whereIn('student_id', $studentIds)
            ->get(['id', 'student_id', 'teacher_assignment_id'])
            ->each(function (TeacherAssignmentRecipient $recipient) use (&$index) {
                $index[$this->recipientKey((int) $recipient->student_id, (int) $recipient->teacher_assignment_id)] = (int) $recipient->id;
            });

        return $index;
    }

    private function recipientKey(int $studentId, int $assignmentId): string
    {
        return $studentId.':'.$assignmentId;
    }

    /**
     * @param  list<int>  $noteIds
     * @return array<int, int>
     */
    private function attemptIdsByFeedbackNote(array $noteIds): array
    {
        if ($noteIds === []) {
            return [];
        }

        $map = [];
        TeacherRecitationReview::query()
            ->whereIn('feedback_note_id', $noteIds)
            ->get(['feedback_note_id', 'ai_recite_attempt_id'])
            ->each(function (TeacherRecitationReview $review) use (&$map) {
                if ($review->feedback_note_id === null || $review->ai_recite_attempt_id === null) {
                    return;
                }
                $map[(int) $review->feedback_note_id] = (int) $review->ai_recite_attempt_id;
            });

        return $map;
    }
}
