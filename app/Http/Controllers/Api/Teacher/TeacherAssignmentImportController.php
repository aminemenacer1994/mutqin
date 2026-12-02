<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Teacher\AssignmentImport\AssignmentImportCommitService;
use App\Services\Teacher\AssignmentImport\AssignmentImportPreviewService;
use App\Support\Imports\Parsers\PastedTextStudentImportParser;
use App\Support\Imports\StudentImportFileSecurity;
use App\Support\Imports\StudentImportParserRegistry;
use App\Support\TeacherFeatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TeacherAssignmentImportController extends Controller
{
    public function downloadSample(string $format): BinaryFileResponse
    {
        $map = [
            'csv' => ['file' => 'assignments-sample.csv', 'download' => 'mutqin-assignments-sample.csv', 'mime' => 'text/csv; charset=UTF-8'],
            'md' => ['file' => 'assignments-sample.md', 'download' => 'mutqin-assignments-sample.md', 'mime' => 'text/markdown; charset=UTF-8'],
            'markdown' => ['file' => 'assignments-sample.md', 'download' => 'mutqin-assignments-sample.md', 'mime' => 'text/markdown; charset=UTF-8'],
            'json' => ['file' => 'assignments-sample.json', 'download' => 'mutqin-assignments-sample.json', 'mime' => 'application/json; charset=UTF-8'],
        ];
        $entry = $map[strtolower($format)] ?? null;
        if ($entry === null) {
            abort(404, 'Sample format not found.');
        }

        $path = resource_path('assignment-import-samples/'.$entry['file']);
        if (! is_file($path)) {
            abort(404, 'Sample file missing.');
        }

        return response()->download($path, $entry['download'], [
            'Content-Type' => $entry['mime'],
        ]);
    }

    public function preview(
        Request $request,
        AssignmentImportPreviewService $preview,
        StudentImportParserRegistry $parsers,
        StudentImportFileSecurity $security,
        PastedTextStudentImportParser $pasted,
    ): JsonResponse {
        $teacher = $this->teacher($request);
        $rows = $this->rowsFromRequest($request, $parsers, $security, $pasted);

        return response()->json($this->withoutPayload($preview->preview($teacher, $rows)));
    }

    public function commit(
        Request $request,
        AssignmentImportCommitService $commit,
    ): JsonResponse {
        $teacher = $this->teacher($request);
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:300'],
            'rows.*' => ['array'],
        ]);

        $result = $commit->commit($teacher, $this->unwrapRows($data['rows']));
        $result['ready'] = collect($result['rows'])->where('status', 'created')->count();

        return response()->json($result);
    }

    private function teacher(Request $request): User
    {
        TeacherFeatures::abortUnlessEnabled();
        $user = $request->user();
        abort_unless($user instanceof User && $user->isTeacher(), 403);

        return $user;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rowsFromRequest(
        Request $request,
        StudentImportParserRegistry $parsers,
        StudentImportFileSecurity $security,
        PastedTextStudentImportParser $pasted,
    ): array {
        $request->validate([
            'file' => ['nullable', 'file'],
            'pasted_text' => ['nullable', 'string', 'max:524288'],
            'rows' => ['nullable', 'array', 'max:300'],
            'rows.*' => ['array'],
        ]);

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $security->validateUpload($file);
            $path = $file->getRealPath();
            if ($path === false) {
                throw ValidationException::withMessages(['file' => 'Upload could not be read.']);
            }
            $parsed = $parsers->parseFile($path, $file->getClientOriginalName());
            if ($parsed->isUnsupported()) {
                throw ValidationException::withMessages(['file' => $parsed->unsupportedReason ?? 'This file cannot be imported.']);
            }

            return $this->limit($this->parsedRows($parsed->rows));
        }

        $pastedText = $request->input('pasted_text');
        if (is_string($pastedText) && trim($pastedText) !== '') {
            return $this->limit($this->parsedRows($pasted->parse($pastedText)->rows));
        }

        $rows = $request->input('rows');
        if (is_array($rows) && $rows !== []) {
            return $this->limit($this->unwrapRows($rows));
        }

        throw ValidationException::withMessages([
            'file' => 'Upload a file, paste a table, or send rows to preview.',
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function parsedRows(array $rows): array
    {
        $parsed = [];
        foreach ($rows as $row) {
            $fields = is_array($row['fields'] ?? null) ? $row['fields'] : [];
            $fields['row_index'] = $row['row_index'] ?? null;
            $parsed[] = $fields;
        }

        return $parsed;
    }

    /**
     * @param  list<mixed>  $rows
     * @return list<array<string, mixed>>
     */
    private function unwrapRows(array $rows): array
    {
        $unwrapped = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $fields = is_array($row['fields'] ?? null) ? $row['fields'] : $row;
            if (isset($row['row_index'])) {
                $fields['row_index'] = $row['row_index'];
            }
            if (array_key_exists('skip', $row)) {
                $fields['skip'] = $row['skip'];
            }
            unset($fields['resolved'], $fields['errors'], $fields['valid'], $fields['payload']);
            $unwrapped[] = $fields;
        }

        return $unwrapped;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function limit(array $rows): array
    {
        if (count($rows) > 300) {
            throw ValidationException::withMessages(['rows' => 'Import at most 300 assignment rows at a time.']);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $preview
     * @return array<string, mixed>
     */
    private function withoutPayload(array $preview): array
    {
        $preview['rows'] = array_map(function (array $row) {
            unset($row['payload']);

            return $row;
        }, $preview['rows']);

        return $preview;
    }
}
