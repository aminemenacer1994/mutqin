<?php

namespace App\Services\Teacher\LearningPlanImport;

use App\Enums\LearningPlanItemStatus;
use App\Enums\LearningPlanStatus;
use App\Models\LearningPlan;
use App\Models\User;
use App\Services\Teacher\LearningPlanService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Saves each reviewed learning plan in its own transaction.
 * Imported tasks stay planned until a teacher activates the plan, and activation never marks them complete.
 */
final class LearningPlanImportCommitService
{
    public function __construct(
        private readonly LearningPlanImportPreviewService $preview,
        private readonly LearningPlanService $plans,
    ) {}

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{created: int, skipped: int, failed: int, plans: list<array<string, mixed>>, rows: list<array<string, mixed>>}
     */
    public function commit(User $teacher, array $rows, bool $activate = true): array
    {
        $preview = $this->preview->preview($teacher, $rows);
        $created = 0;
        $skipped = 0;
        $failed = 0;
        $results = [];
        /** @var array<string, string> $rowStatus */
        $rowStatus = [];

        foreach ($preview['plans'] as $plan) {
            $decision = $this->decide($plan);
            if ($decision === 'skip') {
                $skipped++;
                $results[] = $this->planResult($plan, 'skipped', null);
                $this->markRows($rowStatus, $plan, 'skipped');

                continue;
            }
            if ($decision === 'invalid') {
                $failed++;
                $results[] = $this->planResult($plan, 'invalid', null);
                $this->markRows($rowStatus, $plan, 'invalid');

                continue;
            }

            try {
                $saved = $decision === 'replace'
                    ? $this->replace($teacher, $plan, $activate)
                    : $this->create($teacher, $plan, $activate);
                if (! $saved instanceof LearningPlan) {
                    $failed++;
                    $plan['errors'][] = 'A plan with this title and start date already exists and already has assigned tasks. It was left unchanged.';
                    $results[] = $this->planResult($plan, 'failed', null);
                    $this->markRows($rowStatus, $plan, 'failed');

                    continue;
                }
                $created++;
                $results[] = $this->planResult($plan, 'created', $saved);
                $this->markRows($rowStatus, $plan, 'created');
            } catch (ValidationException $exception) {
                $failed++;
                $message = collect($exception->errors())->flatten()->first();
                $plan['errors'][] = is_string($message) && $message !== '' ? $message : 'This plan could not be saved.';
                $results[] = $this->planResult($plan, 'failed', null);
                $this->markRows($rowStatus, $plan, 'failed');
            } catch (Throwable) {
                $failed++;
                $plan['errors'][] = 'This plan could not be saved. Try again.';
                $results[] = $this->planResult($plan, 'failed', null);
                $this->markRows($rowStatus, $plan, 'failed');
            }
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'failed' => $failed,
            'plans' => $results,
            'rows' => $this->rowResults($preview['rows'], $rowStatus),
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function decide(array $plan): string
    {
        if (! empty($plan['skip'])) {
            return 'skip';
        }
        if (! $this->tasksOk($plan)) {
            return 'invalid';
        }
        if (! empty($plan['confirm_overwrite']) && ! empty($plan['overwrite_allowed']) && empty($plan['allow_duplicate'])) {
            return 'replace';
        }
        if (! empty($plan['allow_duplicate']) && $this->onlyDuplicateErrors($plan)) {
            return 'create';
        }
        if (! empty($plan['ready'])) {
            return 'create';
        }
        if (! empty($plan['requires_confirmation'])) {
            return 'skip';
        }

        return 'invalid';
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function create(User $teacher, array $plan, bool $activate): LearningPlan
    {
        $saved = $this->plans->createPlan($teacher, $this->payload($plan, ! empty($plan['allow_duplicate'])));
        if (! $activate) {
            return $saved;
        }

        return $this->activateOrKeepDraft($teacher, $saved);
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function replace(User $teacher, array $plan, bool $activate): ?LearningPlan
    {
        $saved = DB::transaction(function () use ($teacher, $plan) {
            $existingId = $plan['resolved']['existing_plan_id'] ?? null;
            $query = LearningPlan::query()
                ->where('teacher_id', $teacher->id)
                ->where('student_id', (int) $plan['resolved']['student_id'])
                ->whereRaw('lower(title) = ?', [mb_strtolower(trim((string) $plan['resolved']['title']))])
                ->whereDate('starts_on', (string) $plan['resolved']['starts_on'])
                ->where('status', LearningPlanStatus::Draft->value)
                ->orderBy('id')
                ->lockForUpdate();
            if ($existingId) {
                $query->where('id', (int) $existingId);
            }
            $existing = $query->first();
            if (! $existing instanceof LearningPlan || $this->lockedPlanHasAssignedWork($existing)) {
                return null;
            }

            $existing->items()->delete();
            $existing->forceFill([
                'title' => (string) $plan['resolved']['title'],
                'cadence' => (string) $plan['resolved']['cadence'],
                'starts_on' => (string) $plan['resolved']['starts_on'],
                'ends_on' => (string) $plan['resolved']['ends_on'],
                'notes' => $plan['resolved']['learning_requirements'],
                'student_goal' => $plan['resolved']['learning_objective'],
                'status' => LearningPlanStatus::Draft->value,
            ])->save();
            foreach ($this->items($plan) as $index => $item) {
                $this->plans->addItem($teacher, $existing, $item, $index);
            }

            return $existing->fresh(['student:id,name', 'items']);
        });

        if (! $saved instanceof LearningPlan || ! $activate) {
            return $saved;
        }

        return $this->activateOrKeepDraft($teacher, $saved);
    }

    private function activateOrKeepDraft(User $teacher, LearningPlan $plan): LearningPlan
    {
        try {
            return $this->plans->activate($teacher, $plan);
        } catch (ValidationException $exception) {
            $message = collect($exception->errors())->flatten()->implode(' ');
            if (! str_contains($message, 'current active plan')) {
                throw $exception;
            }

            return $plan->fresh(['student:id,name', 'items']) ?? $plan;
        }
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function payload(array $plan, bool $allowDuplicate): array
    {
        return [
            'student_id' => (int) $plan['resolved']['student_id'],
            'title' => (string) $plan['resolved']['title'],
            'cadence' => (string) $plan['resolved']['cadence'],
            'starts_on' => (string) $plan['resolved']['starts_on'],
            'ends_on' => (string) $plan['resolved']['ends_on'],
            'notes' => $plan['resolved']['learning_requirements'],
            'student_goal' => $plan['resolved']['learning_objective'],
            'items' => $this->items($plan),
            'activate' => false,
            'allow_duplicate' => $allowDuplicate,
        ];
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return list<array<string, mixed>>
     */
    private function items(array $plan): array
    {
        $items = [];
        foreach ($plan['tasks'] as $task) {
            if (! empty($task['skip']) || ! empty($task['errors']) || ! is_array($task['resolved'] ?? null)) {
                continue;
            }
            $resolved = $task['resolved'];
            $items[] = [
                'activity' => $resolved['activity'],
                'hifz_category' => $resolved['hifz_category'] ?: 'sabaq',
                'surah_number' => $resolved['surah_number'],
                'ayah_start' => $resolved['ayah_start'],
                'ayah_end' => $resolved['ayah_end'],
                'due_on' => $resolved['due_on'],
                'instructions' => $resolved['instructions'],
                'priority' => $resolved['priority'] ?: 'normal',
                'origin' => 'assigned',
                'repetition_target' => $resolved['repetition_target'],
            ];
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function tasksOk(array $plan): bool
    {
        if (empty($plan['resolved']['student_id']) || empty($plan['resolved']['title']) || empty($plan['resolved']['cadence'])) {
            return false;
        }
        $active = array_values(array_filter($plan['tasks'], fn (array $task) => empty($task['skip'])));
        if ($active === []) {
            return false;
        }
        foreach ($active as $task) {
            if (! empty($task['errors'])) {
                return false;
            }
        }
        foreach ($plan['errors'] as $error) {
            if (! str_contains((string) $error, 'assigned tasks') && ! str_contains((string) $error, 'Confirm before replacing')) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $plan
     */
    private function onlyDuplicateErrors(array $plan): bool
    {
        if ($plan['errors'] === []) {
            return true;
        }
        foreach ($plan['errors'] as $error) {
            if (! str_contains((string) $error, 'assigned tasks')) {
                return false;
            }
        }

        return true;
    }

    private function lockedPlanHasAssignedWork(LearningPlan $plan): bool
    {
        return $plan->items()
            ->where(function ($query) {
                $query->where('item_status', LearningPlanItemStatus::Released->value)
                    ->orWhereNotNull('teacher_assignment_id');
            })
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    private function planResult(array $plan, string $status, ?LearningPlan $saved): array
    {
        return [
            'status' => $status,
            'learning_plan_id' => $saved?->id,
            'student_id' => $plan['resolved']['student_id'] ?? null,
            'errors' => array_values($plan['errors'] ?? []),
            'warnings' => $saved && $saved->status === LearningPlanStatus::Draft && $status === 'created'
                ? array_values(array_unique(array_merge($plan['warnings'] ?? [], [])))
                : array_values($plan['warnings'] ?? []),
            'resolved' => $plan['resolved'],
        ];
    }

    /**
     * @param  array<string, string>  $rowStatus
     * @param  array<string, mixed>  $plan
     */
    private function markRows(array &$rowStatus, array $plan, string $status): void
    {
        foreach ($plan['row_indexes'] ?? [] as $rowIndex) {
            $key = (string) $rowIndex;
            $current = $rowStatus[$key] ?? null;
            if ($current === 'created' || $status === 'created') {
                $rowStatus[$key] = 'created';
            } elseif ($current === null || $current === 'skipped') {
                $rowStatus[$key] = $status;
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, string>  $rowStatus
     * @return list<array<string, mixed>>
     */
    private function rowResults(array $rows, array $rowStatus): array
    {
        $results = [];
        foreach ($rows as $row) {
            $status = $rowStatus[(string) $row['row_index']] ?? (! empty($row['skip']) ? 'skipped' : 'invalid');
            $results[] = [
                'row_index' => $row['row_index'],
                'status' => $status,
                'skip' => (bool) ($row['skip'] ?? false),
                'duplicate' => (bool) ($row['duplicate'] ?? false),
                'errors' => array_values($row['errors'] ?? []),
                'warnings' => array_values($row['warnings'] ?? []),
                'fields' => $row['fields'] ?? [],
                'resolved' => $row['resolved'] ?? [],
            ];
        }

        return $results;
    }
}
