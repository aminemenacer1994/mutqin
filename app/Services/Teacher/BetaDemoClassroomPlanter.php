<?php

namespace App\Services\Teacher;

use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LearningPlanItemStatus;
use App\Enums\LearningPlanStatus;
use App\Enums\TeacherNoteKind;
use App\Models\AiReciteAttempt;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\LearningPlanItem;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationProgress;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAttendanceRecord;
use App\Models\TeacherNote;
use App\Models\User;
use App\Services\Memorisation\RecitationScoringThresholds;
use App\Support\QuranMetadata;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Rich fictional classroom for private beta teacher onboarding.
 */
final class BetaDemoClassroomPlanter
{
    public const MARKER = TeacherOnboardingMigration::DEMO_MARKER;

    public const MIN_PLAN_ASSIGNMENTS = 5;

    public const MIN_PROGRESS_CHECKS = 5;

    public const MIN_ATTENDANCE = 5;

    public const MIN_LEARNING_PLANS = 3;

    public const MIN_MEMORISATION_PROGRESS = 5;

    /** Six desk states per sample student (includes two submitted showcases per student). */
    public const MIN_HOMEWORK = 6;

    /** Bump when demo homework slot ids or counts change (triggers rebuild on next dashboard seed). */
    public const HOMEWORK_SCHEMA_VERSION = 2;

    /**
     * @var list<string>
     */
    private const LEGACY_HOMEWORK_SLOT_MARKERS = [
        ' · todo-',
        ' · done-',
        ' · progress-',
    ];

    /**
     * Recognisable submitted rows for the assignments review filter.
     *
     * @var list<array{surah: int, from: int, to: int}>
     */
    private const SUBMITTED_SHOWCASE = [
        ['surah' => 1, 'from' => 1, 'to' => 7],
        ['surah' => 108, 'from' => 1, 'to' => 3],
        ['surah' => 112, 'from' => 1, 'to' => 4],
        ['surah' => 113, 'from' => 1, 'to' => 5],
        ['surah' => 114, 'from' => 1, 'to' => 6],
    ];

    /**
     * @var list<array{surah: int, from: int, to: int}>
     */
    private const RANGES = [
        ['surah' => 1, 'from' => 1, 'to' => 7],
        ['surah' => 112, 'from' => 1, 'to' => 4],
        ['surah' => 113, 'from' => 1, 'to' => 5],
        ['surah' => 114, 'from' => 1, 'to' => 6],
        ['surah' => 108, 'from' => 1, 'to' => 3],
    ];

    private const ACTIVITIES = ['nazra', 'hifz', 'tajweed', 'revision'];

    private ?bool $supportsAssignmentActivity = null;

    private ?bool $supportsAssignmentHifzCategory = null;

    private ?bool $supportsAssignmentRecordingRequired = null;

    /** @var array<int, list<string>> */
    private array $homeworkFeedbacksByStudentIndex = [];

    /** @var array<string, true> */
    private array $existingPlanMarkers = [];

    /** @var array<string, true> */
    private array $existingAssessmentKeys = [];

    /** @var array<int, int> */
    private array $memorisationProgressCountsByUser = [];

    /** @var array<string, true> */
    private array $existingAttendanceKeys = [];

    /** @var array<string, true> */
    private array $existingNoteBodies = [];

    /** @var array<int, string> */
    private array $surahNameCache = [];

    /**
     * @param  iterable<int, User>|Collection<int, User>  $students
     */
    public function plantClassroom(User $teacher, LearningGroup $group, iterable $students): void
    {
        if ($teacher->organisation_id === null) {
            return;
        }

        /** @var array<int, User> $indexed */
        $indexed = [];
        foreach ($students as $studentIndex => $student) {
            if ($student instanceof User) {
                $indexed[(int) $studentIndex] = $student;
            }
        }

        if ($indexed === []) {
            return;
        }

        $this->resetSeedContext();
        $this->warmSeedContext($teacher, $indexed);
        $this->pruneDemoHomeworkRecordingNotes($teacher);
        $this->pruneDuplicateDemoHomeworkForClassroom($teacher, array_values($indexed));

        Model::withoutEvents(function () use ($teacher, $group, $indexed): void {
            DB::transaction(function () use ($teacher, $group, $indexed): void {
                foreach ($indexed as $studentIndex => $student) {
                    $this->plantSeeds($teacher, $student, $group, (int) $studentIndex);
                }
            });
        });

        $this->resetSeedContext();
    }

    public function plant(User $teacher, User $student, LearningGroup $group, int $studentIndex): void
    {
        if ($teacher->organisation_id === null) {
            return;
        }

        $this->resetSeedContext();
        $this->warmSeedContext($teacher, [$studentIndex => $student]);
        $this->pruneDuplicateDemoHomework($teacher, $student, $studentIndex);

        Model::withoutEvents(function () use ($teacher, $student, $group, $studentIndex): void {
            $this->plantSeeds($teacher, $student, $group, $studentIndex);
        });

        $this->resetSeedContext();
    }

    private function plantSeeds(User $teacher, User $student, LearningGroup $group, int $studentIndex): void
    {
        $this->seedHomework($teacher, $student, $group, $studentIndex);
        $this->seedLearningPlans($teacher, $student, $studentIndex);
        $this->seedProgressChecks($student, $studentIndex);
        $this->seedMemorisationProgress($student, $studentIndex);
        $this->seedAttendance($teacher, $student, $group, $studentIndex);
        $this->seedWelcomeMessage($teacher, $student, $studentIndex);
        $this->seedFollowUpMessage($teacher, $student, $studentIndex);
    }

    private function resetSeedContext(): void
    {
        $this->supportsAssignmentActivity = null;
        $this->supportsAssignmentHifzCategory = null;
        $this->supportsAssignmentRecordingRequired = null;
        $this->homeworkFeedbacksByStudentIndex = [];
        $this->existingPlanMarkers = [];
        $this->existingAssessmentKeys = [];
        $this->memorisationProgressCountsByUser = [];
        $this->existingAttendanceKeys = [];
        $this->existingNoteBodies = [];
    }

    /**
     * @param  array<int, User>  $studentsByIndex
     */
    private function warmSeedContext(User $teacher, array $studentsByIndex): void
    {
        if ($this->supportsAssignmentActivity === null) {
            $this->supportsAssignmentActivity = Schema::hasColumn('teacher_assignments', 'activity');
            $this->supportsAssignmentHifzCategory = Schema::hasColumn('teacher_assignments', 'hifz_category');
            $this->supportsAssignmentRecordingRequired = Schema::hasColumn('teacher_assignments', 'recording_required');
        }

        foreach (TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->where('feedback', 'like', self::MARKER.' · homework ·%')
            ->pluck('feedback') as $feedback) {
            $text = (string) $feedback;
            if (preg_match('/· homework · (\d+) · /', $text, $match) === 1) {
                $this->homeworkFeedbacksByStudentIndex[(int) $match[1]][] = $text;
            }
        }

        $studentIds = array_values(array_map(static fn (User $student): int => (int) $student->id, $studentsByIndex));
        if ($studentIds === []) {
            return;
        }

        foreach (LearningPlan::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('student_id', $studentIds)
            ->where('notes', 'like', self::MARKER.' · plan ·%')
            ->get(['student_id', 'notes']) as $plan) {
            $this->existingPlanMarkers[(int) $plan->student_id.':'.(string) $plan->notes] = true;
        }

        foreach (MemorisationAssessment::query()
            ->whereIn('user_id', $studentIds)
            ->where(function ($query): void {
                $query->where('idempotency_key', 'like', 'beta-demo-progress:%')
                    ->orWhere('idempotency_key', 'like', 'beta-demo-homework:%');
            })
            ->pluck('idempotency_key') as $key) {
            $this->existingAssessmentKeys[(string) $key] = true;
        }

        foreach (MemorisationProgress::query()
            ->whereIn('user_id', $studentIds)
            ->where('metadata->demo_beta', true)
            ->selectRaw('user_id, count(*) as aggregate')
            ->groupBy('user_id')
            ->pluck('aggregate', 'user_id') as $userId => $count) {
            $this->memorisationProgressCountsByUser[(int) $userId] = (int) $count;
        }

        foreach (TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('student_id', $studentIds)
            ->get(['student_id', 'attendance_date']) as $row) {
            $date = $row->attendance_date;
            $dateKey = $date instanceof Carbon ? $date->toDateString() : (string) $date;
            $this->existingAttendanceKeys[(int) $row->student_id.':'.$dateKey] = true;
        }

        foreach (TeacherNote::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('student_id', $studentIds)
            ->where('body', 'like', self::MARKER.'%')
            ->pluck('body') as $body) {
            $this->existingNoteBodies[(string) $body] = true;
        }
    }

    private function surahName(int $surah): string
    {
        return $this->surahNameCache[$surah] ??= QuranMetadata::name($surah);
    }

    /**
     * @param  list<User>  $students
     */
    private function pruneDuplicateDemoHomeworkForClassroom(User $teacher, array $students): void
    {
        $studentIds = array_map(static fn (User $student): int => (int) $student->id, $students);
        if ($studentIds === []) {
            return;
        }

        $recipients = TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $studentIds)
            ->whereHas('assignment', fn ($query) => $query
                ->where('teacher_id', $teacher->id)
                ->where('feedback', 'like', self::MARKER.' · homework ·%'))
            ->with('assignment')
            ->orderBy('id')
            ->get()
            ->groupBy('student_id');

        foreach ($recipients as $group) {
            foreach ($group->groupBy(fn (TeacherAssignmentRecipient $row) => (string) $row->assignment?->feedback) as $duplicates) {
                if ($duplicates->count() < 2) {
                    continue;
                }
                foreach ($duplicates->slice(1) as $duplicate) {
                    if (! $duplicate instanceof TeacherAssignmentRecipient) {
                        continue;
                    }
                    $assignment = $duplicate->assignment;
                    AiReciteAttempt::query()->where('teacher_assignment_recipient_id', $duplicate->id)->delete();
                    $duplicate->delete();
                    if ($assignment instanceof TeacherAssignment && $assignment->recipients()->count() === 0) {
                        $assignment->delete();
                    }
                }
            }
        }
    }

    private function seedHomework(User $teacher, User $student, LearningGroup $group, int $studentIndex): void
    {
        $this->pruneDuplicateDemoHomework($teacher, $student, $studentIndex);
        if ($this->demoHomeworkNeedsRebuild($teacher, $studentIndex)) {
            $this->deleteDemoHomeworkForStudent($teacher, $student, $studentIndex);
        }

        foreach ($this->homeworkSlots($studentIndex) as $offset => $slot) {
            if ($this->demoHomeworkSlotExists($teacher, $studentIndex, $slot['id'])) {
                continue;
            }

            $range = $this->rangeForHomeworkSlot($studentIndex, $offset, $slot);
            $activity = self::ACTIVITIES[$offset % count(self::ACTIVITIES)];
            $target = max(1, (int) ($slot['target'] ?? 1));
            $kind = ($slot['kind'] ?? 'ai_recite') === 'ai_recite' ? AssignmentKind::AiRecite : AssignmentKind::Practice;
            $createdAt = now()->subDays(max(1, 16 - ($offset * 2)))->setTime(10 + ($offset % 5), 12 + $offset);
            $status = $slot['status'];
            $submitted = (bool) ($slot['submitted'] ?? false);
            $dueAt = now()->addDays((int) $slot['due_days'])->setTime(17, 0);

            $payload = [
                'teacher_id' => $teacher->id,
                'organisation_id' => $teacher->organisation_id,
                'learning_group_id' => $group->id,
                'kind' => $kind->value,
                'surah_number' => $range['surah'],
                'ayah_start' => $range['from'],
                'ayah_end' => $range['to'],
                'repetition_target' => $kind === AssignmentKind::AiRecite ? $target : ($activity === 'hifz' ? 3 : 1),
                'due_at' => $dueAt,
                'feedback' => $this->demoHomeworkFeedback($studentIndex, $slot['id'], $activity),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];

            if ($this->supportsAssignmentActivity) {
                $payload['activity'] = $activity;
            }
            if ($this->supportsAssignmentHifzCategory) {
                $payload['hifz_category'] = ['sabaq', 'sabqi', 'manzil'][$offset % 3];
            }
            if ($this->supportsAssignmentRecordingRequired) {
                $payload['recording_required'] = false;
            }

            $assignment = new TeacherAssignment;
            $assignment->forceFill($payload)->save();
            $this->homeworkFeedbacksByStudentIndex[$studentIndex][] = (string) $payload['feedback'];

            $checksDone = max(0, min($target, (int) ($slot['checks_done'] ?? 0)));
            $approved = (bool) ($slot['approved'] ?? false);
            $completedAt = ($status === AssignmentStatus::Completed || $approved)
                ? $createdAt->copy()->addDays(2)
                : null;
            $started = (bool) ($slot['started'] ?? false) || in_array($status, [
                AssignmentStatus::InProgress,
                AssignmentStatus::Completed,
                AssignmentStatus::AwaitingConfirmation,
                AssignmentStatus::Overdue,
            ], true);

            $recipient = new TeacherAssignmentRecipient;
            $recipient->forceFill([
                'teacher_assignment_id' => $assignment->id,
                'student_id' => $student->id,
                'status' => $status->value,
                'started_at' => $started ? $createdAt->copy()->addDay() : null,
                'student_completed_at' => $submitted ? $createdAt->copy()->addDays(2) : null,
                'completed_at' => $completedAt,
                'completion_evidence' => $submitted
                    ? [
                        'activity_count' => $checksDone ?: $target,
                        'target' => $target,
                        'submissions' => [[
                            'activity_count' => $checksDone ?: $target,
                            'target' => $target,
                            'submitted_at' => $createdAt->copy()->addDays(2)->toIso8601String(),
                            'kind' => 'initial',
                        ]],
                    ]
                    : null,
                'created_at' => $createdAt,
                'updated_at' => $completedAt ?? $createdAt,
            ])->save();

            if ($kind === AssignmentKind::AiRecite && $checksDone > 0) {
                $this->attachHomeworkScoredChecks(
                    $student,
                    $recipient,
                    $range,
                    $checksDone,
                    $this->accuracy($studentIndex, $offset),
                    $createdAt->copy()->addDay(),
                );
            }
        }
    }

    /**
     * Five desk states per demo student (pending, in progress, submitted, completed, overdue).
     *
     * @return list<array<string, mixed>>
     */
    private function homeworkSlots(int $studentIndex): array
    {
        unset($studentIndex);

        return [
            [
                'id' => 'pending-0',
                'status' => AssignmentStatus::Pending,
                'due_days' => 21,
                'kind' => 'ai_recite',
                'target' => 3,
                'checks_done' => 0,
            ],
            [
                'id' => 'inprogress-0',
                'status' => AssignmentStatus::InProgress,
                'due_days' => 14,
                'kind' => 'ai_recite',
                'target' => 3,
                'checks_done' => 1,
                'started' => true,
            ],
            [
                'id' => 'submitted-0',
                'status' => AssignmentStatus::AwaitingConfirmation,
                'due_days' => 7,
                'kind' => 'ai_recite',
                'target' => 3,
                'checks_done' => 3,
                'submitted' => true,
            ],
            [
                'id' => 'submitted-1',
                'status' => AssignmentStatus::AwaitingConfirmation,
                'due_days' => 5,
                'kind' => 'ai_recite',
                'target' => 3,
                'checks_done' => 3,
                'submitted' => true,
            ],
            [
                'id' => 'completed-0',
                'status' => AssignmentStatus::Completed,
                'due_days' => 10,
                'kind' => 'ai_recite',
                'target' => 3,
                'checks_done' => 3,
                'submitted' => true,
                'approved' => true,
            ],
            [
                'id' => 'overdue-0',
                'status' => AssignmentStatus::Overdue,
                'due_days' => -5,
                'kind' => 'ai_recite',
                'target' => 3,
                'checks_done' => 1,
                'started' => true,
            ],
        ];
    }

    private function demoHomeworkFeedback(int $studentIndex, string $slotId, string $activity): string
    {
        return self::MARKER.' · homework · '.$studentIndex.' · '.$slotId.' · '.$activity;
    }

    private function demoHomeworkSlotExists(User $teacher, int $studentIndex, string $slotId): bool
    {
        unset($teacher);

        $needle = self::MARKER.' · homework · '.$studentIndex.' · '.$slotId.' ·';

        foreach ($this->homeworkFeedbacksByStudentIndex[$studentIndex] ?? [] as $feedback) {
            if (str_starts_with($feedback, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function demoHomeworkNeedsRebuild(User $teacher, int $studentIndex): bool
    {
        unset($teacher);

        $slots = $this->homeworkSlots($studentIndex);
        $expectedIds = array_map(static fn (array $slot): string => (string) $slot['id'], $slots);

        $feedbacks = collect($this->homeworkFeedbacksByStudentIndex[$studentIndex] ?? []);

        if ($feedbacks->isEmpty()) {
            return false;
        }

        if ($feedbacks->count() !== count($slots)) {
            return true;
        }

        $foundIds = [];
        foreach ($feedbacks as $feedback) {
            $text = (string) $feedback;
            foreach (self::LEGACY_HOMEWORK_SLOT_MARKERS as $marker) {
                if (str_contains($text, $marker)) {
                    return true;
                }
            }
            if (preg_match('/· homework · '.preg_quote((string) $studentIndex, '/').' · (\d+) · /', $text, $match) === 1) {
                return true;
            }
            if (preg_match('/· homework · '.preg_quote((string) $studentIndex, '/').' · ([a-z0-9-]+) · /', $text, $match) === 1) {
                $foundIds[] = $match[1];
            }
        }

        sort($expectedIds);
        $foundIds = array_values(array_unique($foundIds));
        sort($foundIds);

        return $foundIds !== $expectedIds;
    }

    private function pruneDuplicateDemoHomework(User $teacher, User $student, int $studentIndex): void
    {
        $recipients = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereHas('assignment', fn ($query) => $query
                ->where('teacher_id', $teacher->id)
                ->where('feedback', 'like', self::MARKER.' · homework · '.$studentIndex.' ·%'))
            ->with('assignment')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (TeacherAssignmentRecipient $row) => (string) $row->assignment?->feedback);

        foreach ($recipients as $group) {
            if ($group->count() < 2) {
                continue;
            }
            /** @var TeacherAssignmentRecipient $keep */
            $keep = $group->first();
            foreach ($group->slice(1) as $duplicate) {
                if (! $duplicate instanceof TeacherAssignmentRecipient) {
                    continue;
                }
                $assignment = $duplicate->assignment;
                AiReciteAttempt::query()->where('teacher_assignment_recipient_id', $duplicate->id)->delete();
                $duplicate->delete();
                if ($assignment instanceof TeacherAssignment && $assignment->recipients()->count() === 0) {
                    $assignment->delete();
                }
            }
            unset($keep);
        }
    }

    private function deleteDemoHomeworkForStudent(User $teacher, User $student, int $studentIndex): void
    {
        $assignmentIds = TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->where('feedback', 'like', self::MARKER.' · homework · '.$studentIndex.' ·%')
            ->pluck('id');

        if ($assignmentIds->isEmpty()) {
            return;
        }

        $recipientIds = TeacherAssignmentRecipient::query()
            ->whereIn('teacher_assignment_id', $assignmentIds)
            ->where('student_id', $student->id)
            ->pluck('id');

        if ($recipientIds->isNotEmpty()) {
            AiReciteAttempt::query()->whereIn('teacher_assignment_recipient_id', $recipientIds)->delete();
            TeacherAssignmentRecipient::query()->whereIn('id', $recipientIds)->delete();
        }

        TeacherAssignment::query()->whereIn('id', $assignmentIds)->each(function (TeacherAssignment $assignment): void {
            if ($assignment->recipients()->count() === 0) {
                $assignment->delete();
            }
        });

        $this->homeworkFeedbacksByStudentIndex[$studentIndex] = [];
    }

    private function seedLearningPlans(User $teacher, User $student, int $studentIndex): void
    {
        $itemDistribution = [2, 2, 1];
        $itemCursor = 0;

        for ($planIndex = 0; $planIndex < self::MIN_LEARNING_PLANS; $planIndex++) {
            $planMarker = self::MARKER.' · plan · '.$studentIndex.' · '.$planIndex;
            if (isset($this->existingPlanMarkers[$student->id.':'.$planMarker])) {
                $itemCursor += $itemDistribution[$planIndex];

                continue;
            }

            $createdAt = now()->subWeeks(6 - $planIndex)->setTime(9, 0);
            $plan = new LearningPlan;
            $plan->forceFill([
                'teacher_id' => $teacher->id,
                'student_id' => $student->id,
                'organisation_id' => $teacher->organisation_id,
                'title' => 'Demo plan '.($planIndex + 1).' · '.$student->name,
                'cadence' => $planIndex === 0 ? 'weekly' : 'monthly',
                'status' => LearningPlanStatus::Active->value,
                'starts_on' => $createdAt->toDateString(),
                'notes' => $planMarker,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->save();
            $this->existingPlanMarkers[$student->id.':'.$planMarker] = true;

            $itemsInPlan = $itemDistribution[$planIndex];
            for ($offset = 0; $offset < $itemsInPlan; $offset++) {
                $globalIndex = $itemCursor++;
                $range = $this->range($studentIndex, $globalIndex + 2);
                $activity = self::ACTIVITIES[$globalIndex % count(self::ACTIVITIES)];
                $at = $createdAt->copy()->addDays($offset);

                (new LearningPlanItem)->forceFill([
                    'learning_plan_id' => $plan->id,
                    'sort_order' => $offset + 1,
                    'origin' => 'assigned',
                    'item_status' => $offset === 0
                        ? LearningPlanItemStatus::Released->value
                        : LearningPlanItemStatus::Planned->value,
                    'kind' => $globalIndex % 2 === 0 ? AssignmentKind::Practice->value : AssignmentKind::AiRecite->value,
                    'activity' => $activity,
                    'hifz_category' => ['sabaq', 'sabqi', 'manzil'][$globalIndex % 3],
                    'surah_number' => $range['surah'],
                    'ayah_start' => $range['from'],
                    'ayah_end' => $range['to'],
                    'repetition_target' => $activity === 'hifz' ? 3 : 1,
                    'due_on' => $at->copy()->addDays(5 + $globalIndex)->toDateString(),
                    'priority' => 'normal',
                    'instructions' => self::MARKER.' · plan assignment · '.$globalIndex,
                    'created_at' => $at,
                    'updated_at' => $at,
                ])->save();
            }
        }
    }

    private function seedProgressChecks(User $student, int $studentIndex): void
    {
        for ($index = 0; $index < self::MIN_PROGRESS_CHECKS; $index++) {
            $idempotencyKey = 'beta-demo-progress:'.$student->id.':'.$index;
            if (isset($this->existingAssessmentKeys[$idempotencyKey])) {
                continue;
            }

            $range = $this->range($studentIndex, $index + 1);
            $accuracy = $this->accuracy($studentIndex, $index);
            $at = now()->subDays(20 - ($index * 3))->setTime(18, 10 + $index);
            $mistakes = $this->mistakes($range, $accuracy, $index);

            $assessment = new MemorisationAssessment;
            $assessment->forceFill([
                'user_id' => $student->id,
                'surah_number' => $range['surah'],
                'start_ayah' => $range['from'],
                'end_ayah' => $range['to'],
                'assessment_type' => MemorisationAssessment::TYPE_DASHBOARD_AI_RECITE,
                'status' => MemorisationAssessment::STATUS_COMPLETED,
                'idempotency_key' => $idempotencyKey,
                'surah_name' => $this->surahName($range['surah']),
                'overall_accuracy' => $accuracy,
                'recognition_data' => ['raw' => ['transcript' => 'Demo recitation check '.$index]],
                'ayah_results' => [['ayah' => $range['from'], 'accuracy' => $accuracy]],
                'friendly_summary' => 'AI check for '.$this->rangeLabel($range).'.',
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();
            $this->existingAssessmentKeys[$idempotencyKey] = true;

            [$colorCounts, $statuses] = $this->wordEvidence($mistakes, $accuracy, $range);

            $attempt = new AiReciteAttempt;
            $attempt->forceFill([
                'user_id' => $student->id,
                'memorisation_assessment_id' => $assessment->id,
                'source' => AiReciteAttempt::SOURCE_DASHBOARD,
                'attempt_number' => $index + 1,
                'accuracy_percent' => $accuracy,
                'band' => RecitationScoringThresholds::bandForAccuracy($accuracy),
                'peek_used' => false,
                'duration_ms' => 15000 + ($index * 700),
                'ayah_range' => [
                    'surah' => $range['surah'],
                    'from' => $range['from'],
                    'to' => $range['to'],
                    'surah_name' => $this->surahName($range['surah']),
                ],
                'color_counts' => $colorCounts,
                'word_statuses' => $statuses,
                'weak_words' => array_values(array_filter($mistakes, fn (array $row) => $row['status'] === 'incorrect')),
                'plan_snapshot' => ['demo_beta' => true, 'student_index' => $studentIndex],
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();

        }
    }

    private function seedMemorisationProgress(User $student, int $studentIndex): void
    {
        $existing = $this->memorisationProgressCountsByUser[$student->id] ?? 0;

        if ($existing >= self::MIN_MEMORISATION_PROGRESS) {
            return;
        }

        for ($index = 0; $index < self::MIN_MEMORISATION_PROGRESS; $index++) {
            $range = $this->range($studentIndex, $index);
            $mastery = min(98, 52 + (($studentIndex + $index) * 7) % 40);
            MemorisationProgress::query()->updateOrCreate(
                [
                    'user_id' => $student->id,
                    'surah_number' => $range['surah'],
                    'ayah_number' => $range['from'],
                ],
                [
                    'status' => $mastery >= 75 ? 'memorised' : 'learning',
                    'mastery_level' => (int) round($mastery / 20),
                    'repetitions' => 4 + $index,
                    'completed_at' => $mastery >= 75 ? now()->subDays(2 + $index) : null,
                    'metadata' => [
                        'demo_beta' => true,
                        'zone' => match (true) {
                            $mastery >= 80 => 'strong',
                            $mastery >= 55 => 'mixed',
                            default => 'weak',
                        },
                    ],
                ]
            );
            $this->memorisationProgressCountsByUser[$student->id] = ($this->memorisationProgressCountsByUser[$student->id] ?? 0) + 1;
        }
    }

    private function seedAttendance(User $teacher, User $student, LearningGroup $group, int $studentIndex): void
    {
        $statuses = ['present', 'present', 'late', 'present', 'excused'];

        for ($index = 0; $index < self::MIN_ATTENDANCE; $index++) {
            $date = now()->subDays($index + 1 + ($studentIndex % 3));
            $attendanceKey = $student->id.':'.$date->toDateString();
            if (isset($this->existingAttendanceKeys[$attendanceKey])) {
                continue;
            }

            (new TeacherAttendanceRecord)->forceFill([
                'teacher_id' => $teacher->id,
                'learning_group_id' => $group->id,
                'student_id' => $student->id,
                'attendance_date' => $date->toDateString(),
                'status' => $statuses[$index],
                'created_at' => $date,
                'updated_at' => $date,
            ])->save();
            $this->existingAttendanceKeys[$attendanceKey] = true;
        }
    }

    private function seedWelcomeMessage(User $teacher, User $student, int $studentIndex): void
    {
        $messageMarker = self::MARKER.' · welcome · '.$studentIndex;
        if (isset($this->existingNoteBodies[$messageMarker])) {
            return;
        }

        (new TeacherNote)->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'organisation_id' => $teacher->organisation_id,
            'kind' => TeacherNoteKind::TeacherMessage,
            'body' => $messageMarker,
        ])->save();
        $this->existingNoteBodies[$messageMarker] = true;
    }

    private function seedFollowUpMessage(User $teacher, User $student, int $studentIndex): void
    {
        $messageMarker = self::MARKER.' · check-in · '.$studentIndex;
        if (isset($this->existingNoteBodies[$messageMarker])) {
            return;
        }

        (new TeacherNote)->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'organisation_id' => $teacher->organisation_id,
            'kind' => TeacherNoteKind::TeacherMessage,
            'body' => $messageMarker,
        ])->save();
        $this->existingNoteBodies[$messageMarker] = true;
    }

    /**
     * @param  array{surah: int, from: int, to: int}  $range
     */
    private function attachHomeworkScoredChecks(User $student, TeacherAssignmentRecipient $recipient, array $range, int $count, int $accuracy, Carbon $baseAt): void
    {
        for ($index = 0; $index < $count; $index++) {
            $idempotencyKey = 'beta-demo-homework:'.$recipient->id.':'.$index;
            if (isset($this->existingAssessmentKeys[$idempotencyKey])) {
                continue;
            }

            $at = $baseAt->copy()->addHours($index + 1);
            $attemptAccuracy = min(100, max(72, $accuracy - ($index * 2)));
            $assessment = new MemorisationAssessment;
            $assessment->forceFill([
                'user_id' => $student->id,
                'surah_number' => $range['surah'],
                'start_ayah' => $range['from'],
                'end_ayah' => $range['to'],
                'assessment_type' => MemorisationAssessment::TYPE_DASHBOARD_AI_RECITE,
                'status' => MemorisationAssessment::STATUS_COMPLETED,
                'idempotency_key' => $idempotencyKey,
                'surah_name' => $this->surahName($range['surah']),
                'overall_accuracy' => $attemptAccuracy,
                'recognition_data' => ['raw' => ['transcript' => 'Demo homework check '.($index + 1)]],
                'ayah_results' => [['ayah' => $range['from'], 'accuracy' => $attemptAccuracy]],
                'friendly_summary' => 'AI check for '.$this->rangeLabel($range).'.',
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();
            $this->existingAssessmentKeys[$idempotencyKey] = true;

            $mistakes = $attemptAccuracy >= 95 ? [] : $this->mistakes($range, $attemptAccuracy, (int) $recipient->id + $index);
            [$colorCounts, $statuses] = $this->wordEvidence($mistakes, $attemptAccuracy, $range);

            (new AiReciteAttempt)->forceFill([
                'user_id' => $student->id,
                'memorisation_assessment_id' => $assessment->id,
                'teacher_assignment_recipient_id' => $recipient->id,
                'source' => AiReciteAttempt::SOURCE_DASHBOARD,
                'attempt_number' => $index + 1,
                'accuracy_percent' => $attemptAccuracy,
                'band' => RecitationScoringThresholds::bandForAccuracy($attemptAccuracy),
                'duration_ms' => 3200 + ($index * 400),
                'ayah_range' => [
                    'surah' => $range['surah'],
                    'from' => $range['from'],
                    'to' => $range['to'],
                    'surah_name' => $this->surahName($range['surah']),
                ],
                'color_counts' => $colorCounts,
                'word_statuses' => $statuses,
                'weak_words' => array_values(array_filter($mistakes, fn (array $row) => $row['status'] === 'incorrect')),
                'plan_snapshot' => ['demo_beta' => true, 'homework' => true],
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();
        }
    }

    public function pruneDemoHomeworkRecordingNotes(User $teacher): void
    {
        TeacherNote::query()
            ->where('teacher_id', $teacher->id)
            ->where('body', 'like', self::MARKER.' · homework recording%')
            ->delete();
    }

    private function accuracy(int $studentIndex, int $offset): int
    {
        return min(97, 58 + (($studentIndex * 11 + $offset * 9) % 38));
    }

    /**
     * @param  array{surah: int, from: int, to: int}  $range
     * @return list<array<string, mixed>>
     */
    private function mistakes(array $range, int $accuracy, int $salt): array
    {
        if ($accuracy >= 85) {
            return [];
        }

        return [[
            'surah' => $range['surah'],
            'ayah' => $range['from'],
            'word_index' => 1 + ($salt % 3),
            'status' => 'incorrect',
            'text' => 'word',
        ]];
    }

    /**
     * @param  list<array<string, mixed>>  $mistakes
     * @param  array{surah: int, from: int, to: int}  $range
     * @return array{0: array<string, int>, 1: list<array<string, mixed>>}
     */
    private function wordEvidence(array $mistakes, int $accuracy, array $range): array
    {
        $wrong = count(array_filter($mistakes, fn (array $row) => $row['status'] === 'incorrect'));
        $correct = max(1, (int) round($accuracy / 12));
        $statuses = $mistakes;
        for ($i = 0; $i < $correct; $i++) {
            $statuses[] = [
                'surah' => $range['surah'],
                'ayah' => $range['from'],
                'word_index' => 4 + $i,
                'status' => 'correct',
                'text' => 'word',
            ];
        }

        return [
            [
                'green' => $correct,
                'amber' => $accuracy < 80 ? 2 : 0,
                'red' => $wrong,
                'black' => $accuracy < 70 ? 1 : 0,
                'gray' => 0,
            ],
            $statuses,
        ];
    }

    /**
     * @param  array<string, mixed>  $slot
     * @return array{surah: int, from: int, to: int}
     */
    private function rangeForHomeworkSlot(int $studentIndex, int $offset, array $slot): array
    {
        $slotId = (string) ($slot['id'] ?? '');
        if (str_starts_with($slotId, 'submitted-')) {
            $shift = str_ends_with($slotId, '-1') ? 1 : 0;

            return self::SUBMITTED_SHOWCASE[($studentIndex + $shift) % count(self::SUBMITTED_SHOWCASE)];
        }

        return $this->range($studentIndex, $offset);
    }

    /**
     * @return array{surah: int, from: int, to: int}
     */
    private function range(int $studentIndex, int $offset): array
    {
        return self::RANGES[($studentIndex + $offset) % count(self::RANGES)];
    }

    /**
     * @param  array{surah: int, from: int, to: int}  $range
     */
    private function rangeLabel(array $range): string
    {
        return $this->surahName($range['surah']).' '.$range['from'].'–'.$range['to'];
    }
}