<?php

namespace App\Services\Teacher\AssignmentImport;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Models\LearningGroup;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use Illuminate\Support\Collection;

/**
 * Builds an editable preview. Nothing is written until commit.
 */
final class AssignmentImportPreviewService
{
    public function __construct(
        private readonly AssignmentImportRowValidator $validator,
        private readonly AssignmentImportStudentResolver $students,
        private readonly StudentAccessAuthorizer $access,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, ready: int, invalid: int}
     */
    public function preview(User $teacher, array $rows): array
    {
        $expanded = $this->expand($rows);
        $directory = $this->directory($teacher);
        $prepared = [];
        foreach ($expanded as $row) {
            $prepared[] = $this->prepare($teacher, $row, $directory['students'], $directory['groups']);
        }

        $this->flagDuplicates($teacher, $prepared);
        $ready = 0;
        $invalid = 0;
        foreach ($prepared as $row) {
            if ($row['valid'] && empty($row['skip'])) {
                $ready++;
            } elseif (! $row['valid']) {
                $invalid++;
            }
        }

        return [
            'rows' => $prepared,
            'ready' => $ready,
            'invalid' => $invalid,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, User>  $students
     * @param  Collection<int, LearningGroup>  $groups
     * @return array<string, mixed>
     */
    private function prepare(User $teacher, array $row, Collection $students, Collection $groups): array
    {
        $validation = $this->validator->validate($row['fields']);
        $identity = $this->students->resolve($teacher, $validation['fields'], $students, $groups);
        $errors = array_values(array_unique(array_merge($validation['errors'], $identity['errors'])));
        $resolved = array_merge($validation['resolved'], [
            'student_id' => $identity['student_id'],
            'student_ids' => $identity['student_ids'],
            'student_name' => $identity['student_name'],
            'learning_group_id' => $identity['learning_group_id'],
            'class_name' => $identity['class_name'],
            'candidates' => $identity['candidates'],
        ]);
        $contentReady = $validation['errors'] === []
            && $resolved['surah_number'] !== null
            && $resolved['activity'] !== null
            && $resolved['hifz_category'] !== null
            && $resolved['due_at'] !== null
            && $resolved['kind'] !== null;
        $valid = $contentReady && $errors === [] && $identity['student_ids'] !== [];

        return [
            'row_index' => $row['row_index'],
            'skip' => $row['skip'],
            'valid' => $valid,
            'errors' => $errors,
            'fields' => $validation['fields'],
            'resolved' => $resolved,
            'payload' => $valid ? $this->payload($resolved) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $resolved
     * @return array<string, mixed>
     */
    private function payload(array $resolved): array
    {
        $payload = [
            'title' => $resolved['title'],
            'kind' => $resolved['kind'],
            'hifz_category' => $resolved['hifz_category'],
            'activity' => $resolved['activity'],
            'recording_required' => $resolved['recording_required'],
            'surah_number' => $resolved['surah_number'],
            'ayah_start' => $resolved['ayah_start'],
            'ayah_end' => $resolved['ayah_end'],
            'repetition_target' => $resolved['repetition_target'],
            'due_at' => $resolved['due_at'],
            'feedback' => $resolved['instructions'],
        ];
        if ($resolved['priority'] !== null) {
            $payload['priority'] = $resolved['priority'];
        }
        if (is_array($resolved['session_settings'])) {
            $payload['session_settings'] = $resolved['session_settings'];
        }
        if ($resolved['student_id'] !== null) {
            $payload['student_id'] = $resolved['student_id'];
        } else {
            $payload['learning_group_id'] = $resolved['learning_group_id'];
        }

        return $payload;
    }

    /**
     * @param  list<array<string, mixed>>  $prepared
     */
    private function flagDuplicates(User $teacher, array &$prepared): void
    {
        $seen = $this->existingFingerprints($teacher);
        $names = User::query()
            ->whereIn('id', $this->studentIds($prepared))
            ->pluck('name', 'id');

        foreach ($prepared as &$row) {
            if (! $row['valid'] || $row['skip']) {
                continue;
            }
            $resolved = $row['resolved'];
            $saved = [];
            $repeated = [];
            $fresh = [];
            foreach ($resolved['student_ids'] as $studentId) {
                $key = $this->fingerprint((int) $studentId, $resolved);
                $label = (string) ($names[$studentId] ?? $studentId);
                if (($seen[$key] ?? null) === 'saved') {
                    $saved[] = $label;
                } elseif (isset($seen[$key])) {
                    $repeated[] = $label;
                } else {
                    $fresh[] = $key;
                }
            }
            if ($saved !== [] || $repeated !== []) {
                $row['valid'] = false;
                $row['payload'] = null;
                if ($saved !== []) {
                    $row['errors'][] = 'Unresolved assignment already exists for '.$this->nameList($saved).' on this passage and type.';
                }
                if ($repeated !== []) {
                    $row['errors'][] = 'Duplicate of an earlier row in this import for '.$this->nameList($repeated).'.';
                }
                $row['errors'] = array_values(array_unique($row['errors']));

                continue;
            }
            foreach ($fresh as $key) {
                $seen[$key] = 'row '.$row['row_index'];
            }
        }
        unset($row);
    }

    /**
     * @return array<string, string>
     */
    private function existingFingerprints(User $teacher): array
    {
        $fingerprints = [];
        $recipients = TeacherAssignmentRecipient::query()
            ->whereNotIn('status', [AssignmentStatus::Completed->value, AssignmentStatus::Cancelled->value])
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with('assignment:id,kind,hifz_category,activity,surah_number,ayah_start,ayah_end')
            ->get(['id', 'student_id', 'teacher_assignment_id', 'status']);

        foreach ($recipients as $recipient) {
            $assignment = $recipient->assignment;
            if (! $assignment instanceof TeacherAssignment) {
                continue;
            }
            $kind = $assignment->kind instanceof AssignmentKind
                ? $assignment->kind->value
                : (string) $assignment->kind;
            $key = $this->fingerprint((int) $recipient->student_id, [
                'kind' => $kind,
                'hifz_category' => (string) $assignment->hifz_category,
                'activity' => (string) ($assignment->activity ?? ''),
                'surah_number' => (int) $assignment->surah_number,
                'ayah_start' => (int) $assignment->ayah_start,
                'ayah_end' => (int) $assignment->ayah_end,
            ]);
            $fingerprints[$key] = 'saved';
        }

        return $fingerprints;
    }

    /**
     * @param  array<string, mixed>  $resolved
     */
    private function fingerprint(int $studentId, array $resolved): string
    {
        return implode('|', [
            $studentId,
            (string) $resolved['kind'],
            (string) $resolved['hifz_category'],
            (string) ($resolved['activity'] ?? ''),
            (string) $resolved['surah_number'],
            (string) $resolved['ayah_start'],
            (string) $resolved['ayah_end'],
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array{row_index: int|string, skip: bool, fields: array<string, mixed>}>
     */
    private function expand(array $rows): array
    {
        $expanded = [];
        $position = 0;
        foreach ($rows as $row) {
            $position++;
            if (! is_array($row)) {
                continue;
            }
            $fields = $row;
            $index = $row['row_index'] ?? $position;
            $skip = filter_var($row['skip'] ?? false, FILTER_VALIDATE_BOOLEAN);
            unset($fields['row_index'], $fields['skip'], $fields['resolved'], $fields['errors'], $fields['valid'], $fields['payload']);

            $copies = $this->splitStudentFields($fields);
            if (count($copies) === 1) {
                $expanded[] = ['row_index' => $index, 'skip' => $skip, 'fields' => $copies[0]];

                continue;
            }
            foreach ($copies as $offset => $copy) {
                $expanded[] = [
                    'row_index' => $index.'.'.($offset + 1),
                    'skip' => $skip,
                    'fields' => $copy,
                ];
            }
        }

        return $expanded;
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return list<array<string, mixed>>
     */
    private function splitStudentFields(array $fields): array
    {
        foreach (['student', 'student_email', 'email'] as $key) {
            if (! isset($fields[$key]) || ! is_string($fields[$key])) {
                continue;
            }
            $parts = $this->splitIdentifiers($fields[$key]);
            if (count($parts) < 2) {
                continue;
            }
            $copies = [];
            foreach ($parts as $part) {
                $copy = $fields;
                $copy[$key] = $part;
                $copies[] = $copy;
            }

            return $copies;
        }

        return [$fields];
    }

    /**
     * @return list<string>
     */
    private function splitIdentifiers(string $value): array
    {
        $parts = preg_split('/[;|؛\r\n]+/u', $value) ?: [];
        $parts = array_values(array_filter(array_map('trim', $parts), fn (string $part) => $part !== ''));
        if (count($parts) > 1) {
            return $parts;
        }

        if (substr_count($value, '@') > 1 && str_contains($value, ',')) {
            $emails = array_values(array_filter(array_map('trim', explode(',', $value)), fn (string $part) => $part !== ''));
            $allEmails = array_reduce($emails, fn (bool $ok, string $email) => $ok && str_contains($email, '@'), true);
            if ($allEmails && count($emails) > 1) {
                return $emails;
            }
        }

        return [$value];
    }

    /**
     * @param  list<array<string, mixed>>  $prepared
     * @return list<int>
     */
    private function studentIds(array $prepared): array
    {
        $ids = [];
        foreach ($prepared as $row) {
            foreach ($row['resolved']['student_ids'] ?? [] as $id) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<string>  $names
     */
    private function nameList(array $names): string
    {
        $names = array_values(array_unique($names));

        return implode(', ', array_slice($names, 0, 5));
    }

    /**
     * @return array{students: Collection<int, User>, groups: Collection<int, LearningGroup>}
     */
    private function directory(User $teacher): array
    {
        $studentIds = $this->access->authorizedStudentIds($teacher);
        $groupIds = $this->access->teacherGroupIds($teacher);

        return [
            'students' => User::query()
                ->whereIn('id', $studentIds->isEmpty() ? [0] : $studentIds->all())
                ->get(['id', 'name', 'email']),
            'groups' => LearningGroup::query()
                ->whereIn('id', $groupIds->isEmpty() ? [0] : $groupIds->all())
                ->get(['id', 'name']),
        ];
    }
}
