<?php

namespace App\Services\Teacher\LearningPlanImport;

use App\Enums\LearningPlanItemStatus;
use App\Enums\LearningPlanStatus;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Teacher\AssignmentImport\AssignmentImportStudentResolver;
use App\Support\Imports\LearningPlanImportFieldAliases;
use Illuminate\Support\Collection;

/**
 * Groups imported rows into one editable plan per student, title, and start date.
 * Nothing is written until commit.
 */
final class LearningPlanImportPreviewService
{
    public function __construct(
        private readonly LearningPlanImportRowValidator $validator,
        private readonly AssignmentImportStudentResolver $students,
        private readonly StudentAccessAuthorizer $access,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{plans: list<array<string, mixed>>, rows: list<array<string, mixed>>, ready: int, invalid: int, duplicate: int, excluded: int}
     */
    public function preview(User $teacher, array $rows): array
    {
        $directory = $this->directory($teacher);
        $prepared = [];
        $position = 0;
        foreach ($this->flatten($rows) as $row) {
            $position++;
            $prepared[] = $this->prepare($teacher, $row, $position, $directory['students'], $directory['groups']);
        }

        $plans = $this->assemble($prepared, $directory['students']);
        $this->flagExisting($teacher, $plans);
        $this->flagOverlaps($teacher, $plans);
        $published = array_map(fn (array $plan) => $this->publish($plan), $plans);
        $this->annotateRows($prepared, $published);

        $ready = 0;
        $invalid = 0;
        $duplicate = 0;
        $excluded = 0;
        foreach ($prepared as $row) {
            if (! empty($row['skip'])) {
                $excluded++;
            } elseif (! empty($row['duplicate'])) {
                $duplicate++;
            } elseif (! empty($row['valid'])) {
                $ready++;
            } else {
                $invalid++;
            }
        }

        return [
            'plans' => $published,
            'rows' => $prepared,
            'ready' => $ready,
            'invalid' => $invalid,
            'duplicate' => $duplicate,
            'excluded' => $excluded,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function flatten(array $rows): array
    {
        $flat = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $fields = is_array($row['fields'] ?? null) ? $row['fields'] : $row;
            $tasks = $fields['tasks'] ?? $row['tasks'] ?? null;
            unset($fields['tasks']);
            $wrapped = [
                'row_index' => $row['row_index'] ?? $fields['row_index'] ?? (count($flat) + 1),
                'skip' => $row['skip'] ?? $fields['skip'] ?? false,
                'confirm_overwrite' => $row['confirm_overwrite'] ?? $fields['confirm_overwrite'] ?? false,
                'allow_duplicate' => $row['allow_duplicate'] ?? $fields['allow_duplicate'] ?? false,
                'fields' => $fields,
            ];
            if (! is_array($tasks) || $tasks === []) {
                foreach ($this->splitStudents($wrapped) as $copy) {
                    $flat[] = $copy;
                }

                continue;
            }
            foreach (array_values($tasks) as $offset => $task) {
                if (! is_array($task)) {
                    continue;
                }
                $taskFields = is_array($task['fields'] ?? null) ? $task['fields'] : $task;
                $copy = [
                    'row_index' => $task['row_index'] ?? ($wrapped['row_index'].'.'.($offset + 1)),
                    'skip' => $task['skip'] ?? $wrapped['skip'],
                    'confirm_overwrite' => $task['confirm_overwrite'] ?? $wrapped['confirm_overwrite'],
                    'allow_duplicate' => $task['allow_duplicate'] ?? $wrapped['allow_duplicate'],
                    'fields' => array_merge($fields, $taskFields),
                ];
                foreach ($this->splitStudents($copy) as $studentCopy) {
                    $flat[] = $studentCopy;
                }
            }
        }

        return $flat;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<array<string, mixed>>
     */
    private function splitStudents(array $row): array
    {
        $fields = is_array($row['fields'] ?? null) ? $row['fields'] : [];
        $value = $fields['student'] ?? null;
        if (! is_string($value)) {
            return [$row];
        }
        $parts = preg_split('/[;|؛\r\n]+/u', $value) ?: [];
        $parts = array_values(array_filter(array_map(trim(...), $parts), fn (string $part) => $part !== ''));
        if (count($parts) < 2 && substr_count($value, '@') > 1) {
            $parts = array_values(array_filter(array_map(trim(...), explode(',', $value)), fn (string $part) => $part !== ''));
        }
        if (count($parts) < 2) {
            return [$row];
        }

        $copies = [];
        foreach ($parts as $part) {
            $copy = $row;
            $copy['fields']['student'] = $part;
            $copies[] = $copy;
        }

        return $copies;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  Collection<int, User>  $students
     * @param  Collection<int, LearningGroup>  $groups
     * @return array<string, mixed>
     */
    private function prepare(User $teacher, array $row, int $position, Collection $students, Collection $groups): array
    {
        $fields = is_array($row['fields'] ?? null) ? $row['fields'] : $row;
        $index = $row['row_index'] ?? $fields['row_index'] ?? $position;
        $skip = filter_var($row['skip'] ?? $fields['skip'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $confirm = filter_var($row['confirm_overwrite'] ?? $fields['confirm_overwrite'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $allow = filter_var($row['allow_duplicate'] ?? $fields['allow_duplicate'] ?? false, FILTER_VALIDATE_BOOLEAN);
        unset(
            $fields['row_index'],
            $fields['skip'],
            $fields['confirm_overwrite'],
            $fields['allow_duplicate'],
            $fields['resolved'],
            $fields['errors'],
            $fields['warnings'],
            $fields['valid'],
            $fields['duplicate'],
            $fields['tasks'],
            $fields['payload'],
        );

        $validation = $this->validator->validate($fields);
        $identity = $this->students->resolve($teacher, $validation['fields'], $students, $groups);
        $errors = array_values(array_unique(array_merge(
            $validation['plan_errors'],
            $validation['task_errors'],
            $identity['errors'],
        )));

        return [
            'row_index' => $index,
            'sequence' => $position,
            'skip' => $skip,
            'confirm_overwrite' => $confirm,
            'allow_duplicate' => $allow,
            'valid' => $errors === [] && ($identity['student_id'] !== null || $identity['student_ids'] !== []),
            'duplicate' => false,
            'errors' => $errors,
            'warnings' => [],
            'fields' => $validation['fields'],
            'resolved' => [
                'student_id' => $identity['student_id'],
                'student_ids' => $identity['student_id'] !== null ? [$identity['student_id']] : $identity['student_ids'],
                'student_name' => $identity['student_name'],
                'learning_group_id' => $identity['learning_group_id'],
                'class_name' => $identity['class_name'],
                'candidates' => $identity['candidates'],
                'plan' => $validation['resolved_plan'],
                'task' => $validation['metadata'] ? null : $validation['resolved_task'],
                'metadata' => $validation['metadata'],
                'plan_errors' => $validation['plan_errors'],
                'task_errors' => $validation['task_errors'],
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $prepared
     * @param  Collection<int, User>  $students
     * @return list<array<string, mixed>>
     */
    private function assemble(array $prepared, Collection $students): array
    {
        /** @var array<string, list<array<string, mixed>>> $studentRows */
        $studentRows = [];
        /** @var array<string, list<array<string, mixed>>> $classRows */
        $classRows = [];
        $loose = [];

        foreach ($prepared as $index => $row) {
            $row['_index'] = $index;
            $plan = $row['resolved']['plan'];
            $title = $this->fold($plan['title'] ?? null);
            $start = (string) ($plan['starts_on'] ?? '');
            $studentId = $row['resolved']['student_id'];
            if ($studentId) {
                $studentRows[$studentId.'|'.$title.'|'.$start][] = $row;
            } elseif ($row['resolved']['learning_group_id'] && $row['resolved']['student_ids'] !== []) {
                $classRows[$row['resolved']['learning_group_id'].'|'.$title.'|'.$start][] = $row;
            } else {
                $loose[] = $row;
            }
        }

        $plans = [];
        foreach ($classRows as $key => $rows) {
            [, $title, $start] = explode('|', $key, 3);
            $studentIds = [];
            foreach ($rows as $row) {
                foreach ($row['resolved']['student_ids'] as $studentId) {
                    $studentIds[(int) $studentId] = (int) $studentId;
                }
            }
            foreach ($studentIds as $studentId) {
                $studentKey = $studentId.'|'.$title.'|'.$start;
                $specific = $studentRows[$studentKey] ?? [];
                unset($studentRows[$studentKey]);
                $plans[] = $this->mergePlan($studentId, $rows, $specific, $students);
            }
        }
        foreach ($studentRows as $key => $rows) {
            $studentId = (int) explode('|', $key, 2)[0];
            $plans[] = $this->mergePlan($studentId, [], $rows, $students);
        }
        foreach ($loose as $row) {
            $plans[] = $this->mergePlan(null, [], [$row], $students);
        }

        usort($plans, function (array $left, array $right): int {
            return [$left['sequence'], $left['student_id'] ?? 0] <=> [$right['sequence'], $right['student_id'] ?? 0];
        });

        return $plans;
    }

    /**
     * @param  list<array<string, mixed>>  $classRows
     * @param  list<array<string, mixed>>  $studentRows
     * @param  Collection<int, User>  $students
     * @return array<string, mixed>
     */
    private function mergePlan(?int $studentId, array $classRows, array $studentRows, Collection $students): array
    {
        $errors = [];
        $classMeta = $this->agreedMeta($classRows, $errors);
        $studentMeta = $this->agreedMeta($studentRows, $errors);
        $meta = $classMeta;
        foreach (['title', 'objective', 'requirements', 'cadence', 'starts_on', 'ends_on'] as $key) {
            if (($studentMeta[$key] ?? null) !== null && ($studentMeta[$key] ?? '') !== '') {
                if (in_array($key, ['cadence', 'starts_on', 'ends_on'], true)
                    && ($meta[$key] ?? null) !== null
                    && $meta[$key] !== $studentMeta[$key]) {
                    $errors[] = 'Schedule dates do not match the other rows in this plan.';
                }
                $meta[$key] = $studentMeta[$key];
            }
        }
        foreach (array_merge($classRows, $studentRows) as $row) {
            foreach ($row['resolved']['plan_errors'] as $error) {
                $errors[] = $error;
            }
        }

        $tasks = [];
        $seen = [];
        foreach (array_merge($classRows, $studentRows) as $row) {
            $task = $row['resolved']['task'];
            if (! is_array($task)) {
                continue;
            }
            $fingerprint = implode('|', [
                (string) ($task['activity'] ?? ''),
                (string) ($task['hifz_category'] ?? ''),
                (string) ($task['surah_number'] ?? ''),
                (string) ($task['ayah_start'] ?? ''),
                (string) ($task['ayah_end'] ?? ''),
                (string) ($task['due_on'] ?? ''),
            ]);
            $taskErrors = $row['resolved']['task_errors'];
            if (isset($seen[$fingerprint])) {
                $taskErrors[] = 'This task is already in the plan.';
            }
            $seen[$fingerprint] = true;
            $tasks[] = [
                'row_index' => $row['row_index'],
                'sequence' => $row['sequence'],
                'skip' => (bool) $row['skip'],
                'errors' => array_values(array_unique($taskErrors)),
                'warnings' => [],
                'fields' => $this->onlyKeys($row['fields'], LearningPlanImportFieldAliases::taskKeys()),
                'resolved' => $task,
            ];
        }

        $sources = array_merge($classRows, $studentRows);
        $student = $studentId ? $students->first(fn (User $user) => (int) $user->id === $studentId) : null;
        $identity = null;
        foreach ($studentRows as $row) {
            $identity = $row;
            if (($row['fields']['student'] ?? null) !== null) {
                break;
            }
        }
        $fields = $this->onlyKeys($identity['fields'] ?? ($classRows[0]['fields'] ?? []), LearningPlanImportFieldAliases::planKeys());
        if ($student instanceof User && ($fields['student'] ?? null) === null) {
            $fields['student'] = (string) $student->email;
        }
        if (($fields['class_name'] ?? null) === null) {
            foreach ($sources as $row) {
                if (($row['resolved']['class_name'] ?? null) !== null) {
                    $fields['class_name'] = $row['resolved']['class_name'];
                    break;
                }
            }
        }

        $activeTasks = array_values(array_filter($tasks, fn (array $task) => ! $task['skip']));
        if ($studentId === null) {
            $errors[] = 'Choose a student or a class.';
        }
        if ($activeTasks === []) {
            $errors[] = 'Add at least one task to this plan.';
        }
        foreach ($activeTasks as $task) {
            if ($task['errors'] !== []) {
                $errors[] = 'This plan was not saved because a task needs a correction.';
                break;
            }
        }

        $sequences = array_map(fn (array $row) => (int) $row['sequence'], $sources);

        return [
            'student_id' => $studentId,
            'student_name' => $student instanceof User ? (string) $student->name : null,
            'learning_group_id' => $classRows[0]['resolved']['learning_group_id'] ?? null,
            'sequence' => $sequences === [] ? 0 : min($sequences),
            'skip' => $sources !== [] && collect($sources)->every(fn (array $row) => (bool) $row['skip']),
            'confirm_overwrite' => collect($sources)->contains(fn (array $row) => (bool) $row['confirm_overwrite']),
            'allow_duplicate' => collect($sources)->contains(fn (array $row) => (bool) $row['allow_duplicate']),
            'errors' => array_values(array_unique($errors)),
            'warnings' => [],
            'fields' => $fields,
            'meta' => $meta,
            'tasks' => $tasks,
            'row_indexes' => array_values(array_map(fn (array $row) => $row['row_index'], $sources)),
            'existing_plan_id' => null,
            'overwrite_allowed' => false,
            'requires_confirmation' => false,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $errors
     * @return array{title: ?string, objective: ?string, requirements: ?string, cadence: ?string, starts_on: ?string, ends_on: ?string}
     */
    private function agreedMeta(array $rows, array &$errors): array
    {
        $meta = [
            'title' => null,
            'objective' => null,
            'requirements' => null,
            'cadence' => null,
            'starts_on' => null,
            'ends_on' => null,
        ];
        foreach ($rows as $row) {
            $plan = $row['resolved']['plan'];
            foreach ($meta as $key => $current) {
                $next = $plan[$key] ?? null;
                if ($next === null || $next === '') {
                    continue;
                }
                if ($current !== null && $current !== $next) {
                    $errors[] = 'Plan details do not match the other rows in this plan.';
                } else {
                    $meta[$key] = $next;
                }
            }
        }

        return $meta;
    }

    /**
     * @param  list<array<string, mixed>>  $plans
     */
    private function flagExisting(User $teacher, array &$plans): void
    {
        $studentIds = array_values(array_filter(array_map(fn (array $plan) => $plan['student_id'], $plans)));
        $saved = $studentIds === []
            ? collect()
            : LearningPlan::query()
                ->where('teacher_id', $teacher->id)
                ->whereIn('student_id', $studentIds)
                ->where('status', '!=', LearningPlanStatus::Archived->value)
                ->with(['items:id,learning_plan_id,item_status,teacher_assignment_id'])
                ->orderBy('id')
                ->get();

        foreach ($plans as &$plan) {
            $title = $this->fold($plan['meta']['title'] ?? null);
            $start = (string) ($plan['meta']['starts_on'] ?? '');
            $matches = $saved->filter(function (LearningPlan $existing) use ($plan, $title, $start) {
                return (int) $existing->student_id === (int) $plan['student_id']
                    && $this->fold($existing->title) === $title
                    && $existing->starts_on?->toDateString() === $start;
            })->values();
            if ($matches->isEmpty()) {
                continue;
            }
            $unsafe = $matches->contains(fn (LearningPlan $existing) => $this->planHasAssignedWork($existing));
            $plan['duplicate'] = true;
            $plan['existing_plan_id'] = (int) $matches->first()->id;
            if ($unsafe) {
                $plan['errors'][] = 'A plan with this title and start date already exists and already has assigned tasks. It was left unchanged.';
                $plan['overwrite_allowed'] = false;
            } else {
                $plan['overwrite_allowed'] = true;
                $plan['requires_confirmation'] = ! $plan['allow_duplicate'];
                $plan['warnings'][] = 'A plan with this title and start date already exists. Confirm before replacing the draft, or save it as an additional plan.';
            }
        }
        unset($plan);
    }

    /**
     * @param  list<array<string, mixed>>  $plans
     */
    private function flagOverlaps(User $teacher, array &$plans): void
    {
        $studentIds = array_values(array_filter(array_map(fn (array $plan) => $plan['student_id'], $plans)));
        $saved = $studentIds === []
            ? collect()
            : LearningPlan::query()
                ->where('teacher_id', $teacher->id)
                ->whereIn('student_id', $studentIds)
                ->where('status', '!=', LearningPlanStatus::Archived->value)
                ->get(['id', 'student_id', 'title', 'starts_on', 'ends_on']);

        foreach ($plans as $index => &$plan) {
            foreach ($plans as $otherIndex => $other) {
                if ($otherIndex <= $index || $plan['student_id'] === null || $plan['student_id'] !== $other['student_id']) {
                    continue;
                }
                if ($this->rangesOverlap($plan['meta'], $other['meta'])) {
                    $this->addOverlap($plan, (string) ($other['meta']['title'] ?? ''), (string) ($other['meta']['starts_on'] ?? ''), (string) ($other['meta']['ends_on'] ?? ''));
                    $this->addOverlap($plans[$otherIndex], (string) ($plan['meta']['title'] ?? ''), (string) ($plan['meta']['starts_on'] ?? ''), (string) ($plan['meta']['ends_on'] ?? ''));
                }
            }
            foreach ($saved as $existing) {
                if ((int) $existing->student_id !== (int) $plan['student_id']) {
                    continue;
                }
                $existingMeta = [
                    'title' => (string) $existing->title,
                    'starts_on' => $existing->starts_on?->toDateString(),
                    'ends_on' => $existing->ends_on?->toDateString(),
                ];
                if ($this->rangesOverlap($plan['meta'], $existingMeta)) {
                    $this->addOverlap($plan, (string) $existing->title, (string) $existingMeta['starts_on'], (string) $existingMeta['ends_on']);
                }
            }
        }
        unset($plan);
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function publish(array $plan): array
    {
        $blocking = array_values(array_filter(
            $plan['errors'],
            fn (string $error) => ! str_contains($error, 'assigned tasks'),
        ));
        $valid = $blocking === [] && ! $this->hasTaskErrors($plan) && $plan['student_id'] !== null && $this->activeTasks($plan) !== [];
        if ($this->hasUnsafeDuplicate($plan)) {
            $valid = false;
        }
        $requires = (bool) $plan['requires_confirmation'];
        $ready = $valid && ! $plan['skip'] && (! $requires || $plan['confirm_overwrite']);

        return [
            'skip' => (bool) $plan['skip'],
            'valid' => $valid,
            'ready' => $ready,
            'duplicate' => (bool) ($plan['duplicate'] ?? false),
            'requires_confirmation' => $requires,
            'overwrite_allowed' => (bool) $plan['overwrite_allowed'],
            'confirm_overwrite' => (bool) $plan['confirm_overwrite'],
            'allow_duplicate' => (bool) $plan['allow_duplicate'],
            'errors' => array_values(array_unique($plan['errors'])),
            'warnings' => array_values(array_unique($plan['warnings'])),
            'fields' => $plan['fields'],
            'resolved' => [
                'student_id' => $plan['student_id'],
                'student_name' => $plan['student_name'],
                'learning_group_id' => $plan['learning_group_id'],
                'existing_plan_id' => $plan['existing_plan_id'],
                'title' => $plan['meta']['title'],
                'learning_objective' => $plan['meta']['objective'],
                'learning_requirements' => $plan['meta']['requirements'],
                'cadence' => $plan['meta']['cadence'],
                'starts_on' => $plan['meta']['starts_on'],
                'ends_on' => $plan['meta']['ends_on'],
            ],
            'tasks' => array_map(function (array $task) {
                unset($task['sequence']);

                return $task;
            }, $plan['tasks']),
            'row_indexes' => $plan['row_indexes'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $prepared
     * @param  list<array<string, mixed>>  $plans
     */
    private function annotateRows(array &$prepared, array $plans): void
    {
        $related = [];
        foreach ($plans as $plan) {
            foreach ($plan['row_indexes'] as $rowIndex) {
                $related[(string) $rowIndex][] = $plan;
            }
        }

        foreach ($prepared as &$row) {
            $plansForRow = $related[(string) $row['row_index']] ?? [];
            $blocksRow = $plansForRow !== [] && collect($plansForRow)->every(
                fn (array $plan) => ! empty($plan['duplicate']) && empty($plan['ready']),
            );
            if ($blocksRow) {
                $row['valid'] = false;
                $row['duplicate'] = true;
                $unsafe = collect($plansForRow)->contains(fn (array $plan) => $this->hasUnsafeDuplicate($plan));
                $row['errors'][] = $unsafe
                    ? 'A plan with this title and start date already exists and already has assigned tasks. It was left unchanged.'
                    : 'A plan with this title and start date already exists. Confirm before replacing the draft, or save it as an additional plan.';
            }
            foreach ($plansForRow as $plan) {
                if ((int) ($row['resolved']['student_id'] ?? 0) !== (int) ($plan['resolved']['student_id'] ?? 0)
                    && $row['resolved']['student_id'] !== null) {
                    continue;
                }
                foreach ($plan['warnings'] as $warning) {
                    $row['warnings'][] = $warning;
                }
            }
            $row['errors'] = array_values(array_unique($row['errors']));
            $row['warnings'] = array_values(array_unique($row['warnings']));
        }
        unset($row);
    }

    private function planHasAssignedWork(LearningPlan $plan): bool
    {
        if ($plan->status !== LearningPlanStatus::Draft) {
            return true;
        }

        return $plan->items->contains(function ($item) {
            $status = $item->item_status instanceof LearningPlanItemStatus ? $item->item_status->value : (string) $item->item_status;

            return $status === LearningPlanItemStatus::Released->value || $item->teacher_assignment_id !== null;
        });
    }

    /**
     * @param  array{title?: ?string, starts_on?: ?string, ends_on?: ?string}  $left
     * @param  array{title?: ?string, starts_on?: ?string, ends_on?: ?string}  $right
     */
    private function rangesOverlap(array $left, array $right): bool
    {
        $leftStart = (string) ($left['starts_on'] ?? '');
        $leftEnd = (string) ($left['ends_on'] ?? '');
        $rightStart = (string) ($right['starts_on'] ?? '');
        $rightEnd = (string) ($right['ends_on'] ?? '');
        if ($leftStart === '' || $leftEnd === '' || $rightStart === '' || $rightEnd === '') {
            return false;
        }
        if ($this->fold($left['title'] ?? null) === $this->fold($right['title'] ?? null) && $leftStart === $rightStart) {
            return false;
        }

        return $leftStart <= $rightEnd && $rightStart <= $leftEnd;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function addOverlap(array &$plan, string $title, string $start, string $end): void
    {
        if ($title === '') {
            return;
        }
        $plan['warnings'][] = 'Overlaps "'.$title.'" ('.$start.' to '.$end.') for this student.';
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function hasTaskErrors(array $plan): bool
    {
        foreach ($this->activeTasks($plan) as $task) {
            if ($task['errors'] !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function hasUnsafeDuplicate(array $plan): bool
    {
        foreach ($plan['errors'] as $error) {
            if (str_contains($error, 'assigned tasks')) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return list<array<string, mixed>>
     */
    private function activeTasks(array $plan): array
    {
        return array_values(array_filter($plan['tasks'], fn (array $task) => empty($task['skip'])));
    }

    /**
     * @param  array<string, string|null>  $fields
     * @param  list<string>  $keys
     * @return array<string, string|null>
     */
    private function onlyKeys(array $fields, array $keys): array
    {
        $picked = [];
        foreach ($keys as $key) {
            $picked[$key] = $fields[$key] ?? null;
        }

        return $picked;
    }

    private function fold(?string $value): string
    {
        return mb_strtolower(trim((string) $value));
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
