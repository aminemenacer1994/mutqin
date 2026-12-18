<?php

namespace App\Support;

use App\Models\LearningPlanItem;
use App\Models\MemorisationProgress;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Services\Teacher\LearningPlanHomeworkSync;
use Illuminate\Support\Collection;

/**
 * Lesson defaults for one student. A classroom onboarding lesson preference is never read.
 */
final class TeacherStudentLessonContext
{
    /**
     * @param  list<int>  $studentIds
     * @return array<int, array<string, mixed>|null>
     */
    public static function forTeacher(User $teacher, array $studentIds): array
    {
        $studentIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $studentIds),
            static fn (int $id): bool => $id > 0,
        )));
        $contexts = [];
        foreach ($studentIds as $id) {
            $contexts[$id] = null;
        }
        if ($studentIds === []) {
            return $contexts;
        }

        /** @var Collection<int, TeacherAssignmentRecipient> $recipients */
        $recipients = TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $studentIds)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with('assignment:id,teacher_id,kind,activity,hifz_category,surah_number,ayah_start,ayah_end,recording_required')
            ->orderByDesc('id')
            ->get()
            ->unique('student_id');

        $planItems = LearningPlanItem::query()
            ->whereHas('plan', function ($query) use ($teacher, $studentIds) {
                $query->where('teacher_id', $teacher->id)
                    ->whereIn('student_id', $studentIds)
                    ->where('status', '!=', 'archived');
            })
            ->with('plan:id,student_id,teacher_id,status')
            ->orderByDesc('id')
            ->get();
        $planByStudent = [];
        foreach ($planItems as $item) {
            $studentId = (int) ($item->plan?->student_id ?? 0);
            if ($studentId < 1 || isset($planByStudent[$studentId])) {
                continue;
            }
            $planByStudent[$studentId] = $item;
        }

        $progressByStudent = MemorisationProgress::query()
            ->whereIn('user_id', $studentIds)
            ->whereIn('status', ['memorised', 'mastered', 'learning', 'reviewing'])
            ->orderByDesc('surah_number')
            ->orderByDesc('ayah_number')
            ->get(['user_id', 'surah_number', 'ayah_number', 'status'])
            ->unique('user_id')
            ->keyBy(fn (MemorisationProgress $row): int => (int) $row->user_id);

        $sync = app(LearningPlanHomeworkSync::class);

        foreach ($studentIds as $studentId) {
            $recipient = $recipients->first(fn (TeacherAssignmentRecipient $row): bool => (int) $row->student_id === $studentId);
            $assignment = $recipient?->assignment;
            $planItem = $planByStudent[$studentId] ?? null;
            $progress = $progressByStudent->get($studentId);
            $context = self::compose(
                $assignment instanceof TeacherAssignment ? $assignment : null,
                $planItem instanceof LearningPlanItem ? $planItem : null,
                $progress instanceof MemorisationProgress ? $progress : null,
            );
            $planPrefill = $sync->nextPrefill($teacher, $studentId);
            $hasOpenAssignment = $sync->studentHasOpenAssignment($teacher, $studentId);
            if ($planPrefill !== null && ! $hasOpenAssignment) {
                $context = self::fromPlanPrefill($planPrefill);
            } elseif (is_array($context) && $planPrefill !== null) {
                $context['plan_prefill'] = $planPrefill;
                $context['has_open_assignment'] = $hasOpenAssignment;
            } elseif (is_array($context)) {
                $context['has_open_assignment'] = $hasOpenAssignment;
            }
            $contexts[$studentId] = $context;
        }

        return $contexts;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function compose(?TeacherAssignment $assignment, ?LearningPlanItem $planItem, ?MemorisationProgress $progress): ?array
    {
        $source = null;
        $activity = null;
        $kind = null;
        $category = null;
        $recording = null;
        $surah = null;
        $start = null;
        $end = null;

        if ($assignment instanceof TeacherAssignment) {
            $source = 'assignment';
            $activity = self::stringOrNull($assignment->activity);
            $kind = $assignment->kind instanceof \BackedEnum ? $assignment->kind->value : self::stringOrNull($assignment->kind);
            $category = self::stringOrNull($assignment->hifz_category);
            $recording = (bool) $assignment->recording_required;
            $surah = (int) $assignment->surah_number;
            $start = (int) $assignment->ayah_start;
            $end = (int) $assignment->ayah_end;
        } elseif ($planItem instanceof LearningPlanItem) {
            $source = 'plan';
            $activity = self::stringOrNull($planItem->activity);
            $kind = self::stringOrNull($planItem->kind);
            $category = self::stringOrNull($planItem->hifz_category);
            $recording = $kind === 'ai_recite';
            $surah = (int) $planItem->surah_number;
            $start = (int) $planItem->ayah_start;
            $end = (int) $planItem->ayah_end;
        }

        if ($progress instanceof MemorisationProgress) {
            $passage = self::progressPassage($progress);
            if ($passage !== null) {
                $source = $source === null ? 'progress' : $source;
                $surah = $passage['surah_number'];
                $start = $passage['ayah_start'];
                $end = $passage['ayah_end'];
            }
        }

        if ($source === null || $surah === null || $surah < 1) {
            return null;
        }

        $taskType = self::taskType($activity, $kind, $category);

        return [
            'task_type' => $taskType,
            'activity' => $activity,
            'kind' => $kind ?: ($taskType === 'tajweed' || $taskType === 'recitation_check' ? 'ai_recite' : 'practice'),
            'hifz_category' => $category,
            'recording_required' => (bool) $recording,
            'surah_number' => $surah,
            'ayah_start' => max(1, (int) $start),
            'ayah_end' => max(max(1, (int) $start), (int) $end),
            'source' => $source,
        ];
    }

    /**
     * @param  array<string, mixed>  $prefill
     * @return array<string, mixed>
     */
    private static function fromPlanPrefill(array $prefill): array
    {
        return [
            'task_type' => $prefill['task_type'] ?? null,
            'activity' => $prefill['activity'] ?? null,
            'kind' => $prefill['kind'] ?? 'practice',
            'hifz_category' => $prefill['hifz_category'] ?? null,
            'recording_required' => (bool) ($prefill['recording_required'] ?? false),
            'surah_number' => (int) ($prefill['surah_number'] ?? 0),
            'ayah_start' => max(1, (int) ($prefill['ayah_start'] ?? 1)),
            'ayah_end' => max(max(1, (int) ($prefill['ayah_start'] ?? 1)), (int) ($prefill['ayah_end'] ?? 1)),
            'repetition_target' => $prefill['repetition_target'] ?? null,
            'due_on' => $prefill['due_on'] ?? null,
            'instructions' => $prefill['instructions'] ?? null,
            'learning_plan_id' => $prefill['learning_plan_id'] ?? null,
            'learning_plan_item_id' => $prefill['learning_plan_item_id'] ?? null,
            'source' => 'plan',
            'plan_prefill' => $prefill,
            'has_open_assignment' => false,
        ];
    }

    /**
     * @return array{surah_number: int, ayah_start: int, ayah_end: int}|null
     */
    private static function progressPassage(MemorisationProgress $progress): ?array
    {
        $surah = (int) $progress->surah_number;
        $ayah = (int) $progress->ayah_number;
        if ($surah < 1 || $ayah < 1) {
            return null;
        }
        $count = QuranMetadata::ayahCount($surah) ?? $ayah;
        $count = max(1, $count);
        $ayah = min($ayah, $count);
        $status = (string) $progress->status;
        if (in_array($status, ['memorised', 'mastered'], true) && $ayah < $count) {
            $ayah++;
        }

        return [
            'surah_number' => $surah,
            'ayah_start' => $ayah,
            'ayah_end' => $ayah,
        ];
    }

    private static function taskType(?string $activity, ?string $kind, ?string $category): ?string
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

    private static function stringOrNull(mixed $value): ?string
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
