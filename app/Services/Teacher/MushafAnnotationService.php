<?php

namespace App\Services\Teacher;

use App\Enums\MushafAnnotationCategory;
use App\Enums\ParentGuardianPermission;
use App\Models\MushafAnnotation;
use App\Models\TeacherAssignment;
use App\Models\TeacherWordCoachingCorrection;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Parent\ParentAccessAuthorizer;
use App\Support\MushafLetterMark;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class MushafAnnotationService
{
    public function __construct(
        private readonly StudentAccessAuthorizer $access,
        private readonly ParentAccessAuthorizer $parents,
        private readonly PrivateVoiceAudioStore $files,
        private readonly TeacherWordCoachingAudioService $coachingAudio,
    ) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function manualContext(User $teacher, User $student, string $contextType, int $contextId): array
    {
        abort_unless($this->access->allows($teacher, $student), 403);

        return MushafAnnotation::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('context_type', $contextType)
            ->where('context_id', max(0, $contextId))
            ->orderBy('id')
            ->get()
            ->map(fn (MushafAnnotation $row) => $this->present($row, forStudent: false))
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function publishedForStudent(User $student, int $surah, int $ayahFrom, int $ayahTo): array
    {
        $from = min($ayahFrom, $ayahTo);
        $grouped = $this->assemblePublished($student, [
            0 => [
                'surah' => $surah,
                'from' => $from,
                'to' => max($from, $ayahTo),
            ],
        ]);

        return $grouped[0] ?? [];
    }

    /**
     * Published Mushaf marks and playback corrections for each assignment.
     * Parents and students receive the same passage-scoped rows.
     *
     * @param  Collection<int, TeacherAssignment>  $assignments
     * @return array<int, list<array<string, mixed>>>
     */
    public function publishedForAssignments(User $student, Collection $assignments): array
    {
        $ranges = [];
        foreach ($assignments as $assignment) {
            $from = (int) $assignment->ayah_start;
            $ranges[(int) $assignment->id] = [
                'surah' => (int) $assignment->surah_number,
                'from' => $from,
                'to' => max($from, (int) $assignment->ayah_end),
            ];
        }

        return $this->assemblePublished($student, $ranges);
    }

    public function stream(User $user, MushafAnnotation $annotation): ?Response
    {
        if (! $this->canListen($user, $annotation)) {
            return null;
        }

        return $this->files->response(
            $annotation->audio_disk,
            $annotation->audio_path,
            $annotation->audio_mime,
            'mushaf-note',
        );
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function store(
        User $teacher,
        User $student,
        array $input,
        ?UploadedFile $audio = null,
    ): array {
        abort_unless($this->access->allows($teacher, $student), 403);
        $category = (string) ($input['category'] ?? '');
        if (! in_array($category, MushafAnnotationCategory::values(), true)) {
            throw ValidationException::withMessages(['category' => 'Choose a mistake category.']);
        }

        $granularity = (string) ($input['granularity'] ?? 'word');
        if (! in_array($granularity, ['word', 'ayah'], true)) {
            throw ValidationException::withMessages(['granularity' => 'Choose word or ayah scope.']);
        }

        return DB::transaction(function () use ($teacher, $student, $input, $audio, $category, $granularity) {
            $annotation = new MushafAnnotation;
            $annotation->forceFill([
                'teacher_id' => $teacher->id,
                'student_id' => $student->id,
                'context_type' => (string) $input['context_type'],
                'context_id' => (int) ($input['context_id'] ?? 0),
                'surah_number' => (int) $input['surah'],
                'ayah_number' => (int) $input['ayah'],
                'word_index' => $granularity === 'word' ? (int) $input['word_index'] : null,
                ...MushafLetterMark::fromInput($input, $granularity),
                'granularity' => $granularity,
                'category' => $category,
                'severity' => isset($input['severity']) && $input['severity'] !== '' ? (string) $input['severity'] : null,
                'structured_rule' => isset($input['structured_rule']) && $input['structured_rule'] !== '' ? (string) $input['structured_rule'] : null,
                'guidance' => trim((string) ($input['guidance'] ?? '')) ?: null,
                'start_ms' => isset($input['start_ms']) ? (int) $input['start_ms'] : null,
                'end_ms' => isset($input['end_ms']) ? (int) $input['end_ms'] : null,
                'is_published' => $publish = filter_var($input['publish'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'is_draft' => ! $publish,
            ])->save();

            if ($audio instanceof UploadedFile) {
                $stored = $this->files->store(
                    $audio,
                    'mushaf-annotations',
                    (string) (int) $annotation->id,
                    isset($input['duration_ms']) ? (int) $input['duration_ms'] : null,
                );
                if ($stored === null) {
                    $annotation->delete();
                    throw ValidationException::withMessages([
                        'audio' => 'Use a supported voice recording smaller than 8 MB.',
                    ]);
                }
                $annotation->forceFill($stored)->save();
            }

            return $this->present($annotation->refresh(), forStudent: false);
        });
    }

    public function delete(User $teacher, User $student, MushafAnnotation $annotation): void
    {
        abort_unless(
            (int) $annotation->teacher_id === (int) $teacher->id
            && (int) $annotation->student_id === (int) $student->id,
            404,
        );
        abort_unless($this->access->allows($teacher, $student), 403);
        $this->files->delete($annotation->audio_disk, $annotation->audio_path);
        $annotation->delete();
    }

  /**
   * @return array<string, mixed>
   */
    private function present(MushafAnnotation $row, bool $forStudent): array
    {
        return [
            'id' => (int) $row->id,
            'context_type' => $row->context_type,
            'context_id' => (int) $row->context_id,
            'surah' => (int) $row->surah_number,
            'ayah' => (int) $row->ayah_number,
            'word_index' => $row->word_index !== null ? (int) $row->word_index : null,
            'letter_index' => $row->letter_index !== null ? (int) $row->letter_index : null,
            'letter_text' => $row->letter_text,
            'granularity' => $row->granularity,
            'category' => $row->category,
            'severity' => $row->severity,
            'structured_rule' => $row->structured_rule,
            'guidance' => $forStudent && ! $row->is_published ? null : $row->guidance,
            'start_ms' => $row->start_ms,
            'end_ms' => $row->end_ms,
            'source' => 'teacher',
            'is_published' => (bool) $row->is_published,
            'is_draft' => (bool) $row->is_draft,
            'audio' => $this->audioPayload($row),
            'created_at' => $row->created_at?->toIso8601String(),
        ];
    }

    public function canListen(User $user, MushafAnnotation $annotation): bool
    {
        $annotation->loadMissing('student');
        $student = $annotation->student;
        if (! $student instanceof User) {
            return false;
        }

        if ((int) $annotation->teacher_id === (int) $user->id
            && $this->access->allows($user, $student)) {
            return true;
        }

        if (! $annotation->is_published || $annotation->is_draft) {
            return false;
        }

        if ((int) $annotation->student_id === (int) $user->id) {
            return true;
        }

        return $this->parents->allows($user, $student, ParentGuardianPermission::ViewProgress->value);
    }

    /**
     * @return array<string, mixed>
     */
    private function audioPayload(MushafAnnotation $row): array
    {
        $available = $this->files->exists($row->audio_disk, $row->audio_path);

        return [
            'available' => $available,
            'url' => $available ? route('api.teacher.mushaf-annotations.audio', ['annotation' => $row->id]) : null,
            'mime' => $available ? $row->audio_mime : null,
            'duration_ms' => $available && $row->audio_duration_ms ? (int) $row->audio_duration_ms : null,
            'reason' => $available ? 'available' : ($row->audio_path ? 'missing' : 'not_recorded'),
        ];
    }

    /**
     * @param  array<int, array{surah: int, from: int, to: int}>  $ranges
     * @return array<int, list<array<string, mixed>>>
     */
    private function assemblePublished(User $student, array $ranges): array
    {
        $grouped = [];
        foreach ($ranges as $id => $range) {
            $grouped[$id] = [];
        }
        if ($ranges === []) {
            return $grouped;
        }

        $surahs = array_values(array_unique(array_filter(
            array_map(fn (array $range) => (int) $range['surah'], $ranges),
            fn (int $surah) => $surah > 0,
        )));
        if ($surahs === []) {
            return $grouped;
        }

        $annotations = MushafAnnotation::query()
            ->where('student_id', $student->id)
            ->whereIn('surah_number', $surahs)
            ->where('is_published', true)
            ->where('is_draft', false)
            ->orderBy('ayah_number')
            ->orderBy('word_index')
            ->get();
        $corrections = TeacherWordCoachingCorrection::query()
            ->where('is_published', true)
            ->where('is_draft', false)
            ->whereHas('coaching', function ($query) use ($student, $surahs) {
                $query->where('student_id', $student->id)->whereIn('surah_number', $surahs);
            })
            ->with('coaching')
            ->orderBy('id')
            ->get();

        foreach ($ranges as $id => $range) {
            $rows = [];
            foreach ($annotations as $row) {
                $ayah = (int) $row->ayah_number;
                if ((int) $row->surah_number !== (int) $range['surah'] || $ayah < (int) $range['from'] || $ayah > (int) $range['to']) {
                    continue;
                }
                $rows[] = $this->present($row, forStudent: true);
            }
            foreach ($corrections as $correction) {
                $coaching = $correction->coaching;
                if ($coaching === null || ! $correction->isVisibleToLearner()) {
                    continue;
                }
                $ayah = (int) $coaching->ayah_number;
                if ((int) $coaching->surah_number !== (int) $range['surah'] || $ayah < (int) $range['from'] || $ayah > (int) $range['to']) {
                    continue;
                }
                $presented = $this->presentCorrection($correction);
                if ($presented !== null) {
                    $rows[] = $presented;
                }
            }
            usort($rows, function (array $left, array $right): int {
                return [$left['ayah'] ?? 0, $left['word_index'] ?? -1, (string) ($left['id'] ?? '')]
                    <=> [$right['ayah'] ?? 0, $right['word_index'] ?? -1, (string) ($right['id'] ?? '')];
            });
            $grouped[$id] = $rows;
        }

        return $grouped;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentCorrection(TeacherWordCoachingCorrection $correction): ?array
    {
        $coaching = $correction->coaching;
        if ($coaching === null) {
            return null;
        }
        $body = trim((string) $correction->body);
        $audio = $this->coachingAudio->payload($correction);
        if ($body === '' && ! ($audio['available'] ?? false)) {
            return null;
        }

        return [
            'id' => 'correction-'.$correction->id,
            'context_type' => 'playback',
            'context_id' => (int) $coaching->ai_recite_attempt_id,
            'surah' => (int) $coaching->surah_number,
            'ayah' => (int) $coaching->ayah_number,
            'word_index' => (int) $coaching->word_index,
            'letter_index' => $correction->letter_index !== null ? (int) $correction->letter_index : null,
            'letter_text' => $correction->letter_text,
            'granularity' => $correction->granularity ?: 'word',
            'category' => $correction->category ?: 'other',
            'severity' => $correction->severity,
            'structured_rule' => null,
            'guidance' => $body !== '' ? $body : null,
            'start_ms' => $correction->start_ms,
            'end_ms' => $correction->end_ms,
            'source' => 'teacher',
            'is_published' => true,
            'is_draft' => false,
            'audio' => $audio,
            'created_at' => $correction->created_at?->toIso8601String(),
        ];
    }
}