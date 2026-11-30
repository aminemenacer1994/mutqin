<?php

namespace App\Services\Teacher;

use App\Enums\ParentGuardianPermission;
use App\Models\TeacherWordCoachingCorrection;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Parent\ParentAccessAuthorizer;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

class TeacherWordCoachingAudioService
{
    public const DISK = PrivateVoiceAudioStore::DISK;

    public const PREFIX = 'teacher-word-coaching';

    public const MAX_BYTES = PrivateVoiceAudioStore::MAX_BYTES;

    public const MAX_DURATION_MS = PrivateVoiceAudioStore::MAX_DURATION_MS;

    public function __construct(
        private readonly StudentAccessAuthorizer $access,
        private readonly ParentAccessAuthorizer $parents,
        private readonly PrivateVoiceAudioStore $files,
    ) {}

    public function store(TeacherWordCoachingCorrection $correction, UploadedFile $file, ?int $durationMs = null): bool
    {
        $stored = $this->files->store($file, self::PREFIX, (string) (int) $correction->teacher_word_coaching_id, $durationMs);
        if ($stored === null) {
            return false;
        }

        $correction->forceFill($stored)->save();

        return true;
    }

    /**
     * @return array{available: bool, url: string|null, mime: string|null, duration_ms: int|null, reason: string}
     */
    public function payload(TeacherWordCoachingCorrection $correction): array
    {
        $available = $this->files->exists($correction->audio_disk, $correction->audio_path);

        return [
            'available' => $available,
            'url' => $available ? '/api/teacher/word-coaching-corrections/'.$correction->id.'/audio' : null,
            'mime' => $correction->audio_mime,
            'duration_ms' => $correction->audio_duration_ms ? (int) $correction->audio_duration_ms : null,
            'reason' => $available ? 'available' : ($correction->audio_path ? 'missing' : 'not_recorded'),
        ];
    }

    public function stream(User $user, TeacherWordCoachingCorrection $correction): ?Response
    {
        if (! $correction->audio_path || ! $this->canListen($user, $correction)) {
            return null;
        }

        return $this->files->response($correction->audio_disk, $correction->audio_path, $correction->audio_mime, 'word-coaching');
    }

    public function deleteStored(TeacherWordCoachingCorrection $correction): void
    {
        $this->files->delete($correction->audio_disk, $correction->audio_path);

        $correction->forceFill([
            'audio_disk' => null,
            'audio_path' => null,
            'audio_mime' => null,
            'audio_bytes' => null,
            'audio_duration_ms' => null,
        ])->save();
    }

    public function canListen(User $user, TeacherWordCoachingCorrection $correction): bool
    {
        $correction->loadMissing('coaching.student');
        $coaching = $correction->coaching;
        if ($coaching === null) {
            return false;
        }
        if ($coaching->student !== null
            && (int) $coaching->teacher_id === (int) $user->id
            && $this->access->allows($user, $coaching->student)) {
            return true;
        }

        if (! $this->published($correction) || $coaching->student === null) {
            return false;
        }

        if ((int) $coaching->student_id === (int) $user->id) {
            return true;
        }

        return $this->parents->allows($user, $coaching->student, ParentGuardianPermission::ViewProgress->value);
    }

    private function published(TeacherWordCoachingCorrection $correction): bool
    {
        return $correction->isVisibleToLearner();
    }
}
