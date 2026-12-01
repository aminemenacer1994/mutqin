<?php

namespace App\Services\Widgets;

use App\Models\User;
use App\Services\Teacher\TeacherAttendanceService;
use App\Services\Teacher\TeacherDashboardService;
use App\Support\TeacherFeatures;
use Illuminate\Support\Carbon;

/**
 * Actionable teacher home-screen widgets (names allowed on the teacher's device).
 */
class TeacherWidgetSnapshotService
{
    public function __construct(
        private readonly TeacherDashboardService $dashboard,
        private readonly TeacherAttendanceService $attendance,
        private readonly WidgetDeepLinkBuilder $links,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function todaysTeaching(User $teacher, ?int $learningGroupId, Carbon $generatedAt): ?array
    {
        if (! TeacherFeatures::enabled() || ! $teacher->isTeacher()) {
            return null;
        }

        $raw = $this->dashboard->widgetTodaysTeaching($teacher, $learningGroupId);
        $pendingReviews = (int) ($raw['pending_recitation_reviews'] ?? 0);
        $overdue = (int) ($raw['overdue_assignments'] ?? 0);
        $unread = (int) ($raw['unread_messages'] ?? 0);
        $awaiting = (int) ($raw['submissions_awaiting_confirmation'] ?? 0);
        $isEmpty = $pendingReviews === 0 && $overdue === 0 && $unread === 0 && $awaiting === 0;

        $primary = is_array($raw['primary_review'] ?? null) ? $raw['primary_review'] : null;
        $reviewLink = $primary
            ? $this->links->teacherDashboard(array_filter([
                'view' => 'student',
                'student' => (int) ($primary['student_id'] ?? 0) ?: null,
                'section' => 'ai',
                'attempt' => (int) ($primary['attempt_id'] ?? 0) ?: null,
            ]))
            : ($pendingReviews > 0
                ? $this->links->teacherDashboard(['view' => 'assignments', 'assignment_status' => 'submitted'])
                : $this->links->teacherDashboard(['view' => 'overview']));

        return [
            'learning_group_id' => $raw['learning_group_id'] ?? null,
            'classes' => $raw['classes'] ?? [],
            'pending_recitation_reviews' => $pendingReviews,
            'overdue_assignments' => $overdue,
            'unread_messages' => $unread,
            'submissions_awaiting_confirmation' => $awaiting,
            'primary_review' => $primary,
            'is_empty' => $isEmpty,
            'empty_state' => $isEmpty ? 'all_clear' : null,
            'last_updated_at' => $generatedAt->toIso8601String(),
            'deep_link' => $reviewLink,
            'links' => [
                'overview' => $this->links->teacherDashboard(['view' => 'overview']),
                'recitation_reviews' => $this->links->teacherDashboard(['view' => 'assignments', 'assignment_status' => 'submitted']),
                'overdue_assignments' => $this->links->teacherDashboard(['view' => 'assignments', 'assignment_status' => 'overdue']),
                'messages' => $this->links->teacherDashboard(['view' => 'messages']),
                'primary_review' => $reviewLink,
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function attendance(User $teacher, ?int $learningGroupId, Carbon $generatedAt): ?array
    {
        if (! TeacherFeatures::enabled() || ! $teacher->isTeacher()) {
            return null;
        }

        $raw = $this->attendance->widgetTodayRegister($teacher, $learningGroupId);
        $roster = (int) ($raw['roster_total'] ?? 0);
        $unmarked = (int) ($raw['unmarked_total'] ?? 0);
        $marked = (int) ($raw['marked_total'] ?? 0);
        $complete = $roster > 0 && $unmarked === 0;
        $emptyState = match (true) {
            ($raw['no_groups'] ?? false) => 'no_groups',
            $roster === 0 => 'no_students',
            $complete => 'complete',
            default => null,
        };
        $groupId = $raw['learning_group_id'] ?? null;

        return [
            'learning_group_id' => $groupId,
            'classes' => $raw['classes'] ?? [],
            'attendance_date' => $raw['attendance_date'] ?? null,
            'roster_total' => $roster,
            'marked_total' => $marked,
            'unmarked_total' => $unmarked,
            'complete' => $complete,
            'unregistered_students' => $raw['unregistered_students'] ?? [],
            'is_empty' => $roster === 0,
            'empty_state' => $emptyState,
            'last_updated_at' => $generatedAt->toIso8601String(),
            'deep_link' => $this->links->teacherDashboard(array_filter([
                'view' => 'attendance',
                'group_id' => $groupId,
            ])),
            'links' => [
                'register' => $this->links->teacherDashboard(array_filter([
                    'view' => 'attendance',
                    'group_id' => $groupId,
                ])),
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function studentsNeedingAttention(User $teacher, ?int $learningGroupId, Carbon $generatedAt): ?array
    {
        if (! TeacherFeatures::enabled() || ! $teacher->isTeacher()) {
            return null;
        }

        $raw = $this->dashboard->widgetStudentsNeedingAttention($teacher, $learningGroupId, 5);
        $items = [];
        foreach ($raw['students'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $studentId = (int) ($row['student_id'] ?? 0);
            $items[] = [
                'student_id' => $studentId,
                'student_name' => $row['student_name'] ?? null,
                'reasons' => $row['reasons'] ?? [],
                'summary' => $row['summary'] ?? null,
                'deep_link' => $this->links->teacherDashboard(array_filter([
                    'view' => 'student',
                    'student' => $studentId ?: null,
                    'section' => $row['section'] ?? 'tasks',
                ])),
            ];
        }
        $isEmpty = $items === [];

        return [
            'learning_group_id' => $raw['learning_group_id'] ?? null,
            'classes' => $raw['classes'] ?? [],
            'total' => (int) ($raw['total'] ?? count($items)),
            'students' => $items,
            'is_empty' => $isEmpty,
            'empty_state' => $isEmpty ? 'all_clear' : null,
            'last_updated_at' => $generatedAt->toIso8601String(),
            'deep_link' => $this->links->teacherDashboard(['view' => 'overview']),
            'links' => [
                'students' => $this->links->teacherDashboard(['view' => 'students', 'attention' => 1]),
            ],
        ];
    }
}