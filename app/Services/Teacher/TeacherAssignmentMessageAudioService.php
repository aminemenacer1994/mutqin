<?php

namespace App\Services\Teacher;

use App\Enums\ParentGuardianPermission;
use App\Enums\TeacherNoteKind;
use App\Models\TeacherNote;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Parent\ParentAccessAuthorizer;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

class TeacherAssignmentMessageAudioService
{
    public function __construct(
        private readonly StudentAccessAuthorizer $access,
        private readonly ParentAccessAuthorizer $parentAccess,
        private readonly PrivateVoiceAudioStore $files,
    ) {}

    public const DISK = PrivateVoiceAudioStore::DISK;

    public const PREFIX = 'teacher-task-audio';

    public const MAX_BYTES = PrivateVoiceAudioStore::MAX_BYTES;

    public const MAX_DURATION_MS = PrivateVoiceAudioStore::MAX_DURATION_MS;

    public function store(TeacherNote $note, UploadedFile $file, ?int $durationMs = null): bool
    {
        $folder = $note->teacher_assignment_id
            ? (string) (int) $note->teacher_assignment_id
            : 'direct/'.(int) $note->student_id;
        $stored = $this->files->store($file, self::PREFIX, $folder, $durationMs);
        if ($stored === null) {
            return false;
        }

        $note->forceFill($stored)->save();

        return true;
    }

    /** @return array{available: bool, url: string|null, mime: string|null, duration_ms: int|null, reason:string} */
    public function payload(TeacherNote $note): array
    {
        $available = $this->files->exists($note->audio_disk, $note->audio_path);

        return [
            'available' => $available,
            'url' => $available ? '/api/task-messages/'.$note->id.'/audio' : null,
            'mime' => $note->audio_mime,
            'duration_ms' => $note->audio_duration_ms ? (int) $note->audio_duration_ms : null,
            'reason' => $available ? 'available' : ($note->audio_path ? 'missing' : 'not_recorded'),
        ];
    }

    public function stream(User $user, TeacherNote $note): ?Response
    {
        if (! $note->audio_path) {
            return null;
        }

        $note->loadMissing('student');
        $canListen = $this->canStream($user, $note);
        if (! $canListen) {
            return null;
        }

        return $this->files->response($note->audio_disk, $note->audio_path, $note->audio_mime, 'voice-note');
    }

    public function deleteStored(TeacherNote $note): void
    {
        if (! $note->audio_path) {
            return;
        }

        $this->files->delete($note->audio_disk, $note->audio_path);

        $note->forceFill([
            'audio_disk' => null,
            'audio_path' => null,
            'audio_mime' => null,
            'audio_bytes' => null,
            'audio_duration_ms' => null,
        ])->save();
    }

    private function canStream(User $user, TeacherNote $note): bool
    {
        $kind = $note->kind instanceof TeacherNoteKind
            ? $note->kind
            : TeacherNoteKind::tryFrom((string) $note->kind);

        $note->loadMissing('student');
        $student = $note->student;

        $isStudent = (int) $note->student_id === (int) $user->id;
        $isTeacher = $student instanceof User
            && (int) $note->teacher_id === (int) $user->id
            && $this->access->allows($user, $student);
        $isGuardian = $student instanceof User
            && $kind === TeacherNoteKind::Feedback
            && $this->parentAccess->allows($user, $student, ParentGuardianPermission::ViewMessages->value);

        if ($note->teacher_assignment_id !== null) {
            return $isStudent || $isTeacher || $isGuardian;
        }

        if ($isStudent || $isTeacher) {
            return in_array($kind, [
                TeacherNoteKind::TeacherMessage,
                TeacherNoteKind::StudentMessage,
                TeacherNoteKind::Feedback,
            ], true);
        }

        return $isGuardian;
    }
}
