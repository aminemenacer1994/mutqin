<?php

namespace App\Services\Parent;

use App\Enums\AssignmentStatus;
use App\Enums\LearningPlanStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\ParentGuardianPermission;
use App\Enums\ParentLinkStatus;
use App\Enums\TeacherNoteKind;
use App\Models\GroupMembership;
use App\Models\LearningPlan;
use App\Models\MemorisationProgress;
use App\Models\ParentStudentLink;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAttendanceRecord;
use App\Models\TeacherNote;
use App\Models\User;
use App\Support\ProfileAvatar;
use App\Services\Achievements\PracticePreferences;
use App\Services\Learning\HomeworkLessonMonitor;
use App\Services\Teacher\TeacherAssignmentMessageAudioService;
use App\Services\Teacher\TeacherAssignmentService;
use App\Support\ParentFeatures;
use App\Support\PlatformContextResolver;
use App\Support\QuranMetadata;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Family dashboard for an approved guardian. Counts and lists come from the
 * children's real records, and each section is omitted when that link does
 * not grant the matching permission.
 */
class ParentFamilyDashboardService
{
    public const RECENT_DAYS = 30;

    public function __construct(
        private readonly ParentAccessAuthorizer $access,
        private readonly TeacherAssignmentService $assignments,
        private readonly HomeworkLessonMonitor $homework,
        private readonly PracticePreferences $practicePreferences,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(User $parent, string $period = 'week'): array
    {
        $studentIds = $this->access->authorizedStudentIds($parent)->all();
        $children = $studentIds === []
            ? collect()
            : User::query()->whereIn('id', $studentIds)->orderBy('name')->get(['id', 'name']);

        $links = $studentIds === []
            ? collect()
            : ParentStudentLink::query()
                ->where('parent_user_id', $parent->id)
                ->whereIn('student_user_id', $studentIds)
                ->where('status', ParentLinkStatus::Approved->value)
                ->get()
                ->keyBy(fn (ParentStudentLink $link) => (int) $link->student_user_id);

        $assignmentIds = $this->idsAllowing($links, ParentGuardianPermission::ViewAssignments);
        $progressIds = $this->idsAllowing($links, ParentGuardianPermission::ViewProgress);
        $messageIds = $this->idsAllowing($links, ParentGuardianPermission::ViewMessages);
        $attendanceIds = $this->idsAllowing($links, ParentGuardianPermission::ViewAttendance);
        $studentIdsList = $children->pluck('id')->all();
        $teachers = $this->teachersFor($studentIdsList);
        $groups = $this->groupsFor($studentIdsList);
        $recipients = $this->recipientsFor($assignmentIds);
        $plans = $this->plansFor($progressIds);
        $progress = $this->progressFor($progressIds);
        $feedback = $this->feedbackFor($messageIds);

        $period = $period === 'month' ? 'month' : 'week';
        $snapshots = $this->homework->forStudents(
            $studentIdsList,
            null,
            $period,
            $this->practicePreferences->timezone($parent),
        );

        $presentedChildren = $children->map(function (User $child) use ($links, $teachers, $groups, $recipients, $plans, $progress, $snapshots) {
            $id = (int) $child->id;
            $link = $links->get($id);
            $canAssignments = $link instanceof ParentStudentLink && $link->allowsPermission(ParentGuardianPermission::ViewAssignments->value);
            $canProgress = $link instanceof ParentStudentLink && $link->allowsPermission(ParentGuardianPermission::ViewProgress->value);
            $canAttendance = $link instanceof ParentStudentLink && $link->allowsPermission(ParentGuardianPermission::ViewAttendance->value);
            $canMessages = $link instanceof ParentStudentLink && $link->allowsPermission(ParentGuardianPermission::ViewMessages->value);
            $childRecipients = $recipients->get($id, collect());

            return ProfileAvatar::mergeIntoUserArray([
                'id' => $id,
                'name' => $child->name,
                'group_name' => $groups->get($id),
                'teachers' => $teachers->get($id, collect())->values()->all(),
                'permissions' => [
                    'assignments' => $canAssignments,
                    'progress' => $canProgress,
                    'messages' => $link instanceof ParentStudentLink && $link->allowsPermission(ParentGuardianPermission::ViewMessages->value),
                    'attendance' => $canAttendance,
                    'manage_avatar' => $link instanceof ParentStudentLink && $link->allowsPermission(ParentGuardianPermission::ManageAvatar->value),
                ],
                'learning' => $canProgress ? $this->learningArea($plans->get($id), $childRecipients) : null,
                'progress' => $canProgress ? ($progress->get($id) ?? [
                    'recent_ayahs' => 0,
                    'last_activity_at' => null,
                ]) : null,
                'assignments' => $canAssignments ? $this->assignmentCounts($childRecipients) : null,
                'weekly' => $this->weeklyProgressSnapshot(
                    $childRecipients,
                    $canProgress ? (int) (($progress->get($id) ?? [])['practice_ayahs_week'] ?? 0) : 0,
                    $canAssignments,
                    $canProgress,
                ),
                'monitoring' => $this->homework->redactForGuardian(
                    $snapshots[$id] ?? [],
                    $canAssignments,
                    $canAttendance,
                    $canProgress,
                    $canMessages,
                ),
            ], $child);
        })->values();

        $homework = $presentedChildren
            ->filter(fn (array $child) => $child['permissions']['assignments'])
            ->flatMap(fn (array $child) => $this->homeworkRows($child, $recipients->get($child['id'], collect())))
            ->sortBy([
                ['overdue', 'desc'],
                ['due_at', 'asc'],
            ])
            ->take(8)
            ->values();

        $activity = $this->activityRows($presentedChildren, $recipients);

        $active = (int) $presentedChildren->sum(fn (array $child) => (int) ($child['assignments']['active'] ?? 0));
        $completed = (int) $presentedChildren->sum(fn (array $child) => (int) ($child['assignments']['completed'] ?? 0));
        $attention = (int) $presentedChildren->sum(fn (array $child) => (int) ($child['assignments']['needs_attention'] ?? 0));

        return [
            'parent' => ProfileAvatar::mergeIntoUserArray([
                'id' => (int) $parent->id,
                'name' => $parent->name,
                'email' => $parent->email,
            ], $parent),
            'children_count' => $presentedChildren->count(),
            'children' => $presentedChildren->all(),
            'connection_links' => ParentStudentLink::query()
                ->where('parent_user_id', $parent->id)
                ->with('student:id,name')
                ->orderByDesc('id')
                ->get()
                ->map(fn (ParentStudentLink $link) => [
                    'id' => (int) $link->id,
                    'status' => $link->status?->value ?? (string) $link->status,
                    'relationship' => $link->relationship,
                    'child' => $link->student?->only(['id', 'name']),
                ])
                ->values()
                ->all(),
            'summary' => [
                'children' => $presentedChildren->count(),
                'active_assignments' => $active,
                'completed_assignments' => $completed,
                'needs_attention' => $attention,
                'assignments_shared' => $assignmentIds !== [],
                'progress_shared' => $progressIds !== [],
                'messages_shared' => $messageIds !== [],
                'message_unread' => $this->unreadMessages($parent, $messageIds),
            ],
            'homework' => $homework->all(),
            'activity' => $activity,
            'feedback' => $feedback->all(),
            'attendance_alerts' => $this->attendanceAlerts($attendanceIds, $children),
            'platforms' => PlatformContextResolver::routeUrls($parent),
            'phase' => 'learning',
        ];
    }

    /**
     * Privacy-safe aggregate for native widgets (no child names or message bodies).
     *
     * @return array<string, mixed>
     */
    public function widgetProgressSummary(User $parent): array
    {
        ParentFeatures::abortUnlessEnabled();

        $studentIds = $this->access->authorizedStudentIds($parent)->all();
        if ($studentIds === []) {
            return [
                'linked_children' => 0,
                'assignments_active' => 0,
                'assignments_completed' => 0,
                'assignments_needs_attention' => 0,
                'practice_ayahs_week' => 0,
                'last_family_activity_at' => null,
            ];
        }

        $links = ParentStudentLink::query()
            ->where('parent_user_id', $parent->id)
            ->whereIn('student_user_id', $studentIds)
            ->where('status', ParentLinkStatus::Approved->value)
            ->get()
            ->keyBy(fn (ParentStudentLink $link) => (int) $link->student_user_id);

        $assignmentIds = $this->idsAllowing($links, ParentGuardianPermission::ViewAssignments);
        $progressIds = $this->idsAllowing($links, ParentGuardianPermission::ViewProgress);
        $recipients = $this->recipientsFor($assignmentIds);
        $progress = $this->progressFor($progressIds);

        $active = 0;
        $completed = 0;
        $attention = 0;
        foreach ($assignmentIds as $childId) {
            $counts = $this->assignmentCounts($recipients->get($childId, collect()));
            $active += (int) ($counts['active'] ?? 0);
            $completed += (int) ($counts['completed'] ?? 0);
            $attention += (int) ($counts['needs_attention'] ?? 0);
        }

        $practiceWeek = 0;
        $lastActivity = null;
        foreach ($progressIds as $childId) {
            $row = $progress->get($childId);
            if (! is_array($row)) {
                continue;
            }
            $practiceWeek += (int) ($row['practice_ayahs_week'] ?? 0);
            $at = $row['last_activity_at'] ?? null;
            if (is_string($at) && ($lastActivity === null || $at > $lastActivity)) {
                $lastActivity = $at;
            }
        }

        return [
            'linked_children' => count($studentIds),
            'assignments_active' => $active,
            'assignments_completed' => $completed,
            'assignments_needs_attention' => $attention,
            'practice_ayahs_week' => $practiceWeek,
            'last_family_activity_at' => $lastActivity,
        ];
    }

    /**
     * Children's overview for native widgets — weekly assignments, attendance, and
     * progress with teacher-verified counts separated from app-assisted counts.
     *
     * @return array<string, mixed>
     */
    public function widgetChildrenOverview(User $parent, ?int $focusStudentId = null): array
    {
        $scope = $this->widgetScope($parent, $focusStudentId);
        if ($scope === null) {
            return $this->emptyWidgetScope($focusStudentId);
        }

        [
            'student_ids' => $studentIds,
            'focus_child_index' => $focusChildIndex,
            'scope' => $scopeMode,
            'links' => $links,
            'assignment_ids' => $assignmentIds,
            'progress_ids' => $progressIds,
            'attendance_ids' => $attendanceIds,
        ] = $scope;

        $indexMap = $this->childIndexMap($studentIds);
        $recipients = $this->recipientsFor($studentIds);
        $progress = $this->progressFor($progressIds);

        $timezone = $this->practicePreferences->timezone($parent);
        $snapshots = $this->homework->forStudents($studentIds, null, 'week', $timezone);

        $active = 0;
        $completed = 0;
        $attention = 0;
        $weeklyCompleted = 0;
        $weeklyDue = 0;
        $practiceWeek = 0;
        $teacherVerified = 0;
        $appAssisted = 0;
        $selfReported = 0;
        $lastActivity = null;
        $children = [];

        foreach ($studentIds as $childId) {
            $childRecipients = $recipients->get($childId, collect());
            $canAssignments = in_array($childId, $assignmentIds, true);
            $canProgress = in_array($childId, $progressIds, true);
            $canAttendance = in_array($childId, $attendanceIds, true);

            if ($canAssignments) {
                $counts = $this->assignmentCounts($childRecipients);
                $active += (int) ($counts['active'] ?? 0);
                $completed += (int) ($counts['completed'] ?? 0);
                $attention += (int) ($counts['needs_attention'] ?? 0);
                $weekly = $this->weeklyProgressSnapshot(
                    $childRecipients,
                    0,
                    true,
                    false,
                );
                $weeklyCompleted += (int) ($weekly['completed'] ?? 0);
                $weeklyDue += (int) ($weekly['due'] ?? 0);
            }

            if ($canProgress) {
                $row = $progress->get($childId);
                if (is_array($row)) {
                    $practiceWeek += (int) ($row['practice_ayahs_week'] ?? 0);
                    $at = $row['last_activity_at'] ?? null;
                    if (is_string($at) && ($lastActivity === null || $at > $lastActivity)) {
                        $lastActivity = $at;
                    }
                }
            }

            $monitoring = is_array($snapshots[$childId] ?? null) ? $snapshots[$childId] : [];
            $evidence = is_array($monitoring['evidence'] ?? null) ? $monitoring['evidence'] : [];
            $teacherVerified += (int) ($evidence['teacher_verified'] ?? 0);
            $appAssisted += (int) ($evidence['ai_wording'] ?? 0);
            $selfReported += (int) ($evidence['self_reported'] ?? 0);

            $attendance = is_array($monitoring['attendance'] ?? null) ? $monitoring['attendance'] : [];
            $attendanceConcern = $canAttendance
                && in_array((string) ($attendance['latest_status'] ?? ''), ['absent', 'late'], true);

            $childWeekly = $canAssignments
                ? $this->weeklyProgressSnapshot($childRecipients, 0, true, false)
                : null;
            $childPractice = $canProgress
                ? (int) (($progress->get($childId) ?? [])['practice_ayahs_week'] ?? 0)
                : 0;

            $children[] = array_filter([
                'child_index' => $indexMap[$childId] ?? null,
                'assignments_needs_attention' => $canAssignments ? (int) ($this->assignmentCounts($childRecipients)['needs_attention'] ?? 0) : null,
                'weekly_assignments_completed' => $canAssignments ? (int) ($childWeekly['completed'] ?? 0) : null,
                'weekly_assignments_due' => $canAssignments ? (int) ($childWeekly['due'] ?? 0) : null,
                'practice_ayahs_week' => $canProgress ? $childPractice : null,
                'attendance_needs_attention' => $canAttendance ? $attendanceConcern : null,
            ], fn ($value) => $value !== null);
        }

        $children = $focusStudentId !== null
            ? array_values(array_filter($children, fn (array $row) => (int) ($row['child_index'] ?? 0) === (int) ($focusChildIndex ?? 0)))
            : $children;

        return [
            'scope' => $scopeMode,
            'focus_child_index' => $focusChildIndex,
            'linked_children' => count($studentIds),
            'assignments_active' => $active,
            'assignments_completed' => $completed,
            'assignments_needs_attention' => $attention,
            'weekly_assignments_completed' => $weeklyCompleted,
            'weekly_assignments_due' => $weeklyDue,
            'practice_ayahs_week' => $practiceWeek,
            'last_family_activity_at' => $lastActivity,
            'attendance_alert_count' => count($this->attendanceAlerts($attendanceIds, User::query()->whereIn('id', $attendanceIds)->get(['id', 'name']))),
            'progress_completions' => [
                'teacher_checked' => $teacherVerified,
                'app_assisted' => $appAssisted,
                'student_reported' => $selfReported,
            ],
            'children' => $children,
        ];
    }

    /**
     * Today's homework for native widgets — due today, overdue, and direct access
     * without names or feedback text.
     *
     * @return array<string, mixed>
     */
    public function widgetTodaysHomework(User $parent, ?int $focusStudentId = null): array
    {
        $scope = $this->widgetScope($parent, $focusStudentId);
        if ($scope === null) {
            return [
                ...$this->emptyWidgetScope($focusStudentId),
                'assignments_shared' => false,
                'due_today_count' => 0,
                'overdue_count' => 0,
                'items' => [],
            ];
        }

        [
            'student_ids' => $studentIds,
            'focus_child_index' => $focusChildIndex,
            'scope' => $scopeMode,
            'assignment_ids' => $assignmentIds,
        ] = $scope;

        if ($assignmentIds === []) {
            return [
                'scope' => $scopeMode,
                'focus_child_index' => $focusChildIndex,
                'linked_children' => count($studentIds),
                'assignments_shared' => false,
                'due_today_count' => 0,
                'overdue_count' => 0,
                'items' => [],
            ];
        }

        $indexMap = $this->childIndexMap($studentIds);
        $children = User::query()->whereIn('id', $studentIds)->orderBy('name')->get(['id', 'name']);
        $recipients = $this->recipientsFor($assignmentIds);
        $timezone = $this->practicePreferences->timezone($parent);
        $today = Carbon::now($timezone);

        $dueToday = 0;
        $overdue = 0;
        $items = [];

        foreach ($children as $child) {
            $childId = (int) $child->id;
            if (! in_array($childId, $assignmentIds, true)) {
                continue;
            }
            $childRow = ['id' => $childId, 'name' => $child->name];
            foreach ($this->homeworkRows($childRow, $recipients->get($childId, collect())) as $row) {
                $isOverdue = (bool) ($row['overdue'] ?? false);
                $dueAt = isset($row['due_at']) ? Carbon::parse((string) $row['due_at'])->timezone($timezone) : null;
                $isToday = $dueAt !== null
                    && ! $isOverdue
                    && $dueAt->isSameDay($today);

                if (! $isOverdue && ! $isToday) {
                    continue;
                }

                if ($isOverdue) {
                    $overdue++;
                } else {
                    $dueToday++;
                }

                $surahName = (string) ($row['surah_name'] ?? '');
                $ayahStart = (int) ($row['ayah_start'] ?? 0);
                $ayahEnd = (int) ($row['ayah_end'] ?? 0);
                $surahLabel = $surahName !== '' && $ayahStart > 0
                    ? sprintf('%s %d–%d', $surahName, $ayahStart, $ayahEnd > 0 ? $ayahEnd : $ayahStart)
                    : ($surahName !== '' ? $surahName : null);

                $items[] = [
                    'recipient_id' => (int) $row['id'],
                    'child_id' => $childId,
                    'child_index' => $indexMap[$childId] ?? null,
                    'surah_label' => $surahLabel,
                    'activity' => $row['activity'] ?? null,
                    'status' => $row['display_status'] ?? $row['status'] ?? null,
                    'overdue' => $isOverdue,
                    'due_today' => $isToday,
                    'due_at' => $row['due_at'] ?? null,
                ];
            }
        }

        usort($items, function (array $a, array $b) {
            return [(bool) ($b['overdue'] ?? false), (string) ($a['due_at'] ?? '')] <=> [(bool) ($a['overdue'] ?? false), (string) ($b['due_at'] ?? '')];
        });

        return [
            'scope' => $scopeMode,
            'focus_child_index' => $focusChildIndex,
            'linked_children' => count($studentIds),
            'assignments_shared' => true,
            'due_today_count' => $dueToday,
            'overdue_count' => $overdue,
            'items' => array_slice($items, 0, 5),
        ];
    }

    /**
     * Teacher updates for native widgets — counts only; no excerpts, audio, or names.
     *
     * @return array<string, mixed>
     */
    public function widgetTeacherUpdates(User $parent, ?int $focusStudentId = null): array
    {
        $scope = $this->widgetScope($parent, $focusStudentId);
        if ($scope === null) {
            return [
                ...$this->emptyWidgetScope($focusStudentId),
                'messages_shared' => false,
                'unread_feedback_count' => 0,
                'unread_messages_count' => 0,
                'attendance_alert_count' => 0,
                'unread_total' => 0,
                'last_update_at' => null,
            ];
        }

        [
            'student_ids' => $studentIds,
            'focus_child_index' => $focusChildIndex,
            'scope' => $scopeMode,
            'assignment_ids' => $assignmentIds,
            'message_ids' => $messageIds,
            'attendance_ids' => $attendanceIds,
        ] = $scope;

        $messageScope = $focusStudentId !== null
            ? array_values(array_intersect($messageIds, [$focusStudentId]))
            : $messageIds;

        $unreadFeedback = 0;
        $lastUpdate = null;

        if ($messageScope !== []) {
            $unreadFeedback = (int) TeacherNote::query()
                ->whereIn('student_id', $messageScope)
                ->where('kind', TeacherNoteKind::Feedback->value)
                ->where(function ($query) {
                    $query->where(function ($inner) {
                        $inner->whereNotNull('body')->where('body', '!=', '');
                    })->orWhereNotNull('audio_path');
                })
                ->whereNull('read_at')
                ->count();

            $latest = TeacherNote::query()
                ->whereIn('student_id', $messageScope)
                ->whereIn('kind', [TeacherNoteKind::Feedback->value, TeacherNoteKind::TeacherMessage->value])
                ->latest('created_at')
                ->value('created_at');
            if ($latest !== null) {
                $lastUpdate = Carbon::parse($latest)->toIso8601String();
            }
        }

        $unreadMessages = $this->unreadMessages($parent, $messageScope);
        $attendanceAlerts = $this->attendanceAlerts(
            $focusStudentId !== null ? array_values(array_intersect($attendanceIds, [$focusStudentId])) : $attendanceIds,
            User::query()->whereIn('id', $attendanceIds)->get(['id', 'name']),
        );

        return [
            'scope' => $scopeMode,
            'focus_child_index' => $focusChildIndex,
            'linked_children' => count($studentIds),
            'messages_shared' => $messageIds !== [],
            'assignments_shared' => $assignmentIds !== [],
            'unread_feedback_count' => $unreadFeedback,
            'unread_messages_count' => $unreadMessages,
            'attendance_alert_count' => count($attendanceAlerts),
            'unread_total' => $unreadFeedback + $unreadMessages,
            'last_update_at' => $lastUpdate,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function widgetScope(User $parent, ?int $focusStudentId): ?array
    {
        ParentFeatures::abortUnlessEnabled();

        $authorized = $this->access->authorizedStudentIds($parent)->values()->all();
        if ($authorized === []) {
            return null;
        }

        if ($focusStudentId !== null && $focusStudentId > 0) {
            if (! in_array($focusStudentId, $authorized, true)) {
                return null;
            }
            $studentIds = [$focusStudentId];
            $scopeMode = 'child';
        } else {
            $studentIds = User::query()
                ->whereIn('id', $authorized)
                ->orderBy('name')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->values()
                ->all();
            $scopeMode = 'family';
        }

        $links = ParentStudentLink::query()
            ->where('parent_user_id', $parent->id)
            ->whereIn('student_user_id', $studentIds)
            ->where('status', ParentLinkStatus::Approved->value)
            ->get()
            ->keyBy(fn (ParentStudentLink $link) => (int) $link->student_user_id);

        $indexMap = $this->childIndexMap(
            User::query()->whereIn('id', $authorized)->orderBy('name')->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
        );

        return [
            'student_ids' => $studentIds,
            'focus_child_index' => $focusStudentId !== null ? ($indexMap[$focusStudentId] ?? null) : null,
            'scope' => $scopeMode,
            'links' => $links,
            'assignment_ids' => $this->idsAllowing($links, ParentGuardianPermission::ViewAssignments),
            'progress_ids' => $this->idsAllowing($links, ParentGuardianPermission::ViewProgress),
            'message_ids' => $this->idsAllowing($links, ParentGuardianPermission::ViewMessages),
            'attendance_ids' => $this->idsAllowing($links, ParentGuardianPermission::ViewAttendance),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyWidgetScope(?int $focusStudentId): array
    {
        return [
            'scope' => $focusStudentId !== null ? 'child' : 'family',
            'focus_child_index' => null,
            'linked_children' => 0,
        ];
    }

    /**
     * @param  list<int>  $orderedStudentIds
     * @return array<int, int>
     */
    private function childIndexMap(array $orderedStudentIds): array
    {
        $map = [];
        $index = 1;
        foreach ($orderedStudentIds as $studentId) {
            $map[(int) $studentId] = $index++;
        }

        return $map;
    }

    /**
     * @param  Collection<int, ParentStudentLink>  $links
     * @return list<int>
     */
    private function idsAllowing(Collection $links, ParentGuardianPermission $permission): array
    {
        return $links
            ->filter(fn (ParentStudentLink $link) => $link->allowsPermission($permission->value))
            ->map(fn (ParentStudentLink $link) => (int) $link->student_user_id)
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $studentIds
     * @return Collection<int, string>
     */
    private function groupsFor(array $studentIds): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        return GroupMembership::query()
            ->whereIn('user_id', $studentIds)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->with('learningGroup:id,name')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (GroupMembership $membership) => (int) $membership->user_id)
            ->map(fn (Collection $rows) => $rows->first()?->learningGroup?->name)
            ->filter();
    }

    /**
     * @param  list<int>  $studentIds
     * @return Collection<int, Collection<int, array{id: int, name: string}>>
     */
    private function teachersFor(array $studentIds): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        $memberships = GroupMembership::query()
            ->whereIn('user_id', $studentIds)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->get(['user_id', 'learning_group_id']);

        $groupIds = $memberships->pluck('learning_group_id')->unique()->values();
        if ($groupIds->isEmpty()) {
            return collect();
        }

        $teachers = GroupMembership::query()
            ->whereIn('learning_group_id', $groupIds)
            ->where('membership_role', MembershipRole::Teacher->value)
            ->where('status', MembershipStatus::Approved->value)
            ->with('user:id,name')
            ->get()
            ->groupBy('learning_group_id');

        return $memberships->groupBy(fn (GroupMembership $membership) => (int) $membership->user_id)
            ->map(function (Collection $rows) use ($teachers) {
                return $rows->flatMap(function (GroupMembership $membership) use ($teachers) {
                    return $teachers->get($membership->learning_group_id, collect())
                        ->map(fn (GroupMembership $teacher) => $teacher->user)
                        ->filter();
                })
                    ->unique('id')
                    ->reject(fn (User $teacher) => $rows->contains(fn (GroupMembership $membership) => (int) $membership->user_id === (int) $teacher->id))
                    ->map(fn (User $teacher) => [
                        'id' => (int) $teacher->id,
                        'name' => $teacher->name,
                    ])
                    ->values();
            });
    }

    /**
     * @param  list<int>  $studentIds
     * @return Collection<int, Collection<int, TeacherAssignmentRecipient>>
     */
    private function recipientsFor(array $studentIds): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        return TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $studentIds)
            ->with('assignment.teacher:id,name')
            ->get()
            ->groupBy(fn (TeacherAssignmentRecipient $recipient) => (int) $recipient->student_id);
    }

    /**
     * @param  list<int>  $studentIds
     * @return Collection<int, LearningPlan>
     */
    private function plansFor(array $studentIds): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        return LearningPlan::query()
            ->whereIn('student_id', $studentIds)
            ->where('status', LearningPlanStatus::Active->value)
            ->orderByDesc('id')
            ->get()
            ->unique(fn (LearningPlan $plan) => (int) $plan->student_id)
            ->keyBy(fn (LearningPlan $plan) => (int) $plan->student_id);
    }

    /**
     * @param  list<int>  $studentIds
     * @return Collection<int, array{recent_ayahs: int, last_activity_at: ?string}>
     */
    private function progressFor(array $studentIds): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        $since = now()->subDays(self::RECENT_DAYS);

        $weekStart = now()->startOfWeek();

        return MemorisationProgress::query()
            ->whereIn('user_id', $studentIds)
            ->groupBy('user_id')
            ->selectRaw(
                'user_id, MAX(created_at) as last_activity_at, '
                .'SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as recent_ayahs, '
                .'SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as practice_ayahs_week',
                [$since, $weekStart],
            )
            ->get()
            ->mapWithKeys(function (MemorisationProgress $row) {
                $latest = $row->getAttribute('last_activity_at');

                return [(int) $row->user_id => [
                    'recent_ayahs' => (int) $row->getAttribute('recent_ayahs'),
                    'practice_ayahs_week' => (int) $row->getAttribute('practice_ayahs_week'),
                    'last_activity_at' => $latest ? Carbon::parse($latest)->toIso8601String() : null,
                ]];
            });
    }

    /**
     * @param  list<int>  $studentIds
     */
    private function unreadMessages(User $parent, array $studentIds): int
    {
        if ($studentIds === []) {
            return 0;
        }

        return TeacherNote::query()
            ->where('parent_user_id', $parent->id)
            ->whereIn('student_id', $studentIds)
            ->where('kind', TeacherNoteKind::TeacherMessage->value)
            ->whereNotNull('parent_user_id')
            ->whereNull('read_at')
            ->count();
    }

    /**
     * @param  list<int>  $studentIds
     * @return Collection<int, array<string, mixed>>
     */
    private function feedbackFor(array $studentIds): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        $audio = app(TeacherAssignmentMessageAudioService::class);

        return TeacherNote::query()
            ->whereIn('student_id', $studentIds)
            ->where('kind', TeacherNoteKind::Feedback->value)
            ->where(function ($query) {
                $query->where(function ($inner) {
                    $inner->whereNotNull('body')->where('body', '!=', '');
                })->orWhereNotNull('audio_path');
            })
            ->with(['teacher:id,name', 'student:id,name'])
            ->latest('id')
            ->limit(8)
            ->get()
            ->map(function (TeacherNote $note) use ($audio) {
                $body = trim((string) $note->body);
                $clip = $audio->payload($note);

                return [
                    'id' => (int) $note->id,
                    'child_id' => (int) $note->student_id,
                    'child_name' => $note->student?->name,
                    'teacher_id' => (int) $note->teacher_id,
                    'teacher_name' => $note->teacher?->name,
                    'excerpt' => $body !== '' ? mb_substr($body, 0, 180) : '',
                    'audio' => $clip,
                    'unread' => $note->read_at === null,
                    'at' => $note->created_at?->toIso8601String(),
                ];
            })
            ->filter(fn (array $row) => ($row['excerpt'] !== '' || ($row['audio']['available'] ?? false)) && $row['child_name'] !== null)
            ->values();
    }

    /**
     * @param  Collection<int, TeacherAssignmentRecipient>  $recipients
     * @return array{active: int, completed: int, needs_attention: int}
     */
    private function assignmentCounts(Collection $recipients): array
    {
        $active = 0;
        $completed = 0;
        $attention = 0;
        foreach ($recipients as $recipient) {
            if ($recipient->status === AssignmentStatus::Completed) {
                $completed++;

                continue;
            }
            $active++;
            if ($this->isOverdue($recipient)) {
                $attention++;
            }
        }

        return [
            'active' => $active,
            'completed' => $completed,
            'needs_attention' => $attention,
        ];
    }

    /**
     * @param  Collection<int, TeacherAssignmentRecipient>  $recipients
     * @return array<string, mixed>|null
     */
    private function learningArea(?LearningPlan $plan, Collection $recipients): ?array
    {
        $open = $recipients->first(fn (TeacherAssignmentRecipient $recipient) => $recipient->status !== AssignmentStatus::Completed);
        $assignment = $open?->assignment ?? $recipients->first()?->assignment;
        if ($plan === null && $assignment === null) {
            return null;
        }

        return [
            'plan_title' => $plan?->title,
            'activity' => $assignment?->activity,
            'surah_name' => $assignment ? QuranMetadata::name((int) $assignment->surah_number) : null,
            'ayah_start' => $assignment ? (int) $assignment->ayah_start : null,
            'ayah_end' => $assignment ? (int) $assignment->ayah_end : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $child
     * @param  Collection<int, TeacherAssignmentRecipient>  $recipients
     * @return Collection<int, array<string, mixed>>
     */
    private function homeworkRows(array $child, Collection $recipients): Collection
    {
        return $recipients
            ->filter(fn (TeacherAssignmentRecipient $recipient) => $recipient->status !== AssignmentStatus::Completed && $recipient->assignment !== null)
            ->map(function (TeacherAssignmentRecipient $recipient) use ($child) {
                $assignment = $recipient->assignment;
                $display = $this->assignments->displayStatusForRecipient($recipient);
                $dueAt = $assignment->due_at;
                $overdue = $display === 'overdue';

                return [
                    'id' => (int) $recipient->id,
                    'child_id' => (int) $child['id'],
                    'child_name' => $child['name'],
                    'teacher_name' => $assignment->teacher?->name,
                    'activity' => $assignment->activity,
                    'surah_name' => QuranMetadata::name((int) $assignment->surah_number),
                    'ayah_start' => (int) $assignment->ayah_start,
                    'ayah_end' => (int) $assignment->ayah_end,
                    'status' => $display,
                    'display_status' => $display,
                    'overdue' => $overdue,
                    'due_soon' => ! $overdue
                        && $display !== 'completed'
                        && $dueAt !== null
                        && $dueAt->isFuture()
                        && $dueAt->lte(now()->addHours(48)),
                    'due_at' => $dueAt?->toIso8601String(),
                    'feedback' => $assignment->feedback ? mb_substr(trim((string) $assignment->feedback), 0, 180) : null,
                ];
            });
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $children
     * @param  Collection<int, Collection<int, TeacherAssignmentRecipient>>  $recipients
     * @return list<array<string, mixed>>
     */
    private function activityRows(Collection $children, Collection $recipients): array
    {
        $rows = collect();
        foreach ($children as $child) {
            if ($child['permissions']['progress'] && ! empty($child['progress']['last_activity_at'])) {
                $rows->push([
                    'id' => 'progress-'.$child['id'],
                    'child_id' => $child['id'],
                    'child_name' => $child['name'],
                    'kind' => 'practice',
                    'at' => $child['progress']['last_activity_at'],
                    'recent_ayahs' => (int) $child['progress']['recent_ayahs'],
                    'activity' => $child['learning']['activity'] ?? null,
                    'surah_name' => $child['learning']['surah_name'] ?? null,
                ]);
            }
            if (! $child['permissions']['assignments']) {
                continue;
            }
            $done = $recipients->get($child['id'], collect())
                ->filter(fn (TeacherAssignmentRecipient $recipient) => $recipient->status === AssignmentStatus::Completed)
                ->sortByDesc(fn (TeacherAssignmentRecipient $recipient) => $recipient->completed_at?->getTimestamp() ?? 0)
                ->first();
            if ($done instanceof TeacherAssignmentRecipient && $done->assignment !== null) {
                $rows->push([
                    'id' => 'completed-'.$done->id,
                    'child_id' => $child['id'],
                    'child_name' => $child['name'],
                    'kind' => 'completed',
                    'at' => ($done->completed_at ?? $done->updated_at)?->toIso8601String(),
                    'activity' => $done->assignment->activity,
                    'surah_name' => QuranMetadata::name((int) $done->assignment->surah_number),
                    'ayah_start' => (int) $done->assignment->ayah_start,
                    'ayah_end' => (int) $done->assignment->ayah_end,
                ]);
            }
        }

        return $rows->sortByDesc('at')->take(8)->values()->all();
    }

    private function isOverdue(TeacherAssignmentRecipient $recipient): bool
    {
        return $this->assignments->displayStatusForRecipient($recipient) === 'overdue';
    }

    /**
     * @param  Collection<int, TeacherAssignmentRecipient>  $recipients
     * @return array{completed: int, due: int, practice_ayahs: int}|null
     */
    private function weeklyProgressSnapshot(
        Collection $recipients,
        int $practiceAyahsWeek,
        bool $canAssignments,
        bool $canProgress,
    ): ?array {
        if (! $canAssignments && ! $canProgress) {
            return null;
        }

        $completed = 0;
        $due = 0;
        if ($canAssignments) {
            $start = now()->startOfWeek();
            $end = now()->endOfWeek();
            foreach ($recipients as $recipient) {
                $assignment = $recipient->assignment;
                if ($assignment === null) {
                    continue;
                }
                $dueAt = $assignment->due_at;
                if ($recipient->status === AssignmentStatus::Completed) {
                    $finished = $recipient->completed_at ?? $recipient->updated_at;
                    if ($finished !== null && $finished->between($start, $end)) {
                        $completed++;
                    }

                    continue;
                }
                if ($dueAt !== null && $dueAt->between($start, $end)) {
                    $due++;
                }
            }
        }

        return [
            'completed' => $completed,
            'due' => $due,
            'practice_ayahs' => $canProgress ? $practiceAyahsWeek : 0,
        ];
    }

    /**
     * @param  list<int>  $studentIds
     * @param  Collection<int, User>  $children
     * @return list<array{child_id: int, child_name: string, date: string, status: string}>
     */
    private function attendanceAlerts(array $studentIds, Collection $children): array
    {
        if ($studentIds === []) {
            return [];
        }

        $names = $children->mapWithKeys(fn (User $child) => [(int) $child->id => $child->name]);

        return TeacherAttendanceRecord::query()
            ->whereIn('student_id', $studentIds)
            ->whereIn('status', ['absent', 'late'])
            ->whereDate('attendance_date', '>=', now()->subDays(14)->toDateString())
            ->orderByDesc('attendance_date')
            ->limit(6)
            ->get(['student_id', 'attendance_date', 'status'])
            ->map(fn (TeacherAttendanceRecord $record) => [
                'child_id' => (int) $record->student_id,
                'child_name' => (string) ($names->get((int) $record->student_id) ?? ''),
                'date' => $record->attendance_date->toDateString(),
                'status' => (string) $record->status,
            ])
            ->filter(fn (array $row) => $row['child_name'] !== '')
            ->values()
            ->all();
    }
}
