<?php

namespace App\Services\Organisations;

use App\Enums\StudentImportRowStatus;
use App\Models\StudentImportBatch;
use App\Models\StudentImportRow;
use App\Support\Imports\StudentImportTextNormalizer;
use Illuminate\Support\Collection;

/**
 * Flags a repeated email inside one import. The same name with a different email
 * is a different student and is left importable.
 */
final class StudentImportDuplicateResolver
{
    public const DUPLICATE_ERROR = 'Duplicate email in this import. Keep one row and skip or edit the others.';

    public function resolve(StudentImportBatch $batch): void
    {
        $rows = $this->editableRows($batch);

        foreach ($rows as $row) {
            $this->stripDuplicateError($row);
        }

        $rows = $this->editableRows($batch);
        $seen = [];

        foreach ($rows as $row) {
            $email = StudentImportTextNormalizer::normalizeEmail(
                is_string($row->normalized['email'] ?? null) ? $row->normalized['email'] : null
            );

            if ($email === null || $row->status !== StudentImportRowStatus::Valid) {
                continue;
            }

            if (! isset($seen[$email])) {
                $seen[$email] = true;

                continue;
            }

            $this->markDuplicate($row);
        }
    }

    /**
     * @return Collection<int, StudentImportRow>
     */
    private function editableRows(StudentImportBatch $batch)
    {
        return StudentImportRow::query()
            ->where('student_import_batch_id', $batch->id)
            ->whereIn('status', [
                StudentImportRowStatus::Valid->value,
                StudentImportRowStatus::Invalid->value,
            ])
            ->orderBy('row_index')
            ->orderBy('id')
            ->get();
    }

    private function markDuplicate(StudentImportRow $row): void
    {
        $errors = array_values(array_filter(
            is_array($row->errors) ? $row->errors : [],
            static fn ($error) => $error !== self::DUPLICATE_ERROR,
        ));
        $errors[] = self::DUPLICATE_ERROR;

        $row->forceFill([
            'status' => StudentImportRowStatus::Invalid,
            'errors' => $errors,
        ])->save();
    }

    private function stripDuplicateError(StudentImportRow $row): void
    {
        $errors = is_array($row->errors) ? $row->errors : [];
        $filtered = array_values(array_filter(
            $errors,
            static fn ($error) => $error !== self::DUPLICATE_ERROR,
        ));

        if ($filtered === $errors) {
            return;
        }

        $email = StudentImportTextNormalizer::normalizeEmail(
            is_string($row->normalized['email'] ?? null) ? $row->normalized['email'] : null
        );
        $shouldBeValid = $email !== null && $filtered === [];

        $row->forceFill([
            'errors' => $filtered,
            'status' => $shouldBeValid ? StudentImportRowStatus::Valid : StudentImportRowStatus::Invalid,
        ])->save();
    }
}
