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
use App\Support\DemoRecitationAudio;
use App\Support\QuranMetadata;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Rich fictional classroom for private beta teacher onboarding.
 */
final class BetaDemoClassroomPlanter
{
    public const MARKER = TeacherOnboardingMigration::DEMO_MARKER;

    public const MIN_HOMEWORK = 5;

    public const MIN_PLAN_ASSIGNMENTS = 5;

    public const MIN_PROGRESS_CHECKS = 5;

    public const MIN_ATTENDANCE = 5;

    public const MIN_LEARNING_PLANS = 3;

    public const MIN_MEMORISATION_PROGRESS = 5;

    public const HOMEWORK_WITH_RECORDING = 3;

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

    public function plant(User $teacher, User $student, LearningGroup $group, int $studentIndex): void
    {
        if ($teacher->organisation_id === null) {
            return;
        }

        $this->seedHomework($teacher, $student, $group, $studentIndex);
        $this->seedLearningPlans($teacher, $student, $studentIndex);
        $this->seedProgressChecks($student, $studentIndex);
        $this->seedMemorisationProgress($student, $studentIndex);
        $this->seedAttendance($teacher, $student, $group, $studentIndex);
        $this->seedWelcomeMessage($teacher, $student, $studentIndex);
    }

    private function seedHomework(User $teacher, User $student, LearningGroup $group, int $studentIndex): void
    {
        $existing = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereHas('assignment', fn ($query) => $query
                ->where('teacher_id', $teacher->id)
                ->where('feedback', 'like', self::MARKER.' · homework ·%'))
            ->count();

        if ($existing >= self::MIN_HOMEWORK) {
            return;
        }

        $statuses = [
            AssignmentStatus::Completed,
            AssignmentStatus::AwaitingConfirmation,
            AssignmentStatus::InProgress,
            AssignmentStatus::Pending,
            AssignmentStatus::Pending,
        ];

        for ($index = 0; $index < self::MIN_HOMEWORK; $index++) {
            $range = $this->range($studentIndex, $index);
            $activity = self::ACTIVITIES[$index % count(self::ACTIVITIES)];
            $withRecording = $index < self::HOMEWORK_WITH_RECORDING;
            $kind = $withRecording ? AssignmentKind::AiRecite : AssignmentKind::Practice;
            $createdAt = now()->subDays(14 - ($index * 2))->setTime(10 + $index, 15);

            $payload = [
                'teacher_id' => $teacher->id,
                'organisation_id' => $teacher->organisation_id,
                'learning_group_id' => $group->id,
                'kind' => $kind->value,
                'surah_number' => $range['surah'],
                'ayah_start' => $range['from'],
                'ayah_end' => $range['to'],
                'repetition_target' => $activity === 'hifz' ? 3 : 1,
                'due_at' => $index === 4 ? now()->subDay() : now()->addDays(3 + $index),
                'feedback' => self::MARKER.' · homework · '.$studentIndex.' · '.$index.' · '.$activity,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ];

            if (Schema::hasColumn('teacher_assignments', 'activity')) {
                $payload['activity'] = $activity;
            }
            if (Schema::hasColumn('teacher_assignments', 'hifz_category')) {
                $payload['hifz_category'] = ['sabaq', 'sabqi', 'manzil'][$index % 3];
            }
            if (Schema::hasColumn('teacher_assignments', 'recording_required')) {
                $payload['recording_required'] = $withRecording;
            }

            $assignment = new TeacherAssignment;
            $assignment->forceFill($payload)->save();

            $status = $statuses[$index];
            $completedAt = $status === AssignmentStatus::Completed
                ? $createdAt->copy()->addDays(2)
                : null;

            $recipient = new TeacherAssignmentRecipient;
            $recipient->forceFill([
                'teacher_assignment_id' => $assignment->id,
                'student_id' => $student->id,
                'status' => $status->value,
                'started_at' => in_array($status, [AssignmentStatus::InProgress, AssignmentStatus::Completed, AssignmentStatus::AwaitingConfirmation], true)
                    ? $createdAt->copy()->addDay()
                    : null,
                'student_completed_at' => in_array($status, [AssignmentStatus::Completed, AssignmentStatus::AwaitingConfirmation], true)
                    ? $createdAt->copy()->addDays(2)
                    : null,
                'completed_at' => $completedAt,
                'completion_evidence' => in_array($status, [AssignmentStatus::Completed, AssignmentStatus::AwaitingConfirmation], true)
                    ? [
                        'activity_count' => 1,
                        'target' => 1,
                        'submissions' => [[
                            'activity_count' => 1,
                            'target' => 1,
                            'submitted_at' => $createdAt->copy()->addDays(2)->toIso8601String(),
                            'kind' => 'initial',
                        ]],
                    ]
                    : null,
                'created_at' => $createdAt,
                'updated_at' => $completedAt ?? $createdAt,
            ])->save();

            if ($withRecording) {
                $this->attachHomeworkRecording($teacher, $student, $recipient, $range, $this->accuracy($studentIndex, $index), $createdAt->copy()->addDays(2));
            }
        }
    }

    private function seedLearningPlans(User $teacher, User $student, int $studentIndex): void
    {
        $planCount = LearningPlan::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('notes', 'like', self::MARKER.' · plan ·%')
            ->count();

        if ($planCount >= self::MIN_LEARNING_PLANS) {
            return;
        }

        $itemDistribution = [2, 2, 1];
        $itemCursor = 0;

        for ($planIndex = 0; $planIndex < self::MIN_LEARNING_PLANS; $planIndex++) {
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
                'notes' => self::MARKER.' · plan · '.$studentIndex.' · '.$planIndex,
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ])->save();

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
        $existing = AiReciteAttempt::query()
            ->where('user_id', $student->id)
            ->whereNull('teacher_assignment_recipient_id')
            ->where('plan_snapshot->demo_beta', true)
            ->count();

        if ($existing >= self::MIN_PROGRESS_CHECKS) {
            return;
        }

        for ($index = 0; $index < self::MIN_PROGRESS_CHECKS; $index++) {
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
                'idempotency_key' => 'beta-demo-progress:'.$student->id.':'.$index,
                'surah_name' => QuranMetadata::name($range['surah']),
                'overall_accuracy' => $accuracy,
                'recognition_data' => ['raw' => ['transcript' => 'Demo recitation check '.$index]],
                'ayah_results' => [['ayah' => $range['from'], 'accuracy' => $accuracy]],
                'friendly_summary' => 'AI check for '.$this->rangeLabel($range).'.',
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();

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
                    'surah_name' => QuranMetadata::name($range['surah']),
                ],
                'color_counts' => $colorCounts,
                'word_statuses' => $statuses,
                'weak_words' => array_values(array_filter($mistakes, fn (array $row) => $row['status'] === 'incorrect')),
                'plan_snapshot' => ['demo_beta' => true, 'student_index' => $studentIndex],
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();

            $this->attachAttemptAudio($student, $attempt);
        }
    }

    private function seedMemorisationProgress(User $student, int $studentIndex): void
    {
        $existing = MemorisationProgress::query()
            ->where('user_id', $student->id)
            ->where('metadata->demo_beta', true)
            ->count();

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
        }
    }

    private function seedAttendance(User $teacher, User $student, LearningGroup $group, int $studentIndex): void
    {
        $existing = TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->count();

        if ($existing >= self::MIN_ATTENDANCE) {
            return;
        }

        $statuses = ['present', 'present', 'late', 'present', 'excused'];

        for ($index = 0; $index < self::MIN_ATTENDANCE; $index++) {
            $date = now()->subDays($index + ($studentIndex % 3));
            (new TeacherAttendanceRecord)->forceFill([
                'teacher_id' => $teacher->id,
                'learning_group_id' => $group->id,
                'student_id' => $student->id,
                'attendance_date' => $date->toDateString(),
                'status' => $statuses[$index],
                'created_at' => $date,
                'updated_at' => $date,
            ])->save();
        }
    }

    private function seedWelcomeMessage(User $teacher, User $student, int $studentIndex): void
    {
        $messageMarker = self::MARKER.' · welcome · '.$studentIndex;
        if (TeacherNote::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('body', $messageMarker)
            ->exists()) {
            return;
        }

        (new TeacherNote)->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'organisation_id' => $teacher->organisation_id,
            'kind' => TeacherNoteKind::TeacherMessage,
            'body' => $messageMarker,
        ])->save();
    }

    /**
     * @param  array{surah: int, from: int, to: int}  $range
     */
    private function attachHomeworkRecording(User $teacher, User $student, TeacherAssignmentRecipient $recipient, array $range, int $accuracy, Carbon $at): void
    {
        if (AiReciteAttempt::query()
            ->where('teacher_assignment_recipient_id', $recipient->id)
            ->whereNotNull('audio_path')
            ->exists()) {
            return;
        }

        $assessment = new MemorisationAssessment;
        $assessment->forceFill([
            'user_id' => $student->id,
            'surah_number' => $range['surah'],
            'start_ayah' => $range['from'],
            'end_ayah' => $range['to'],
            'assessment_type' => MemorisationAssessment::TYPE_DASHBOARD_AI_RECITE,
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'idempotency_key' => 'beta-demo-homework:'.$recipient->id,
            'surah_name' => QuranMetadata::name($range['surah']),
            'overall_accuracy' => $accuracy,
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();

        $mistakes = $this->mistakes($range, $accuracy, (int) $recipient->id);
        [$colorCounts, $statuses] = $this->wordEvidence($mistakes, $accuracy, $range);

        $attempt = new AiReciteAttempt;
        $attempt->forceFill([
            'user_id' => $student->id,
            'memorisation_assessment_id' => $assessment->id,
            'teacher_assignment_recipient_id' => $recipient->id,
            'source' => AiReciteAttempt::SOURCE_DASHBOARD,
            'attempt_number' => 1,
            'accuracy_percent' => $accuracy,
            'band' => RecitationScoringThresholds::bandForAccuracy($accuracy),
            'duration_ms' => 3600,
            'ayah_range' => [
                'surah' => $range['surah'],
                'from' => $range['from'],
                'to' => $range['to'],
                'surah_name' => QuranMetadata::name($range['surah']),
            ],
            'color_counts' => $colorCounts,
            'word_statuses' => $statuses,
            'plan_snapshot' => ['demo_beta' => true, 'homework' => true],
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();

        $this->attachAttemptAudio($student, $attempt);

        $note = new TeacherNote;
        $note->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'organisation_id' => $teacher->organisation_id,
            'teacher_assignment_id' => $recipient->teacher_assignment_id,
            'kind' => TeacherNoteKind::Note,
            'body' => self::MARKER.' · homework recording',
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();

        $bytes = DemoRecitationAudio::silentWavBytes(3200);
        $path = sprintf('teacher-task-audio/%d/%s.wav', (int) $recipient->teacher_assignment_id, Str::uuid());
        Storage::disk('user_files')->put($path, $bytes);
        $note->forceFill([
            'audio_disk' => 'user_files',
            'audio_path' => $path,
            'audio_mime' => 'audio/wav',
            'audio_bytes' => strlen($bytes),
            'audio_duration_ms' => 3200,
        ])->save();
    }

    private function attachAttemptAudio(User $student, AiReciteAttempt $attempt): void
    {
        $bytes = DemoRecitationAudio::silentWavBytes((int) ($attempt->duration_ms ?: 4200));
        $path = sprintf('ai-recite-audio/%d/%d.wav', $student->id, $attempt->id);
        Storage::disk('local')->put($path, $bytes);
        $attempt->forceFill([
            'audio_disk' => 'local',
            'audio_path' => $path,
            'audio_mime' => 'audio/wav',
            'audio_bytes' => strlen($bytes),
            'audio_duration_ms' => (int) ($attempt->duration_ms ?: 4200),
        ])->save();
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
        return QuranMetadata::name($range['surah']).' '.$range['from'].'–'.$range['to'];
    }
}