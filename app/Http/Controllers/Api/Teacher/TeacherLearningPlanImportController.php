<?php

namespace App\Http\Controllers\Api\Teacher;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Teacher\LearningPlanImport\LearningPlanImportCommitService;
use App\Services\Teacher\LearningPlanImport\LearningPlanImportPreviewService;
use App\Support\Imports\LearningPlanImportFieldAliases;
use App\Support\Imports\Parsers\PastedTextStudentImportParser;
use App\Support\Imports\StudentImportFileSecurity;
use App\Support\Imports\StudentImportParserRegistry;
use App\Support\TeacherFeatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class TeacherLearningPlanImportController extends Controller
{
    public function downloadSample(string $format): BinaryFileResponse
    {
        $map = [
            'csv' => ['file' => 'learning-plans-sample.csv', 'download' => 'mutqin-learning-plans-sample.csv', 'mime' => 'text/csv; charset=UTF-8'],
            'md' => ['file' => 'learning-plans-sample.md', 'download' => 'mutqin-learning-plans-sample.md', 'mime' => 'text/markdown; charset=UTF-8'],
            'markdown' => ['file' => 'learning-plans-sample.md', 'download' => 'mutqin-learning-plans-sample.md', 'mime' => 'text/markdown; charset=UTF-8'],
            'json' => ['file' => 'learning-plans-sample.json', 'download' => 'mutqin-learning-plans-sample.json', 'mime' => 'application/json; charset=UTF-8'],
        ];
        $entry = $map[strtolower($format)] ?? null;
        if ($entry === null) {
            abort(404, 'Sample format not found.');
        }

        $path = resource_path('learning-plan-import-samples/'.$entry['file']);
        if (! is_file($path)) {
            abort(404, 'Sample file missing.');
        }

        return response()->download($path, $entry['download'], [
            'Content-Type' => $entry['mime'],
        ]);
    }

    public function preview(
        Request $request,
        LearningPlanImportPreviewService $preview,
        StudentImportParserRegistry $parsers,
        StudentImportFileSecurity $security,
        PastedTextStudentImportParser $pasted,
    ): JsonResponse {
        $teacher = $this->teacher($request);

        return response()->json($preview->preview($teacher, $this->rowsFromRequest($request, $parsers, $security, $pasted)));
    }

    public function commit(Request $request, LearningPlanImportCommitService $commit): JsonResponse
    {
        $teacher = $this->teacher($request);
        $data = $request->validate([
            'plans' => ['nullable', 'array', 'max:300'],
            'plans.*' => ['array'],
            'rows' => ['nullable', 'array', 'max:300'],
            'rows.*' => ['array'],
            'activate' => ['sometimes', 'boolean'],
        ]);
        $rows = is_array($data['plans'] ?? null) && $data['plans'] !== []
            ? $this->plansToRows($data['plans'])
            : $this->unwrapRows(is_array($data['rows'] ?? null) ? $data['rows'] : []);
        if ($rows === []) {
            throw ValidationException::withMessages([
                'rows' => 'Choose at least one learning plan to save.',
            ]);
        }

        return response()->json($commit->commit(
            $teacher,
            $this->limit($rows),
            (bool) ($data['activate'] ?? false),
        ));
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
                throw ValidationException::withMessages(['file' => 'This file could not be read. Download a template and try that format.']);
            }
            $parsed = $parsers->parseFile($path, $file->getClientOriginalName());
            if ($parsed->isUnsupported()) {
                throw ValidationException::withMessages(['file' => 'This file could not be read. Download a template and try that format.']);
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
            'file' => 'Upload a file or paste a table to preview.',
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
            foreach (['confirm_overwrite', 'allow_duplicate'] as $flag) {
                if (array_key_exists($flag, $row)) {
                    $fields[$flag] = $row[$flag];
                }
            }
            unset($fields['resolved'], $fields['errors'], $fields['warnings'], $fields['valid'], $fields['duplicate'], $fields['payload']);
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
            throw ValidationException::withMessages(['rows' => 'Import at most 300 learning plans at a time.']);
        }

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $plans
     * @return list<array<string, mixed>>
     */
    private function plansToRows(array $plans): array
    {
        $rows = [];
        foreach ($plans as $plan) {
            if (! is_array($plan)) {
                continue;
            }
            $source = is_array($plan['fields'] ?? null) ? $plan['fields'] : [];
            $base = [];
            foreach (LearningPlanImportFieldAliases::planKeys() as $key) {
                if (array_key_exists($key, $source)) {
                    $base[$key] = $source[$key];
                }
            }
            $base['skip'] = ! empty($plan['skip']);
            $base['confirm_overwrite'] = ! empty($plan['confirm_overwrite']);
            $base['allow_duplicate'] = ! empty($plan['allow_duplicate']);
            $tasks = is_array($plan['tasks'] ?? null) ? $plan['tasks'] : [];
            if ($tasks === []) {
                $rows[] = $base;

                continue;
            }
            foreach ($tasks as $task) {
                if (! is_array($task)) {
                    continue;
                }
                $taskSource = is_array($task['fields'] ?? null) ? $task['fields'] : [];
                $taskFields = [];
                foreach (LearningPlanImportFieldAliases::taskKeys() as $key) {
                    if (array_key_exists($key, $taskSource)) {
                        $taskFields[$key] = $taskSource[$key];
                    }
                }
                $rows[] = array_merge($base, $taskFields, [
                    'skip' => ! empty($plan['skip']) || ! empty($task['skip']),
                    'row_index' => $task['row_index'] ?? null,
                ]);
            }
        }

        return $rows;
    }
}
