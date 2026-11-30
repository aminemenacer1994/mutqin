<?php

namespace App\Services\Teacher;

use App\Enums\ParentGuardianPermission;
use App\Models\TeacherRecitationFeedbackSegment;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Parent\ParentAccessAuthorizer;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

class TeacherRecitationFeedbackSegmentAudioService
{
    public const DISK = PrivateVoiceAudioStore::DISK;

    public const PREFIX = 'teacher-feedback-segments';

    public const MAX_BYTES = PrivateVoiceAudioStore::MAX_BYTES;

    public const MAX_DURATION_MS = PrivateVoiceAudioStore::MAX_DURATION_MS;

    public function __construct(
        private readonly StudentAccessAuthorizer $access,
        private readonly ParentAccessAuthorizer $parentAccess,
        private readonly PrivateVoiceAudioStore $files,
    ) {}

    public function store(TeacherRecitationFeedbackSegment $segment, UploadedFile $file, ?int $durationMs = null): bool
    {
        $stored = $this->files->store($file, self::PREFIX, (string) (int) $segment->ai_recite_attempt_id, $durationMs);
        if ($stored === null) {
            return false;
        }

        $segment->forceFill($stored)->save();

        return true;
    }

    /**
     * @return array{available: bool, url: string|null, mime: string|null, duration_ms: int|null, reason: string}
     */
    public function payload(TeacherRecitationFeedbackSegment $segment): array
    {
        $available = $this->files->exists($segment->audio_disk, $segment->audio_path);

        return [
            'available' => $available,
            'url' => $available ? '/api/teacher/feedback-segments/'.$segment->id.'/audio' : null,
            'mime' => $segment->audio_mime,
            'duration_ms' => $segment->audio_duration_ms ? (int) $segment->audio_duration_ms : null,
            'reason' => $available ? 'available' : ($segment->audio_path ? 'missing' : 'not_recorded'),
        ];
    }

    public function stream(User $user, TeacherRecitationFeedbackSegment $segment): ?Response
    {
        if (! $segment->audio_path || ! $this->canListen($user, $segment)) {
            return null;
        }

        return $this->files->response($segment->audio_disk, $segment->audio_path, $segment->audio_mime, 'feedback-segment');
    }

    public function deleteStored(TeacherRecitationFeedbackSegment $segment): void
    {
        $this->files->delete($segment->audio_disk, $segment->audio_path);

        $segment->forceFill([
            'audio_disk' => null,
            'audio_path' => null,
            'audio_mime' => null,
            'audio_bytes' => null,
            'audio_duration_ms' => null,
        ])->save();
    }

    public function canListen(User $user, TeacherRecitationFeedbackSegment $segment): bool
    {
        $segment->loadMissing('student', 'teacher');
        if ((int) $segment->student_id === (int) $user->id) {
            return $this->segmentVisibleToStudent($segment);
        }
        if ((int) $segment->teacher_id === (int) $user->id
            && $segment->student !== null
            && $this->access->allows($user, $segment->student)) {
            return true;
        }
        if ($segment->student !== null
            && $this->parentAccess->allows($user, $segment->student, ParentGuardianPermission::ViewProgress->value)) {
            return $this->segmentVisibleToStudent($segment);
        }

        return false;
    }

    private function segmentVisibleToStudent(TeacherRecitationFeedbackSegment $segment): bool
    {
        $body = trim((string) $segment->body);

        return $body !== '' || ($segment->audio_path !== null && $segment->audio_path !== '');
    }
}