<?php

namespace App\Support;

use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\TeacherBeta\TeacherBetaEventRecorder;

/**
 * Compact teacher activation checklist. Progress is computed from real classroom
 * records and dismissal is stored on the existing teacher_onboarding JSON.
 */
final class TeacherGettingStarted
{
    /** @var list<string> */
    public const STEPS = ['students', 'assignments', 'reviews'];

    /**
     * @return array{checklist: list<string>, checklist_hidden: bool, progress: int, total: int, next: string|null}
     */
    public static function state(User $teacher): array
    {
        $completed = [];
        if (self::hasRealStudent($teacher)) {
            $completed[] = 'students';
        }
        if (self::hasAssignment($teacher)) {
            $completed[] = 'assignments';
        }
        if (self::hasReview($teacher)) {
            $completed[] = 'reviews';
        }

        $next = null;
        foreach (self::STEPS as $step) {
            if (! in_array($step, $completed, true)) {
                $next = $step;
                break;
            }
        }

        return [
            'checklist' => $completed,
            'checklist_hidden' => self::hidden($teacher),
            'progress' => count($completed),
            'total' => count(self::STEPS),
            'next' => $next,
        ];
    }

    public static function hidden(User $teacher): bool
    {
        $stored = $teacher->teacher_onboarding ?? [];
        if ((bool) ($stored['getting_started']['hidden'] ?? false)) {
            return true;
        }

        return (bool) ($stored['beta']['checklist_hidden'] ?? false);
    }

    public static function setHidden(User $teacher, bool $hidden): array
    {
        $stored = $teacher->teacher_onboarding ?? [];
        $gettingStarted = is_array($stored['getting_started'] ?? null) ? $stored['getting_started'] : [];
        $gettingStarted['hidden'] = $hidden;
        $stored['getting_started'] = $gettingStarted;

        $beta = is_array($stored['beta'] ?? null) ? $stored['beta'] : [];
        $beta['checklist_hidden'] = $hidden;
        $stored['beta'] = $beta;

        $teacher->storeTeacherOnboarding($stored);

        return self::state($teacher->fresh() ?? $teacher);
    }

    public static function hasRealStudent(User $teacher): bool
    {
        $ids = app(StudentAccessAuthorizer::class)->authorizedStudentIds($teacher);
        if ($ids->isEmpty()) {
            return false;
        }

        return User::query()
            ->whereIn('id', $ids)
            ->where('email', 'not like', '%'.TeacherBetaEventRecorder::DEMO_STUDENT_EMAIL_SUFFIX)
            ->exists();
    }

    public static function hasAssignment(User $teacher): bool
    {
        return TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->where(function ($query) {
                $query->whereNull('feedback')
                    ->orWhere('feedback', 'not like', 'Mutqin demo sample%');
            })
            ->exists();
    }

    public static function hasReview(User $teacher): bool
    {
        $assignmentIds = TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->where(function ($query) {
                $query->whereNull('feedback')
                    ->orWhere('feedback', 'not like', 'Mutqin demo sample%');
            })
            ->pluck('id');

        if ($assignmentIds->isEmpty()) {
            return false;
        }

        return TeacherAssignmentRecipient::query()
            ->whereIn('teacher_assignment_id', $assignmentIds)
            ->whereNotNull('completion_evidence')
            ->get(['id', 'completion_evidence', 'student_id'])
            ->contains(function (TeacherAssignmentRecipient $recipient) {
                $evidence = is_array($recipient->completion_evidence) ? $recipient->completion_evidence : [];
                if (empty($evidence['teacher_reviewed_at'])) {
                    return false;
                }

                $student = User::query()->find($recipient->student_id);

                return $student instanceof User && ! TeacherBetaEventRecorder::isDemoStudent($student);
            });
    }

    public static function teacherOwnsStudent(User $teacher, User $student): bool
    {
        return GroupMembership::query()
            ->where('user_id', $student->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->whereNull('archived_at')
            ->whereHas('learningGroup', function ($query) use ($teacher) {
                $query->where('organisation_id', $teacher->organisation_id);
            })
            ->exists();
    }
}
