<?php

namespace App\Services\Teacher\AssignmentImport;

use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Teacher\TeacherAssignmentService;
use Illuminate\Validation\ValidationException;

/**
 * Confirms a reviewed import through the same assignment lifecycle as a manual assignment.
 */
final class AssignmentImportCommitService
{
    public function __construct(
        private readonly AssignmentImportPreviewService $preview,
        private readonly TeacherAssignmentService $assignments,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{created: int, rows: list<array<string, mixed>>}
     */
    public function commit(User $teacher, array $rows): array
    {
        $preview = $this->preview->preview($teacher, $rows);
        $created = 0;
        $results = [];

        foreach ($preview['rows'] as $row) {
            if ($row['skip']) {
                $results[] = $this->result($row, 'skipped');

                continue;
            }
            if (! $row['valid'] || ! is_array($row['payload'])) {
                $results[] = $this->result($row, 'invalid');

                continue;
            }

            try {
                $assignment = $this->assignments->create($teacher, $row['payload']);
                $created++;
                $results[] = $this->result($row, 'created', $assignment);
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first();
                $row['errors'][] = is_string($message) && $message !== ''
                    ? $message
                    : 'This assignment could not be saved.';
                $row['valid'] = false;
                $results[] = $this->result($row, 'invalid');
            }
        }

        return [
            'created' => $created,
            'rows' => $results,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function result(array $row, string $status, ?TeacherAssignment $assignment = null): array
    {
        return [
            'row_index' => $row['row_index'],
            'status' => $status,
            'errors' => array_values($row['errors'] ?? []),
            'fields' => $row['fields'],
            'resolved' => $row['resolved'],
            'assignment_id' => $assignment?->id,
            'recipient_ids' => $assignment?->recipients->pluck('id')->map(fn ($id) => (int) $id)->values()->all() ?? [],
        ];
    }
}
