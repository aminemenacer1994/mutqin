<?php

namespace App\Services\Organisations;

use App\Models\LearningGroup;
use App\Models\StudentImportBatch;
use App\Models\User;
use App\Support\Registration\OrganisationName;
use Illuminate\Support\Collection;

/**
 * Maps an optional class column onto a class this teacher already teaches.
 * A blank class, or a name that is not one of those classes, stays on the
 * class selected for the import so new students still join that class.
 */
final class StudentImportClassResolver
{
    /**
     * @var array<int, Collection<int, int>>
     */
    private array $managedIds = [];

    /**
     * @var array<string, LearningGroup|null>
     */
    private array $groups = [];

    public function __construct(private readonly StudentAccessAuthorizer $access) {}

    /**
     * @return array{group: LearningGroup|null, error: string|null, warning: string|null}
     */
    public function resolve(User $teacher, StudentImportBatch $batch, ?string $className): array
    {
        $requested = trim((string) $className);
        $managed = $this->managedIds($teacher);
        $selected = $this->selectedGroup($batch, $managed);

        if ($requested === '') {
            if (! $selected instanceof LearningGroup) {
                return ['group' => null, 'error' => 'You cannot import students into this class.', 'warning' => null];
            }

            return ['group' => $selected, 'error' => null, 'warning' => null];
        }

        $canonical = OrganisationName::canonical($requested);
        $group = $this->remember('class:'.$batch->organisation_id.':'.$canonical, function () use ($batch, $canonical): ?LearningGroup {
            $group = LearningGroup::query()
                ->where('organisation_id', $batch->organisation_id)
                ->where('name_canonical', $canonical)
                ->first();

            return $group instanceof LearningGroup ? $group : null;
        });

        if ($group instanceof LearningGroup && $managed->contains((int) $group->id)) {
            return ['group' => $group, 'error' => null, 'warning' => null];
        }

        if ($selected instanceof LearningGroup) {
            return [
                'group' => $selected,
                'error' => null,
                'warning' => $requested.' is not a class you teach. This student will be added to '.$selected->name.'.',
            ];
        }

        return ['group' => null, 'error' => 'Class was not found among the classes you teach.', 'warning' => null];
    }

    /**
     * @param  Collection<int, int>  $managed
     */
    private function selectedGroup(StudentImportBatch $batch, Collection $managed): ?LearningGroup
    {
        $group = $this->remember('batch:'.$batch->id, function () use ($batch): ?LearningGroup {
            $group = LearningGroup::query()->find($batch->learning_group_id);

            return $group instanceof LearningGroup ? $group : null;
        });

        if (! $group instanceof LearningGroup
            || (int) $group->organisation_id !== (int) $batch->organisation_id
            || ! $managed->contains((int) $group->id)) {
            return null;
        }

        return $group;
    }

    /**
     * @return Collection<int, int>
     */
    private function managedIds(User $teacher)
    {
        $key = (int) $teacher->id;
        if (! isset($this->managedIds[$key])) {
            $this->managedIds[$key] = $this->access->teacherGroupIds($teacher);
        }

        return $this->managedIds[$key];
    }

    private function remember(string $key, callable $resolve): ?LearningGroup
    {
        if (! array_key_exists($key, $this->groups)) {
            $group = $resolve();
            $this->groups[$key] = $group instanceof LearningGroup ? $group : null;
        }

        return $this->groups[$key];
    }
}
