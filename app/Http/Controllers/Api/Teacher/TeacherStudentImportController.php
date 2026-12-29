<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Enums\StudentImportRowStatus;
use App\Http\Controllers\Controller;
use App\Jobs\CommitStudentImportBatchJob;
use App\Models\LearningGroup;
use App\Models\StudentImportBatch;
use App\Models\StudentImportRow;
use App\Models\User;
use App\Services\Organisations\StudentImportBatchService;
use App\Services\Organisations\StudentImportCommitService;
use App\Services\Organisations\StudentImportDuplicateResolver;
use App\Services\Organisations\StudentImportRowFinalizer;
use App\Support\Imports\StudentImportParserRegistry;
use App\Support\TeacherBeta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TeacherStudentImportController extends Controller
{
    public function supportedFormats(StudentImportParserRegistry $registry): JsonResponse
    {
        return response()->json([
            'extensions' => $registry->supportedExtensions(),
            'limits' => [
                'max_file_bytes' => (int) config('mutqin.student_import.max_file_bytes'),
                'max_files_per_batch' => (int) config('mutqin.student_import.max_files_per_batch'),
            ],
            'samples' => [
                ['format' => 'csv', 'label' => 'CSV', 'url' => route('api.teacher.imports.samples.download', ['format' => 'csv'])],
                ['format' => 'md', 'label' => 'Markdown', 'url' => route('api.teacher.imports.samples.download', ['format' => 'md'])],
                ['format' => 'json', 'label' => 'JSON', 'url' => route('api.teacher.imports.samples.download', ['format' => 'json'])],
            ],
        ]);
    }

    public function downloadSample(string $format): BinaryFileResponse
    {
        $map = [
            'csv' => ['file' => 'students-sample.csv', 'download' => 'mutqin-students-sample.csv', 'mime' => 'text/csv; charset=UTF-8'],
            'md' => ['file' => 'students-sample.md', 'download' => 'mutqin-students-sample.md', 'mime' => 'text/markdown; charset=UTF-8'],
            'markdown' => ['file' => 'students-sample.md', 'download' => 'mutqin-students-sample.md', 'mime' => 'text/markdown; charset=UTF-8'],
            'json' => ['file' => 'students-sample.json', 'download' => 'mutqin-students-sample.json', 'mime' => 'application/json; charset=UTF-8'],
        ];

        $key = strtolower($format);
        if (! isset($map[$key])) {
            abort(404, 'Sample format not found.');
        }

        $path = resource_path('student-import-samples/'.$map[$key]['file']);
        if (! is_file($path)) {
            abort(404, 'Sample file missing.');
        }

        return response()->download($path, $map[$key]['download'], [
            'Content-Type' => $map[$key]['mime'],
        ]);
    }

    public function store(
        Request $request,
        LearningGroup $group,
        StudentImportBatchService $batches,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $data = $request->validate([
            'files' => ['nullable', 'array'],
            'files.*' => ['file'],
            'pasted_text' => ['nullable', 'string', 'max:524288'],
        ]);

        /** @var list<UploadedFile> $uploaded */
        $uploaded = $request->file('files', []);
        $pasted = trim((string) ($data['pasted_text'] ?? ''));

        if (TeacherBeta::enforced() && ! TeacherBeta::realStudentImportsEnabled()) {
            if ($uploaded !== [] || $pasted !== '') {
                throw ValidationException::withMessages([
                    'files' => [__('ui.teacher_beta_real_students_locked')],
                ]);
            }
        }

        $batch = $batches->create(
            $user,
            $group,
            $uploaded,
            $data['pasted_text'] ?? null,
        );

        $batch->load(['files', 'rows' => fn ($q) => $q->orderBy('row_index')->limit(500)]);

        return response()->json($this->serializeBatch($batch, includeRows: true), 201);
    }

    public function show(Request $request, StudentImportBatch $import): JsonResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::forUser($user)->authorize('view', $import);

        $import->load(['files', 'rows' => fn ($q) => $q->orderBy('row_index')->limit(500)]);

        return response()->json($this->serializeBatch($import, includeRows: true));
    }

    public function process(
        Request $request,
        StudentImportBatch $import,
        StudentImportBatchService $batches,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::forUser($user)->authorize('manage', $import);

        if ($import->status->isTerminal()) {
            throw ValidationException::withMessages(['batch' => 'This import batch can no longer be processed.']);
        }

        if (! $import->rows()->exists()) {
            $batches->processImportBatch($import->id);
        }

        $import = $import->fresh()->load(['files', 'rows' => fn ($q) => $q->orderBy('row_index')->limit(500)]);

        return response()->json($this->serializeBatch($import, includeRows: true));
    }

    public function updateRow(
        Request $request,
        StudentImportBatch $import,
        StudentImportRow $row,
        StudentImportRowFinalizer $finalizer,
        StudentImportBatchService $batches,
        StudentImportDuplicateResolver $duplicates,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::forUser($user)->authorize('manage', $import);
        $this->assertRowBelongsToBatch($import, $row);

        if ($import->status->isTerminal()) {
            throw ValidationException::withMessages(['batch' => 'This import batch can no longer be edited.']);
        }

        $data = $request->validate([
            'email' => ['nullable', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'parent_email' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'class_name' => ['nullable', 'string', 'max:120'],
            'learning_category' => ['nullable', 'string', 'max:120'],
        ]);

        $existing = is_array($row->normalized) ? $row->normalized : [];
        unset($existing['warnings'], $existing['learning_group_id'], $existing['already_enrolled']);
        $fields = array_merge($existing, array_filter($data, fn ($value) => $value !== null));
        $finalized = $finalizer->finalize($user, $import, $fields, (int) $row->row_index);

        $row->forceFill([
            'normalized' => $finalized['normalized'],
            'errors' => $finalized['errors'],
            'status' => $row->status === StudentImportRowStatus::Skipped
                ? StudentImportRowStatus::Skipped
                : $finalized['status'],
            'matched_user_id' => $finalized['matched_user_id'],
        ])->save();

        $duplicates->resolve($import);
        $import = $batches->refreshRowCounts($import->fresh());
        $import->load(['files', 'rows' => fn ($q) => $q->orderBy('row_index')->limit(500)]);

        return response()->json($this->serializeBatch($import, includeRows: true));
    }

    public function skipRow(
        Request $request,
        StudentImportBatch $import,
        StudentImportRow $row,
        StudentImportBatchService $batches,
        StudentImportDuplicateResolver $duplicates,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        Gate::forUser($user)->authorize('manage', $import);
        $this->assertRowBelongsToBatch($import, $row);

        if ($import->status->isTerminal()) {
            throw ValidationException::withMessages(['batch' => 'This import batch can no longer be edited.']);
        }

        if (! in_array($row->status, [StudentImportRowStatus::Valid, StudentImportRowStatus::Invalid], true)) {
            throw ValidationException::withMessages(['row' => 'This row cannot be skipped.']);
        }

        $row->forceFill(['status' => StudentImportRowStatus::Skipped])->save();
        $duplicates->resolve($import);
        $import = $batches->refreshRowCounts($import->fresh());
        $import->load(['files', 'rows' => fn ($q) => $q->orderBy('row_index')->limit(500)]);

        return response()->json($this->serializeBatch($import, includeRows: true));
    }

    public function commit(
        Request $request,
        StudentImportBatch $import,
        StudentImportCommitService $commit,
    ): JsonResponse {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $data = $request->validate([
            'async' => ['sometimes', 'boolean'],
        ]);

        if ($import->status === \App\Enums\StudentImportBatchStatus::Completed && (int) $import->rows_imported > 0) {
            $import->load(['files', 'rows' => fn ($q) => $q->orderBy('row_index')->limit(500)]);

            return response()->json($this->serializeBatch($import, includeRows: true));
        }

        $validRowCount = $import->rows()->where('status', 'valid')->count();
        if ($validRowCount === 0) {
            throw ValidationException::withMessages([
                'batch' => 'No valid student rows are ready to import.',
            ]);
        }

        if (($data['async'] ?? false) || $validRowCount > 50) {
            Gate::forUser($user)->authorize('manage', $import);
            CommitStudentImportBatchJob::dispatch($import->id, $user->id);

            return response()->json(['queued' => true, 'batch_id' => $import->id]);
        }

        $batch = $commit->commit($user, $import->fresh());
        $batch->load(['files', 'rows' => fn ($q) => $q->orderBy('row_index')->limit(500)]);

        return response()->json($this->serializeBatch($batch, includeRows: true));
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeBatch(StudentImportBatch $batch, bool $includeRows = false): array
    {
        $payload = [
            'id' => $batch->id,
            'status' => $batch->status->value,
            'progress_percent' => $batch->progress_percent,
            'learning_group_id' => $batch->learning_group_id,
            'organisation_id' => $batch->organisation_id,
            'rows_total' => $batch->rows_total,
            'rows_valid' => $batch->rows_valid,
            'rows_invalid' => $batch->rows_invalid,
            'rows_imported' => $batch->rows_imported,
            'error_summary' => $batch->error_summary,
            'expires_at' => $batch->expires_at?->toIso8601String(),
            'files' => $batch->relationLoaded('files')
                ? $batch->files->map(fn ($file) => [
                    'id' => $file->id,
                    'original_filename' => $file->original_filename,
                    'status' => $file->status->value,
                    'error_message' => $file->error_message,
                    'parser_key' => $file->parser_key,
                    'size_bytes' => $file->size_bytes,
                    'provenance' => $file->provenance,
                ])->values()->all()
                : [],
        ];

        if ($includeRows && $batch->relationLoaded('rows')) {
            $payload['rows'] = $batch->rows->map(fn ($row) => [
                'id' => $row->id,
                'row_index' => $row->row_index,
                'status' => $row->status->value,
                'normalized' => $row->normalized,
                'errors' => $row->errors,
                'source' => $row->source,
                'matched_user_id' => $row->matched_user_id,
            ])->values()->all();
        }

        return $payload;
    }

    private function assertRowBelongsToBatch(StudentImportBatch $import, StudentImportRow $row): void
    {
        if ((int) $row->student_import_batch_id !== (int) $import->id) {
            abort(404);
        }
    }

}
