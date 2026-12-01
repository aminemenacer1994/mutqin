<?php

namespace App\Services\Parent;

use App\Enums\ParentGuardianPermission;
use App\Enums\TeacherNoteKind;
use App\Models\ParentGuardianFeedbackAcknowledgement;
use App\Models\TeacherNote;
use App\Models\User;
use App\Services\Learning\LearningTaskNotifier;
use App\Services\Organisations\StudentAccessAuthorizer;

/**
 * Optional guardian “mark as seen” on published teacher feedback. Does not imply
 * agreement, assignment completion, or assessment approval.
 */
final class ParentGuardianFeedbackAcknowledgementService
{
    public function __construct(
        private readonly ParentAccessAuthorizer $access,
        private readonly LearningTaskNotifier $notices,
        private readonly StudentAccessAuthorizer $teacherAccess,
    ) {}

    /**
     * @return array{seen: bool, seen_at: ?string, read_only: true}
     */
    public function acknowledge(User $parent, User $student, TeacherNote $note): array
    {
        $this->assertEligible($parent, $student, $note);

        $row = ParentGuardianFeedbackAcknowledgement::query()
            ->where('parent_user_id', $parent->id)
            ->where('teacher_note_id', $note->id)
            ->first();

        $firstAck = $row === null || $row->acknowledged_at === null;
        if ($row === null) {
            $row = new ParentGuardianFeedbackAcknowledgement;
            $row->forceFill([
                'parent_user_id' => $parent->id,
                'teacher_note_id' => $note->id,
            ]);
        }
        if ($row->acknowledged_at === null) {
            $row->forceFill(['acknowledged_at' => now()]);
        }
        $row->save();

        if ($firstAck) {
            $teacher = User::query()->find((int) $note->teacher_id);
            if ($teacher instanceof User && $this->teacherAccess->allows($teacher, $student)) {
                $this->notices->parentAcknowledgedFeedback($teacher, $parent, $note, $student);
            }
        }

        return [
            'seen' => true,
            'seen_at' => $row->acknowledged_at?->toIso8601String(),
            'read_only' => true,
        ];
    }

    /**
     * @param  list<int>  $noteIds
     * @return array<int, string>  note id => acknowledged_at ISO-8601
     */
    public function acknowledgedAtByNoteForParent(int $parentUserId, array $noteIds): array
    {
        if ($noteIds === []) {
            return [];
        }

        $map = [];
        ParentGuardianFeedbackAcknowledgement::query()
            ->where('parent_user_id', $parentUserId)
            ->whereIn('teacher_note_id', $noteIds)
            ->get(['teacher_note_id', 'acknowledged_at'])
            ->each(function (ParentGuardianFeedbackAcknowledgement $row) use (&$map): void {
                if ($row->acknowledged_at === null) {
                    return;
                }
                $map[(int) $row->teacher_note_id] = $row->acknowledged_at->toIso8601String();
            });

        return $map;
    }

    /**
     * @param  list<int>  $noteIds
     * @return array<int, list<array{parent_name: string, acknowledged_at: string}>>
     */
    public function guardianAcknowledgementsForTeacher(array $noteIds): array
    {
        if ($noteIds === []) {
            return [];
        }

        $rows = ParentGuardianFeedbackAcknowledgement::query()
            ->whereIn('teacher_note_id', $noteIds)
            ->whereNotNull('acknowledged_at')
            ->with('parent:id,name')
            ->orderBy('acknowledged_at')
            ->get(['id', 'parent_user_id', 'teacher_note_id', 'acknowledged_at']);

        $byNote = [];
        foreach ($rows as $row) {
            $noteId = (int) $row->teacher_note_id;
            $name = trim((string) ($row->parent?->name ?? ''));
            if ($name === '' || $row->acknowledged_at === null) {
                continue;
            }
            $byNote[$noteId] ??= [];
            $byNote[$noteId][] = [
                'parent_name' => $name,
                'acknowledged_at' => $row->acknowledged_at->toIso8601String(),
            ];
        }

        return $byNote;
    }

    /**
     * @param  list<int>  $noteIds
     */
    public function countUnseenForParent(int $parentUserId, array $noteIds): int
    {
        if ($noteIds === []) {
            return 0;
        }

        $seen = ParentGuardianFeedbackAcknowledgement::query()
            ->where('parent_user_id', $parentUserId)
            ->whereIn('teacher_note_id', $noteIds)
            ->whereNotNull('acknowledged_at')
            ->count();

        return max(0, count($noteIds) - $seen);
    }

    private function assertEligible(User $parent, User $student, TeacherNote $note): void
    {
        abort_unless($this->access->allows($parent, $student, ParentGuardianPermission::ViewMessages->value), 404);
        abort_if((int) $note->student_id !== (int) $student->id, 404);

        $kind = $note->kind instanceof TeacherNoteKind ? $note->kind : TeacherNoteKind::tryFrom((string) $note->kind);
        abort_unless(
            $kind === TeacherNoteKind::Feedback
            && $note->parent_user_id === null
            && ((trim((string) $note->body) !== '') || $note->audio_path !== null),
            404,
        );
    }
}