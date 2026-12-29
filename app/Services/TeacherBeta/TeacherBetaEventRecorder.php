<?php

namespace App\Services\TeacherBeta;

use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Analytics\ProductEventRecorder;
use App\Support\Analytics\ProductEventName;
use App\Support\TeacherBeta;

/**
 * Server-authoritative teacher-beta events. Failures never block the teacher action.
 * Demo teachers, sample students, and demo homework are excluded.
 */
final class TeacherBetaEventRecorder
{
    public const DEMO_STUDENT_EMAIL_SUFFIX = '@students.beta.mutqin.test';

    public function __construct(private readonly ProductEventRecorder $events) {}

    public function registered(User $user, string $method = 'email'): void
    {
        if (! $user->isTeacher() || ! TeacherBeta::countsAsProgramTeacher($user)) {
            return;
        }

        $safeMethod = in_array($method, ['email', 'google', 'demo'], true) ? $method : 'email';
        $this->events->recordQuietly(
            ProductEventName::TEACHER_BETA_REGISTERED,
            $user,
            null,
            'user:'.$user->id.':teacher-beta-registered',
            ['method' => $safeMethod, 'feature_id' => 'teacher-beta'],
        );
    }

    public function onboardingCompleted(User $teacher): void
    {
        if (! TeacherBeta::countsAsProgramTeacher($teacher)) {
            return;
        }

        $this->events->recordQuietly(
            ProductEventName::ONBOARDING_COMPLETED,
            $teacher,
            null,
            'user:'.$teacher->id.':teacher-onboarding',
            ['feature_id' => 'beta-start'],
        );
    }

    public function firstRealStudentAdded(User $teacher): void
    {
        if (! TeacherBeta::countsAsProgramTeacher($teacher)) {
            return;
        }

        $this->events->recordQuietly(
            ProductEventName::TEACHER_FIRST_STUDENT_ADDED,
            $teacher,
            null,
            'user:'.$teacher->id.':first-student',
            ['feature_id' => 'teacher-beta'],
        );
    }

    public function assignmentCreated(User $teacher, TeacherAssignment $assignment): void
    {
        if (! $this->countsAssignment($teacher, $assignment)) {
            return;
        }

        $this->events->recordQuietly(
            ProductEventName::TEACHER_ASSIGNMENT_CREATED,
            $teacher,
            null,
            'assignment:'.$assignment->id.':created',
            ['assignment_id' => (int) $assignment->id, 'feature_id' => 'teacher-beta'],
        );
    }

    public function assignmentSubmitted(User $teacher, int $recipientId, int $assignmentId, int $submissionIndex = 1): void
    {
        if (! TeacherBeta::countsAsProgramTeacher($teacher) || $recipientId < 1) {
            return;
        }

        $index = max(1, $submissionIndex);
        $this->events->recordQuietly(
            ProductEventName::TEACHER_ASSIGNMENT_SUBMITTED,
            $teacher,
            null,
            'recipient:'.$recipientId.':submitted:'.$index,
            [
                'assignment_id' => $assignmentId,
                'recipient_id' => $recipientId,
                'feature_id' => 'teacher-beta',
            ],
        );
    }

    public function assignmentReviewed(User $teacher, int $recipientId, int $assignmentId, string $outcome): void
    {
        if (! TeacherBeta::countsAsProgramTeacher($teacher) || $recipientId < 1) {
            return;
        }

        $safeOutcome = in_array($outcome, ['approved', 'correction'], true) ? $outcome : 'approved';
        $this->events->recordQuietly(
            ProductEventName::TEACHER_ASSIGNMENT_REVIEWED,
            $teacher,
            null,
            'recipient:'.$recipientId.':reviewed:'.$safeOutcome,
            [
                'assignment_id' => $assignmentId,
                'recipient_id' => $recipientId,
                'feature_id' => 'teacher-beta',
            ],
        );
    }

    public function studentImportOutcome(User $teacher, int $batchId, string $feature, int $imported, int $failed): void
    {
        if (! $teacher->isTeacher() || $batchId < 1) {
            return;
        }

        $safeFeature = in_array($feature, ['import-complete', 'import-partial', 'import-failed'], true)
            ? $feature
            : 'import-complete';

        $this->events->recordQuietly(
            ProductEventName::TEACHER_STUDENT_IMPORT,
            $teacher,
            null,
            'import:'.$batchId.':'.$safeFeature,
            [
                'feature_id' => $safeFeature,
                'rows_imported' => max(0, $imported),
                'rows_failed' => max(0, $failed),
            ],
        );
    }

    public function attendanceSaved(User $teacher, int $groupId, string $date): void
    {
        if (! TeacherBeta::countsAsProgramTeacher($teacher) || $groupId < 1) {
            return;
        }

        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : now()->toDateString();
        $this->events->recordQuietly(
            ProductEventName::TEACHER_ATTENDANCE_SAVED,
            $teacher,
            null,
            'attendance:'.$teacher->id.':'.$groupId.':'.$day,
            ['feature_id' => 'teacher-beta'],
        );
    }

    public function aiFailed(User $user, int $assessmentId, ?string $reason = null): void
    {
        if ($assessmentId < 1) {
            return;
        }

        $feature = 'ai-failed';
        if (is_string($reason) && preg_match('/^[a-z0-9-]{1,40}$/', str_replace('_', '-', $reason)) === 1) {
            $feature = substr(str_replace('_', '-', $reason), 0, 40);
        }

        $this->events->recordQuietly(
            ProductEventName::AI_RECITE_FAILED,
            $user,
            null,
            'assessment:'.$assessmentId.':ai-recite-failed',
            ['assessment_id' => $assessmentId, 'feature_id' => $feature],
        );
    }

    public static function isDemoStudent(?User $student): bool
    {
        if (! $student instanceof User) {
            return false;
        }

        $email = strtolower(trim((string) $student->email));

        return $email !== '' && str_ends_with($email, self::DEMO_STUDENT_EMAIL_SUFFIX);
    }

    public static function isDemoAssignment(?TeacherAssignment $assignment): bool
    {
        if (! $assignment instanceof TeacherAssignment) {
            return false;
        }

        $feedback = (string) ($assignment->feedback ?? '');

        return str_starts_with($feedback, 'Mutqin demo sample');
    }

    private function countsAssignment(User $teacher, TeacherAssignment $assignment): bool
    {
        return TeacherBeta::countsAsProgramTeacher($teacher)
            && ! self::isDemoAssignment($assignment);
    }

}
