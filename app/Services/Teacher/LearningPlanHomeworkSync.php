<?php

namespace App\Services\Teacher;

use App\Enums\AssignmentStatus;
use App\Enums\LearningPlanItemStatus;
use App\Enums\LearningPlanStatus;
use App\Models\LearningPlan;
use App\Models\LearningPlanItem;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Support\HomeworkTrack;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Match teacher homework to learning-plan items without double counting.
 * Memorisation and revision stay on separate tracks.
 */
class LearningPlanHomeworkSync
{
    /**
     * Next unreleased assigned item on the student's active plan.
     *
     * @return array<string, mixed>|null
     */
    public function nextPrefill(User $teacher, int $studentId): ?array
    {
        $item = $this->nextPlannedItem($teacher, $studentId);
        if (! $item instanceof LearningPlanItem) {
            return null;
        }

        $activity = $this->stringOrNull($item->activity);
        $kind = $this->stringOrNull($item->kind);
        $category = $this->stringOrNull($item->hifz_category);
        $dueOn = $item->due_on?->toDateString();
        if ($dueOn !== null && $dueOn < today()->toDateString()) {
            $dueOn = today()->toDateString();
        }

        return [
            'learning_plan_id' => (int) $item->learning_plan_id,
            'learning_plan_item_id' => (int) $item->id,
            'task_type' => $this->taskType($activity, $kind, $category),
            'activity' => $activity,
            'kind' => $kind ?: 'practice',
            'hifz_category' => $category,
            'recording_required' => in_array($activity, ['hifz', 'tajweed'], true) || $kind === 'ai_recite',
            'surah_number' => (int) $item->surah_number,
            'ayah_start' => (int) $item->ayah_start,
            'ayah_end' => (int) $item->ayah_end,
            'repetition_target' => $item->repetition_target ? (int) $item->repetition_target : null,
            'due_on' => $dueOn,
            'instructions' => $this->stringOrNull($item->instructions),
        ];
    }

    public function studentHasOpenAssignment(User $teacher, int $studentId): bool
    {
        return TeacherAssignmentRecipient::query()
            ->where('student_id', $studentId)
            ->whereNotIn('status', [
                AssignmentStatus::Completed->value,
                AssignmentStatus::Cancelled->value,
            ])
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->exists();
    }

    public function linkOpenAssignment(User $teacher, TeacherAssignment $assignment): void
    {
        DB::transaction(function () use ($teacher, $assignment) {
            $this->linkAssignment($teacher, $assignment->fresh('recipients') ?? $assignment, false);
        });
    }

    public function linkApprovedAssignment(User $teacher, TeacherAssignment $assignment): void
    {
        $this->linkAssignment($teacher, $assignment, true);
    }

    public function existingOpenAssignmentForItem(User $teacher, LearningPlan $plan, LearningPlanItem $item): ?TeacherAssignment
    {
        $recipients = TeacherAssignmentRecipient::query()
            ->where('student_id', $plan->student_id)
            ->whereNotIn('status', [
                AssignmentStatus::Completed->value,
                AssignmentStatus::Cancelled->value,
            ])
            ->whereHas('assignment', function ($query) use ($teacher, $item) {
                $query->where('teacher_id', $teacher->id)
                    ->where('surah_number', (int) $item->surah_number)
                    ->where('ayah_start', (int) $item->ayah_start)
                    ->where('ayah_end', (int) $item->ayah_end);
            })
            ->with('assignment.recipients')
            ->orderByDesc('id')
            ->get();

        foreach ($recipients as $recipient) {
            $assignment = $recipient->assignment;
            if (! $assignment instanceof TeacherAssignment) {
                continue;
            }
            if ($assignment->recipients->count() !== 1) {
                continue;
            }
            if (! $this->tracksMatch($assignment, $item)) {
                continue;
            }
            $linkedItemId = (int) ($assignment->learning_plan_item_id ?? 0);
            if ($linkedItemId > 0 && $linkedItemId !== (int) $item->id) {
                continue;
            }

            return $assignment;
        }

        return null;
    }

    private function linkAssignment(User $teacher, TeacherAssignment $assignment, bool $approved): void
    {
        $assignment->loadMissing('recipients');
        if ((int) $assignment->teacher_id !== (int) $teacher->id) {
            return;
        }
        if ($assignment->recipients->count() !== 1) {
            return;
        }

        /** @var TeacherAssignmentRecipient $recipient */
        $recipient = $assignment->recipients->first();
        $studentId = (int) $recipient->student_id;
        if ($studentId < 1) {
            return;
        }

        if ((int) ($assignment->learning_plan_item_id ?? 0) > 0) {
            $this->ensureItemPointsAtAssignment($assignment);

            return;
        }

        $item = $this->matchingItem($teacher, $studentId, $assignment);
        if (! $item instanceof LearningPlanItem) {
            return;
        }

        $assignment->forceFill([
            'learning_plan_id' => $item->learning_plan_id,
            'learning_plan_item_id' => $item->id,
        ])->save();

        $item->forceFill([
            'teacher_assignment_id' => $assignment->id,
            'item_status' => LearningPlanItemStatus::Released->value,
        ])->save();

        if ($approved) {
            $assignment->refresh();
        }
    }

    private function ensureItemPointsAtAssignment(TeacherAssignment $assignment): void
    {
        $itemId = (int) ($assignment->learning_plan_item_id ?? 0);
        if ($itemId < 1) {
            return;
        }

        $item = LearningPlanItem::query()->whereKey($itemId)->lockForUpdate()->first();
        if (! $item instanceof LearningPlanItem) {
            return;
        }
        if ((int) ($item->teacher_assignment_id ?? 0) === (int) $assignment->id) {
            return;
        }
        if ($item->teacher_assignment_id) {
            return;
        }

        $item->forceFill([
            'teacher_assignment_id' => $assignment->id,
            'item_status' => LearningPlanItemStatus::Released->value,
        ])->save();
    }

    private function matchingItem(User $teacher, int $studentId, TeacherAssignment $assignment): ?LearningPlanItem
    {
        $plans = LearningPlan::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $studentId)
            ->whereIn('status', [LearningPlanStatus::Active->value, LearningPlanStatus::Paused->value])
            ->orderByRaw("case status when 'active' then 0 else 1 end")
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        foreach ($plans as $plan) {
            $items = LearningPlanItem::query()
                ->where('learning_plan_id', $plan->id)
                ->where('origin', 'assigned')
                ->where('item_status', '!=', LearningPlanItemStatus::Skipped->value)
                ->where('surah_number', (int) $assignment->surah_number)
                ->where('ayah_start', (int) $assignment->ayah_start)
                ->where('ayah_end', (int) $assignment->ayah_end)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $match = $this->firstCompatibleItem($items, $assignment);
            if ($match instanceof LearningPlanItem) {
                return $match;
            }
        }

        return null;
    }

    /**
     * @param  Collection<int, LearningPlanItem>  $items
     */
    private function firstCompatibleItem(Collection $items, TeacherAssignment $assignment): ?LearningPlanItem
    {
        foreach ($items as $item) {
            if (! $this->tracksMatch($assignment, $item)) {
                continue;
            }

            $linkedId = (int) ($item->teacher_assignment_id ?? 0);
            if ($linkedId === (int) $assignment->id) {
                return $item;
            }
            if ($linkedId > 0) {
                continue;
            }
            $status = $item->item_status instanceof LearningPlanItemStatus
                ? $item->item_status
                : LearningPlanItemStatus::tryFrom((string) $item->item_status);
            if (! in_array($status, [LearningPlanItemStatus::Planned, LearningPlanItemStatus::Paused, LearningPlanItemStatus::Released], true)) {
                continue;
            }

            return $item;
        }

        return null;
    }

    private function tracksMatch(TeacherAssignment $assignment, LearningPlanItem $item): bool
    {
        $assignmentActivity = $this->stringOrNull($assignment->activity);
        $itemActivity = $this->stringOrNull($item->activity);
        $assignmentTrack = HomeworkTrack::resolve($assignmentActivity, $this->stringOrNull($assignment->hifz_category));
        $itemTrack = HomeworkTrack::resolve($itemActivity, $this->stringOrNull($item->hifz_category));

        $assignmentRevision = HomeworkTrack::isRevision($assignmentActivity, $assignmentTrack);
        $itemRevision = HomeworkTrack::isRevision($itemActivity, $itemTrack);
        if ($assignmentRevision !== $itemRevision) {
            return false;
        }

        if ($assignmentTrack !== null && $itemTrack !== null) {
            return $assignmentTrack === $itemTrack;
        }

        return $assignmentActivity === null
            || $itemActivity === null
            || $assignmentActivity === $itemActivity;
    }

    private function nextPlannedItem(User $teacher, int $studentId): ?LearningPlanItem
    {
        $plan = LearningPlan::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $studentId)
            ->where('status', LearningPlanStatus::Active->value)
            ->orderByDesc('id')
            ->first();
        if (! $plan instanceof LearningPlan) {
            return null;
        }

        return LearningPlanItem::query()
            ->where('learning_plan_id', $plan->id)
            ->where('origin', 'assigned')
            ->whereNull('teacher_assignment_id')
            ->whereIn('item_status', [
                LearningPlanItemStatus::Planned->value,
                LearningPlanItemStatus::Paused->value,
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first();
    }

    private function taskType(?string $activity, ?string $kind, ?string $category): ?string
    {
        if ($activity === 'examination') {
            return 'hifz_examination';
        }
        if (in_array($activity, ['nazra', 'hifz', 'tajweed', 'revision'], true)) {
            return $activity;
        }
        if ($kind === 'ai_recite') {
            return 'recitation_check';
        }
        if ($kind === 'practice' && $category === 'sabaq') {
            return 'hifz';
        }
        if ($kind === 'practice' && in_array($category, ['sabqi', 'manzil'], true)) {
            return 'revision';
        }

        return null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        if ($value instanceof \BackedEnum) {
            $value = $value->value;
        }
        if (! is_string($value)) {
            return null;
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }
}
