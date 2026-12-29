<?php

namespace App\Services\Teacher;

use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LearningPlanStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\OrganisationType;
use App\Enums\RevisionRecommendationStatus;
use App\Enums\TeacherHomeworkProgressStatus;
use App\Enums\TeacherNoteKind;
use App\Enums\UserSessionStatus;
use App\Models\AiReciteAttempt;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationPracticePlan;
use App\Models\MemorisationProgress;
use App\Models\MemorisationWeakSpot;
use App\Models\OrganisationMembership;
use App\Models\RevisionRecommendation;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAttendanceRecord;
use App\Models\TeacherHomeworkProgressAssessment;
use App\Models\TeacherNote;
use App\Models\TeacherRecitationAssessment;
use App\Models\TeacherRecitationReview;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Achievements\PracticePreferences;
use App\Services\DashboardService;
use App\Services\Learning\AiReciteAttemptAudioService;
use App\Services\Learning\HomeworkLessonMonitor;
use App\Services\Learning\StudentCircleService;
use App\Services\Organisations\GroupMembershipService;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Support\AiReciteWordIssues;
use App\Support\ProfileAvatar;
use App\Support\QuranMetadata;
use App\Support\Registration\OrganisationName;
use App\Support\TeacherDashboardGuidance;
use App\Support\TeacherFeatures;
use App\Support\TeacherGettingStarted;
use App\Support\TeacherRecitationWordEvidence;
use App\Support\TeacherStudentLessonContext;
use App\Support\TeacherTaskState;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TeacherDashboardService
{
    public function __construct(
        private readonly StudentAccessAuthorizer $access,
        private readonly TeacherAssignmentService $assignments,
        private readonly GroupMembershipService $memberships,
        private readonly AiReciteAttemptAudioService $audio,
        private readonly TeacherAttendanceService $attendance,
        private readonly TeacherDirectMessageService $directMessages,
        private readonly LearningPlanService $learningPlans,
        private readonly RecitationDifficultyService $difficulties,
        private readonly TeacherWordCoachingService $wordCoachings,
        private readonly StudentCircleService $circle,
        private readonly HomeworkLessonMonitor $homework,
        private readonly PracticePreferences $practicePreferences,
        private readonly ClassLearningPerformanceService $classPerformance,
    ) {}

    /**
     * Privacy-safe aggregate for native home-screen widgets. No student names,
     * recordings or message bodies.
     *
     * @return array<string, mixed>
     */
    public function widgetDailyOverview(User $teacher): array
    {
        TeacherFeatures::abortUnlessEnabled();

        $ids = $this->access->authorizedStudentIds($teacher)->all();
        if ($ids !== []) {
            $this->assignments->refreshStatuses($teacher, $ids);
        }

        $assignments = $this->assignmentCounts($teacher, $ids);
        $review = $this->recitationsAwaitingReview($teacher, $ids);
        $unread = $this->unreadMessageSnapshot($teacher, $ids);

        return [
            'authorised_students' => count($ids),
            'assignments_outstanding' => (int) ($assignments['outstanding'] ?? 0),
            'assignments_overdue' => (int) ($assignments['overdue'] ?? 0),
            'assignments_pending' => (int) ($assignments['pending'] ?? 0),
            'assignments_awaiting_confirmation' => (int) ($assignments['awaiting_confirmation'] ?? 0),
            'recitations_awaiting_review' => (int) ($review['count'] ?? 0),
            'unread_messages' => (int) ($unread['count'] ?? 0),
        ];
    }

    /**
     * Actionable native widget: recitation reviews, overdue work, unread messages.
     *
     * @return array<string, mixed>
     */
    public function widgetTodaysTeaching(User $teacher, ?int $learningGroupId = null): array
    {
        TeacherFeatures::abortUnlessEnabled();

        $scope = $this->widgetClassScope($teacher, $learningGroupId);
        $ids = $scope['student_ids'];
        if ($ids !== []) {
            $this->assignments->refreshStatuses($teacher, $ids);
        }

        $assignments = $this->assignmentCounts($teacher, $ids);
        $review = $this->recitationsAwaitingReview($teacher, $ids);
        $unread = $this->unreadMessageSnapshot($teacher, $ids);
        $first = is_array($review['actionable'][0] ?? null) ? $review['actionable'][0] : null;
        $primaryReview = null;
        if ($first) {
            $primaryReview = [
                'student_id' => (int) ($first['student_id'] ?? 0),
                'student_name' => $first['student_name'] ?? null,
                'attempt_id' => (int) ($first['id'] ?? 0),
                'surah_name' => $first['surah_name'] ?? null,
                'submitted_at' => $first['created_at'] ?? null,
            ];
        }

        return [
            'learning_group_id' => $scope['learning_group_id'],
            'classes' => $scope['classes'],
            'pending_recitation_reviews' => (int) ($review['count'] ?? 0),
            'overdue_assignments' => (int) ($assignments['overdue'] ?? 0),
            'unread_messages' => (int) ($unread['count'] ?? 0),
            'submissions_awaiting_confirmation' => (int) ($assignments['awaiting_confirmation'] ?? 0),
            'primary_review' => $primaryReview,
        ];
    }

    /**
     * Students with missed assignments, recurring weak spots, or revision concerns only.
     *
     * @return array<string, mixed>
     */
    public function widgetStudentsNeedingAttention(User $teacher, ?int $learningGroupId = null, int $limit = 5): array
    {
        TeacherFeatures::abortUnlessEnabled();

        $scope = $this->widgetClassScope($teacher, $learningGroupId);
        $limit = min(10, max(1, $limit));
        $filters = [
            'attention' => '1',
            'sort' => 'attention',
            'per_page' => 50,
            'page' => 1,
        ];
        if ($scope['learning_group_id'] !== null) {
            $filters['group_id'] = (int) $scope['learning_group_id'];
        }

        $page = $this->students($teacher, $filters);
        $concernCodes = ['missed_assignment', 'repeated_mistakes', 'revision_overdue', 'revision_inconsistent'];
        $rows = collect($page['data'] ?? [])
            ->map(function (array $student) use ($concernCodes) {
                $reasons = $this->widgetAttentionReasons($student);
                $matched = array_values(array_intersect($reasons, $concernCodes));
                if ($matched === []) {
                    return null;
                }

                return [
                    'student_id' => (int) $student['id'],
                    'student_name' => $student['name'] ?? null,
                    'reasons' => $matched,
                    'summary' => $this->widgetAttentionSummary($student, $matched),
                    'section' => $this->widgetAttentionSection($matched, $student),
                ];
            })
            ->filter()
            ->take($limit)
            ->values()
            ->all();

        $total = collect($page['data'] ?? [])
            ->filter(fn (array $student) => array_intersect($this->widgetAttentionReasons($student), $concernCodes) !== [])
            ->count();

        return [
            'learning_group_id' => $scope['learning_group_id'],
            'classes' => $scope['classes'],
            'total' => $total,
            'students' => $rows,
        ];
    }

    /**
     * @return array{
     *     learning_group_id: int|null,
     *     classes: list<array{id: int, name: string}>,
     *     student_ids: list<int>
     * }
     */
    private function widgetClassScope(User $teacher, ?int $learningGroupId): array
    {
        $classes = LearningGroup::query()
            ->whereIn('id', $this->access->teacherGroupIds($teacher))
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (LearningGroup $group) => [
                'id' => (int) $group->id,
                'name' => $group->name,
            ])
            ->all();

        $ids = $this->access->authorizedStudentIds($teacher)->all();
        $resolvedGroupId = null;
        if ($learningGroupId !== null && $learningGroupId > 0) {
            $allowed = $this->access->teacherGroupIds($teacher);
            if ($allowed->contains($learningGroupId)) {
                $resolvedGroupId = $learningGroupId;
                $inGroup = GroupMembership::query()
                    ->where('learning_group_id', $learningGroupId)
                    ->where('membership_role', MembershipRole::Student->value)
                    ->where('status', MembershipStatus::Approved->value)
                    ->whereIn('user_id', $ids)
                    ->pluck('user_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $ids = array_values(array_intersect($ids, $inGroup));
            } else {
                $ids = [];
            }
        }

        return [
            'learning_group_id' => $resolvedGroupId,
            'classes' => $classes,
            'student_ids' => $ids,
        ];
    }

    /**
     * @param  array<string, mixed>  $student
     * @return list<string>
     */
    private function widgetAttentionReasons(array $student): array
    {
        $codes = [];
        if ((int) ($student['assignments']['overdue'] ?? 0) > 0) {
            $codes[] = 'missed_assignment';
        }
        if ((int) ($student['recurring_weak'] ?? 0) > 0) {
            $codes[] = 'repeated_mistakes';
        }
        if ((int) ($student['revision_overdue'] ?? 0) > 0) {
            $codes[] = 'revision_overdue';
        }
        $monitorReasons = is_array($student['monitoring']['attention']['reasons'] ?? null)
            ? $student['monitoring']['attention']['reasons']
            : [];
        foreach ($monitorReasons as $reason) {
            if (! is_array($reason)) {
                continue;
            }
            if (($reason['code'] ?? '') === 'revision_inconsistent') {
                $codes[] = 'revision_inconsistent';
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * @param  list<string>  $reasons
     */
    private function widgetAttentionSummary(array $student, array $reasons): string
    {
        $parts = [];
        if (in_array('missed_assignment', $reasons, true)) {
            $parts[] = sprintf('%d overdue', (int) ($student['assignments']['overdue'] ?? 0));
        }
        if (in_array('repeated_mistakes', $reasons, true)) {
            $parts[] = sprintf('%d recurring weak ayah', (int) ($student['recurring_weak'] ?? 0));
        }
        if (in_array('revision_overdue', $reasons, true)) {
            $parts[] = sprintf('%d revision overdue', (int) ($student['revision_overdue'] ?? 0));
        }
        if (in_array('revision_inconsistent', $reasons, true)) {
            $parts[] = 'revision consistency concern';
        }

        return implode(' · ', $parts);
    }

    /**
     * @param  list<string>  $reasons
     */
    private function widgetAttentionSection(array $reasons, array $student): string
    {
        if (in_array('missed_assignment', $reasons, true) || in_array('revision_overdue', $reasons, true)) {
            return 'tasks';
        }
        if (in_array('repeated_mistakes', $reasons, true)) {
            return 'weak';
        }

        return 'revision';
    }

    /**
     * @return array<string, mixed>
     */
    public function overview(User $teacher, int $days): array
    {
        TeacherFeatures::abortUnlessEnabled();

        $days = in_array($days, [7, 30, 90], true) ? $days : 30;
        $cacheKey = sprintf('teacher.overview.v14.%d.%d', (int) $teacher->id, $days);

        $payload = Cache::remember($cacheKey, 60, function () use ($teacher, $days) {
            $ids = $this->access->authorizedStudentIds($teacher)->all();
            $this->assignments->refreshStatuses($teacher, $ids);
            $metrics = $this->metricsFor($teacher, $ids);
            $start = now()->subDays($days - 1)->startOfDay();

            $chart = $this->activityChart($ids, $start, $days);
            $insights = $this->classInsights($teacher, $ids, $start, $days);
            $trends = $this->assignmentTrends($teacher, $ids, $start, $days);
            $rates = collect($metrics)->pluck('ai_success_rate')->filter(fn ($rate) => $rate !== null);
            $attention = collect($metrics)->filter(fn (array $row) => $row['needs_attention'])->count();
            $active7 = collect($metrics)->filter(fn (array $row) => $row['active_7'])->count();
            $active30 = collect($metrics)->filter(fn (array $row) => $row['active_30'])->count();

            $recent = $this->activityLists($metrics);
            $homeworkPeriod = $days <= 7 ? 'week' : 'month';
            $homeworkSnapshots = $this->homework->forStudents(
                $ids,
                (int) $teacher->id,
                $homeworkPeriod,
                $this->practicePreferences->timezone($teacher),
            );
            $recent['active'] = $this->withMonitoring($recent['active'], $homeworkSnapshots);
            $recent['inactive'] = $this->withMonitoring($recent['inactive'], $homeworkSnapshots);
            $attention = collect($metrics)
                ->filter(fn (array $row) => $row['needs_attention'])
                ->keys()
                ->merge(collect($homeworkSnapshots)->filter(
                    fn (array $row) => ($row['attention']['needs_attention'] ?? false) === true
                )->keys())
                ->unique()
                ->count();
            $assignments = $this->assignmentCounts($teacher, $ids);
            $completed = (int) ($assignments['completed'] ?? 0);
            $outstanding = (int) ($assignments['outstanding'] ?? 0);
            $totalTasks = $completed + $outstanding;
            $completionRate = $totalTasks > 0 ? round(($completed / $totalTasks) * 100, 1) : null;

            $strong = collect($metrics)->filter(fn (array $row) => ($row['recommendation']['type'] ?? null) === 'ready_next')->count();
            $developing = collect($metrics)->filter(fn (array $row) => in_array(($row['recommendation']['type'] ?? null), ['focus', 'needs_help'], true))->count();
            $reviewSnapshot = $this->recitationsAwaitingReview($teacher, $ids);
            $unreadSnapshot = $this->unreadMessageSnapshot($teacher, $ids);
            $hifz = app(StudentHifzProgressService::class);
            $planByStudent = $this->activePlanProgressByStudent($teacher, $ids);

            return [
                'teacher' => $this->teacherProfile($teacher),
                'days' => $days,
                'kpis' => [
                    'authorised_students' => count($ids),
                    'active_7_days' => $active7,
                    'active_30_days' => $active30,
                    'ai_success_rate' => $rates->isEmpty() ? null : round((float) $rates->avg(), 1),
                    'ai_success_students' => $rates->count(),
                    'needs_attention' => $attention,
                    'overdue_revisions' => collect($metrics)->sum('revision_overdue'),
                    'outstanding_assignments' => $outstanding,
                    'overdue_assignments' => $assignments['overdue'],
                    'open_recommendations' => RevisionRecommendation::query()
                        ->where('teacher_id', $teacher->id)
                        ->whereIn('status', [
                            RevisionRecommendationStatus::Pending->value,
                            RevisionRecommendationStatus::Accepted->value,
                        ])
                        ->count(),
                    'completion_rate' => $completionRate,
                ],
                'stage_distribution' => $this->stageDistribution($metrics),
                'class_performance' => $this->classPerformance->summarize($metrics, $planByStudent),
                'filter_counts' => [
                    'attention' => $attention,
                    'active' => $active7,
                    'inactive' => max(0, count($ids) - $active7),
                    'strong' => $strong,
                    'developing' => $developing,
                ],
                'chart' => $chart,
                'insights' => $insights,
                'trends' => $trends,
                'recently_active' => $recent['active'],
                'inactive' => $recent['inactive'],
                'recent_ai' => $this->recentAi($ids),
                'assignments' => $assignments,
                'class_progress' => $this->classProgressJudgements($teacher, $ids, $days),
                'homework' => $this->homework->rollup($homeworkSnapshots),
                'outstanding_revision' => $this->outstandingRevision($teacher, $ids),
                'awaiting_homework' => $this->awaitingHomework($teacher, $ids),
                'overdue_homework' => $this->overdueHomework($teacher, $ids),
                'revision_decisions' => $this->revisionDecisions($teacher),
                'plan_progress' => $this->planProgress($teacher),
                'hifz' => array_merge($hifz->classSummary($metrics), [
                    'unique_memorised_ayahs' => $hifz->uniqueMemorisedAyahs($ids),
                ]),
                'recent_completions' => $this->recentCompletions($teacher, $ids),
                'surahs' => $this->surahCatalog(),
                'roster' => $this->organisationRoster($teacher, $ids),
                'attention_preview' => $this->attentionPreviewRows($teacher, $ids, $metrics, $homeworkSnapshots, $planByStudent),
                'difficulty_queue' => $this->difficulties->reviewQueue($teacher, 10),
                'review_queue' => [
                    'actionable' => $reviewSnapshot['actionable'],
                    'reviewed' => $reviewSnapshot['reviewed'],
                    'history' => $reviewSnapshot['history'],
                ],
                'snapshot' => [
                    'recitations_awaiting_review' => $reviewSnapshot['count'],
                    'reviewed_recitations' => $reviewSnapshot['reviewed_count'],
                    'recitation_history' => $reviewSnapshot['history_count'],
                    'legacy_ai_only_unreviewed' => $reviewSnapshot['legacy_ai_only_unreviewed'],
                    'reviews_due_today' => (int) collect($metrics)->sum('revision_due_today'),
                    'submissions_awaiting_review' => (int) ($assignments['awaiting_confirmation'] ?? 0),
                    'review_student_id' => $reviewSnapshot['student_id'],
                    'review_attempt_id' => $reviewSnapshot['attempt_id'],
                    'overdue_tasks' => (int) ($assignments['overdue'] ?? 0),
                    'unread_messages' => $unreadSnapshot['count'],
                    'unread_student_id' => $unreadSnapshot['student_id'],
                    'attendance_unmarked_today' => $this->attendance->unmarkedTodayCount($teacher),
                ],
            ];
        });

        $snapshot = is_array($payload['snapshot'] ?? null) ? $payload['snapshot'] : [];
        $assignmentTotals = is_array($payload['assignments'] ?? null) ? $payload['assignments'] : [];
        $payload['getting_started'] = TeacherGettingStarted::state($teacher);
        $payload['guidance'] = TeacherDashboardGuidance::present(
            $teacher,
            $this->access->authorizedStudentIds($teacher)->all(),
            [
                'pending_reviews' => (int) ($snapshot['recitations_awaiting_review'] ?? 0)
                    + (int) ($snapshot['submissions_awaiting_review'] ?? 0),
                'reviewed_count' => (int) ($snapshot['reviewed_recitations'] ?? 0)
                    + (int) ($assignmentTotals['completed'] ?? 0),
                'review_student_id' => $snapshot['review_student_id'] ?? null,
                'review_attempt_id' => $snapshot['review_attempt_id'] ?? null,
            ],
        );

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function students(User $teacher, array $filters): array
    {
        TeacherFeatures::abortUnlessEnabled();

        $includeArchived = filter_var($filters['archived'] ?? false, FILTER_VALIDATE_BOOL);
        $ids = $includeArchived
            ? $this->access->archivedStudentIds($teacher)->all()
            : $this->access->authorizedStudentIds($teacher)->all();
        $this->assignments->refreshStatuses($teacher, $ids);
        $metrics = $this->metricsFor($teacher, $ids);
        $planByStudent = $this->activePlanProgressByStudent($teacher, $ids);
        $users = User::query()->whereIn('id', $ids)->orderBy('name')->get()->keyBy('id');
        $groups = $includeArchived
            ? $this->sharedArchivedGroups($teacher, $ids)
            : $this->sharedGroups($teacher, $ids);
        $archivedAtByStudent = $includeArchived ? $this->archivedAtByStudent($teacher, $ids) : collect();

        $unreadByStudent = $this->unreadMessageCountsByStudent($teacher, $ids);

        $rows = collect($ids)->map(function (int $id) use ($users, $metrics, $groups, $includeArchived, $archivedAtByStudent, $unreadByStudent) {
            $user = $users->get($id);
            if ($user === null) {
                return null;
            }
            $metric = $metrics[$id];

            return ProfileAvatar::mergeIntoUserArray([
                'id' => $id,
                'name' => $user->name,
                'email' => $user->email,
                'joined_at' => $user->created_at?->toIso8601String(),
                'is_archived' => $includeArchived,
                'archived_at' => $includeArchived
                    ? ($archivedAtByStudent->get($id)?->toIso8601String())
                    : null,
                'groups' => $groups->get($id, collect())->map(fn (LearningGroup $group) => [
                    'id' => (int) $group->id,
                    'name' => $group->name,
                ])->values()->all(),
                'sessions' => $metric['sessions'],
                'active_days' => $metric['active_days'],
                'ayahs_practised' => $metric['ayahs_practised'],
                'memorised_ayahs' => $metric['memorised_ayahs'],
                'learning_ayahs' => $metric['learning_ayahs'],
                'last_activity_at' => $metric['last_activity_at'],
                'ai_success_rate' => $metric['ai_success_rate'],
                'ai_attempts' => $metric['ai_attempts'],
                'weak_count' => $metric['weak_count'],
                'recurring_weak' => $metric['recurring_weak'],
                'weak_example' => $metric['weak_example'],
                'revision_overdue' => $metric['revision_overdue'],
                'revision_upcoming' => $metric['revision_upcoming'],
                'assignments' => $metric['assignments'],
                'needs_attention' => $metric['needs_attention'],
                'repeated_absence' => $metric['repeated_absence'],
                'active_7' => (bool) ($metric['active_7'] ?? false),
                'attention_awaiting_recipient_id' => $metric['attention_awaiting_recipient_id'] ?? null,
                'attention_awaiting_attempt_id' => $metric['attention_awaiting_attempt_id'] ?? null,
                'attention_overdue_recipient_id' => $metric['attention_overdue_recipient_id'] ?? null,
                'recommendation' => $metric['recommendation'],
                'unread_messages' => (int) ($unreadByStudent[$id] ?? 0),
            ], $user);
        })->filter()->values();

        $query = trim((string) ($filters['q'] ?? ''));
        if ($query !== '') {
            $rawTokens = preg_split('/\s+/u', $query, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $tokens = array_map(fn (string $token) => $this->foldTeacherStudentSearchText($token), $rawTokens);
            $rows = $rows->filter(function (array $row) use ($tokens) {
                $haystacks = [
                    $this->foldTeacherStudentSearchText((string) ($row['name'] ?? '')),
                    $this->foldTeacherStudentSearchText((string) ($row['email'] ?? '')),
                    (string) ($row['id'] ?? ''),
                ];
                foreach ($row['groups'] ?? [] as $group) {
                    $haystacks[] = $this->foldTeacherStudentSearchText((string) ($group['name'] ?? ''));
                }
                foreach (['name_ar', 'arabic_name'] as $key) {
                    if (! empty($row[$key])) {
                        $haystacks[] = $this->foldTeacherStudentSearchText((string) $row[$key]);
                    }
                }
                if (isset($row['alternate_names']) && is_array($row['alternate_names'])) {
                    foreach ($row['alternate_names'] as $alternate) {
                        $haystacks[] = $this->foldTeacherStudentSearchText((string) $alternate);
                    }
                }

                foreach ($tokens as $token) {
                    $matched = false;
                    foreach ($haystacks as $haystack) {
                        if ($haystack !== '' && str_contains($haystack, $token)) {
                            $matched = true;
                            break;
                        }
                    }
                    if (! $matched) {
                        return false;
                    }
                }

                return true;
            })->values();
        }

        $groupId = (int) ($filters['group_id'] ?? 0);
        if ($groupId > 0) {
            $rows = $rows->filter(function (array $row) use ($groupId) {
                return collect($row['groups'])->contains(fn (array $group) => (int) $group['id'] === $groupId);
            })->values();
        }

        $activity = (string) ($filters['activity'] ?? '');
        if ($activity === 'active_7') {
            $rows = $rows->filter(fn (array $row) => ($metrics[$row['id']]['active_7'] ?? false))->values();
        } elseif ($activity === 'active_30') {
            $rows = $rows->filter(fn (array $row) => ($metrics[$row['id']]['active_30'] ?? false))->values();
        } elseif ($activity === 'inactive_7') {
            $rows = $rows->filter(fn (array $row) => ! ($metrics[$row['id']]['active_7'] ?? false))->values();
        }

        $performance = (string) ($filters['performance'] ?? '');
        if ($performance === 'strong') {
            $rows = $rows->filter(fn (array $row) => ($row['recommendation']['type'] ?? null) === 'ready_next')->values();
        } elseif ($performance === 'developing') {
            $rows = $rows->filter(fn (array $row) => in_array(($row['recommendation']['type'] ?? null), ['focus', 'needs_help'], true))->values();
        } elseif ($performance === 'none') {
            $rows = $rows->filter(fn (array $row) => $row['ai_success_rate'] === null)->values();
        }

        $scoreMin = $filters['score_min'] ?? null;
        if ($scoreMin !== null && $scoreMin !== '') {
            $min = (float) $scoreMin;
            $rows = $rows->filter(fn (array $row) => $row['ai_success_rate'] !== null && $row['ai_success_rate'] >= $min)->values();
        }

        $scoreMax = $filters['score_max'] ?? null;
        if ($scoreMax !== null && $scoreMax !== '') {
            $max = (float) $scoreMax;
            $rows = $rows->filter(fn (array $row) => $row['ai_success_rate'] !== null && $row['ai_success_rate'] <= $max)->values();
        }

        $period = (string) ($filters['period'] ?? 'week');
        $period = $period === 'month' ? 'month' : 'week';
        $snapshots = $this->homework->forStudents(
            $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
            (int) $teacher->id,
            $period,
            $this->practicePreferences->timezone($teacher),
        );
        $rows = $rows->map(function (array $row) use ($snapshots, $metrics, $planByStudent) {
            $studentId = (int) $row['id'];
            $row['monitoring'] = $snapshots[$studentId] ?? null;
            if (($row['monitoring']['attention']['needs_attention'] ?? false) === true) {
                $row['needs_attention'] = true;
            }
            $metric = $metrics[$studentId] ?? [];
            $plan = $planByStudent[$studentId] ?? null;
            $row['learning_status'] = $this->classPerformance->learningStatus(
                $metric,
                is_array($row['recommendation'] ?? null) ? $row['recommendation'] : [],
                $plan,
            );
            $row['revision_consistency'] = $this->classPerformance->revisionConsistency($row['monitoring']);
            $row['last_teacher_assessment'] = $metric['last_teacher_assessment'] ?? null;
            $row['wording_trend'] = $metric['wording_trend'] ?? null;

            return $row;
        });
        if ((string) ($filters['attention'] ?? '') === '1') {
            $rows = $rows->filter(fn (array $row) => $row['needs_attention'])->values();
        }
        if ((string) ($filters['homework'] ?? '') === '1') {
            $rows = $rows->filter(fn (array $row) => ($row['monitoring']['attention']['needs_attention'] ?? false) === true)->values();
        }

        $learningStatus = (string) ($filters['learning_status'] ?? '');
        if ($learningStatus !== '') {
            $rows = $rows->filter(
                fn (array $row) => ($row['learning_status']['key'] ?? '') === $learningStatus,
            )->values();
        }

        $progressJudgement = (string) ($filters['progress_judgement'] ?? '');
        if (in_array($progressJudgement, ['improving', 'on_track', 'requires_support', 'not_assessed'], true)) {
            $progressDays = (int) ($filters['days'] ?? 30);
            $progressDays = in_array($progressDays, [7, 30, 90], true) ? $progressDays : 30;
            $progress = $this->classProgressJudgements(
                $teacher,
                $rows->pluck('id')->map(fn ($id) => (int) $id)->all(),
                $progressDays,
            );
            $allowed = array_fill_keys($progress['student_ids'][$progressJudgement] ?? [], true);
            $rows = $rows->filter(fn (array $row) => isset($allowed[(int) $row['id']]))->values();
        }

        $track = (string) ($filters['track'] ?? '');
        if ($track !== '') {
            $rows = $rows->filter(function (array $row) use ($track) {
                $tracks = $this->classPerformance->tracksFromMonitoring($row['monitoring'] ?? null);
                $bucket = is_array($tracks[$track] ?? null) ? $tracks[$track] : null;
                if ($bucket === null) {
                    return false;
                }

                return ((int) ($bucket['assigned'] ?? 0)) > 0
                    || ((int) ($bucket['outstanding'] ?? 0)) > 0;
            })->values();
        }

        $requestedSort = (string) ($filters['sort'] ?? '');
        $sort = $requestedSort !== ''
            ? $requestedSort
            : (((string) ($filters['attention'] ?? '') === '1') ? 'attention' : 'newest');
        $rows = match ($sort) {
            'newest' => $rows->sortByDesc(fn (array $row) => ($row['last_activity_at'] ?? '').'|'.str_pad((string) ($row['id'] ?? 0), 12, '0', STR_PAD_LEFT))->values(),
            'score' => $rows->sortByDesc(fn (array $row) => $row['ai_success_rate'] ?? -1)->values(),
            'last_seen' => $rows->sortByDesc(fn (array $row) => $row['last_activity_at'] ?? '')->values(),
            'attention' => $rows->sortBy(fn (array $row) => [
                -((int) ($row['assignments']['overdue'] ?? 0)),
                -((int) ($row['assignments']['awaiting_confirmation'] ?? 0)),
                -((int) $row['revision_overdue']),
                $row['ai_success_rate'] === null ? 100 : $row['ai_success_rate'],
                -((int) $row['recurring_weak']),
                $row['last_activity_at'] ?? '',
            ])->values(),
            'learning_status' => $rows->sortBy(fn (array $row) => [
                $this->learningStatusSortRank($row['learning_status']['key'] ?? ''),
                mb_strtolower($row['name']),
            ])->values(),
            default => $rows->sortBy(fn (array $row) => mb_strtolower($row['name']))->values(),
        };

        $perPage = min(50, max(1, (int) ($filters['per_page'] ?? 20)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $total = $rows->count();
        $pageRows = $rows->slice(($page - 1) * $perPage, $perPage)->values();
        $contexts = TeacherStudentLessonContext::forTeacher(
            $teacher,
            $pageRows->pluck('id')->map(fn ($id) => (int) $id)->all(),
        );
        $pageRows = $pageRows->map(function (array $row) use ($contexts) {
            $row['lesson_context'] = $contexts[(int) $row['id']] ?? null;

            return $row;
        });

        return [
            'data' => $pageRows->all(),
            'meta' => [
                'current_page' => $page,
                'last_page' => max(1, (int) ceil($total / $perPage)),
                'per_page' => $perPage,
                'total' => $total,
                'class_performance' => $this->classPerformance->summarize($metrics, $planByStudent),
                'stage_distribution' => $this->stageDistribution($metrics),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function profile(User $teacher, User $student, string $section, string $period = 'week'): array
    {
        TeacherFeatures::abortUnlessEnabled();

        $this->assertHistoricallyVisible($teacher, $student);
        $this->assignments->refreshStatuses($teacher, [(int) $student->id]);
        $section = in_array($section, ['overview', 'analytics', 'practice', 'focus', 'weak', 'ai', 'revision', 'tasks', 'messages', 'notes'], true) ? $section : 'overview';
        $metrics = $this->metricsFor($teacher, [(int) $student->id])[(int) $student->id];
        $isArchived = $this->access->archivedStudentIds($teacher)->contains((int) $student->id);
        $groups = ($isArchived
            ? $this->sharedArchivedGroups($teacher, [(int) $student->id])
            : $this->sharedGroups($teacher, [(int) $student->id])
        )->get($student->id, collect());
        $archivedAt = $isArchived
            ? $this->archivedAtByStudent($teacher, [(int) $student->id])->get((int) $student->id)
            : null;
        $planRow = $this->activePlanProgressByStudent($teacher, [(int) $student->id])[(int) $student->id] ?? null;
        $learningStatus = $this->classPerformance->learningStatus(
            $metrics,
            is_array($metrics['recommendation'] ?? null) ? $metrics['recommendation'] : [],
            $planRow,
        );

        $base = [
            'student' => ProfileAvatar::mergeIntoUserArray([
                'id' => (int) $student->id,
                'name' => $student->name,
                'email' => $student->email,
                'is_archived' => $isArchived,
                'archived_at' => $archivedAt?->toIso8601String(),
                'organisation' => $student->organisation?->name,
                'groups' => $groups->map(fn (LearningGroup $group) => [
                    'id' => (int) $group->id,
                    'name' => $group->name,
                ])->values()->all(),
            ], $student),
            'section' => $section,
            'monitoring' => $this->homework->forStudents(
                [(int) $student->id],
                (int) $teacher->id,
                $period === 'month' ? 'month' : 'week',
                $this->practicePreferences->timezone($teacher),
            )[(int) $student->id] ?? null,
            'meta' => [
                'ai_success_rate' => $metrics['ai_success_rate'] ?? null,
                'ai_attempts' => (int) ($metrics['ai_attempts'] ?? 0),
                'assignments_overdue' => (int) ($metrics['assignments']['overdue'] ?? 0),
                'assignments_needs_review' => (int) ($metrics['assignments']['awaiting_confirmation'] ?? 0),
                'unread_messages' => $this->unreadStudentMessageCount($teacher, $student),
                'learning_plan' => $this->currentLearningPlan($teacher, $student),
                'hifz' => app(StudentHifzProgressService::class)->forProfile($teacher, $student),
                'learning_status' => $learningStatus,
                'last_teacher_assessment' => $metrics['last_teacher_assessment'] ?? null,
            ],
        ];

        $base['payload'] = match ($section) {
            'practice' => $this->practiceSection($student),
            'focus' => $this->focusSection($teacher, $student),
            'weak' => $this->weakSection($student, $teacher),
            'ai' => $this->aiSection($teacher, $student),
            'revision' => $this->revisionSection($teacher, $student),
            'tasks' => $this->tasksSection($teacher, $student),
            'messages' => ['messages' => $this->directMessages->thread($teacher, $student, $teacher)],
            'notes' => app(TeacherPrivateNoteService::class)->listForStudent($teacher, $student, request()->query()),
            'analytics' => $this->analyticsSection($teacher, $student, $metrics),
            default => $this->overviewSection($teacher, $student, $metrics),
        };

        if ($section === 'overview') {
            $base['payload']['profile_summary'] = $this->profileSummary(
                $teacher,
                $student,
                $metrics,
                $base['payload'],
                is_array($base['meta']['hifz'] ?? null) ? $base['meta']['hifz'] : [],
            );
        }

        return $base;
    }

    public function createGroup(User $teacher, string $name): LearningGroup
    {
        TeacherFeatures::abortUnlessEnabled();

        $organisation = $teacher->organisation;
        if ($organisation === null) {
            throw ValidationException::withMessages([
                'name' => 'Join an organisation before creating a group.',
            ]);
        }

        if (! $teacher->can('createGroup', $organisation)) {
            abort(403);
        }

        $display = OrganisationName::display($name);
        $canonical = OrganisationName::canonical($name);
        if (mb_strlen($canonical) < 2) {
            throw ValidationException::withMessages([
                'name' => 'Enter a group name.',
            ]);
        }

        return DB::transaction(function () use ($teacher, $organisation, $display, $canonical) {
            $existing = LearningGroup::query()
                ->where('organisation_id', $organisation->id)
                ->where('name_canonical', $canonical)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                throw ValidationException::withMessages([
                    'name' => 'A group with this name already exists.',
                ]);
            }

            $group = new LearningGroup;
            $group->forceFill([
                'organisation_id' => $organisation->id,
                'name' => $display,
                'name_canonical' => $canonical,
            ])->save();

            $this->memberships->joinAsTeacher($teacher, $group);

            return $group->refresh();
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function groups(User $teacher): array
    {
        TeacherFeatures::abortUnlessEnabled();

        if ($teacher->organisation_id === null) {
            return ['data' => []];
        }

        $groups = LearningGroup::query()
            ->where('organisation_id', $teacher->organisation_id)
            ->orderBy('name')
            ->get();

        $teacherGroups = $this->access->teacherGroupIds($teacher);
        $authorized = $this->access->authorizedStudentIds($teacher);

        return [
            'data' => $groups->map(function (LearningGroup $group) use ($teacher, $teacherGroups, $authorized) {
                return $this->presentGroup($teacher, $group, $teacherGroups->contains((int) $group->id), $authorized);
            })->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function group(User $teacher, LearningGroup $group, string $period = 'week'): array
    {
        TeacherFeatures::abortUnlessEnabled();

        if ((int) $group->organisation_id !== (int) $teacher->organisation_id || ! $teacher->isTeacher()) {
            abort(404);
        }

        $teaches = $this->access->teacherGroupIds($teacher)->contains((int) $group->id);

        return $this->presentGroup($teacher, $group, $teaches, $this->access->authorizedStudentIds($teacher), true, $period);
    }

    public function addNote(
        User $teacher,
        User $student,
        string $kind,
        string $body,
        ?UploadedFile $audio = null,
        ?int $durationMs = null,
        ?int $surahNumber = null,
        ?int $ayahStart = null,
        ?int $ayahEnd = null,
        ?int $assignmentId = null,
    ): TeacherNote {
        TeacherFeatures::abortUnlessEnabled();

        $this->assertAuthorised($teacher, $student);
        $noteKind = TeacherNoteKind::tryFrom($kind);
        $body = trim($body);
        if ($noteKind === null || mb_strlen($body) > 2000) {
            throw ValidationException::withMessages([
                'body' => 'Enter a note of up to 2000 characters.',
            ]);
        }
        if ($body === '' && $audio === null) {
            throw ValidationException::withMessages([
                'body' => 'Enter written feedback or add an audio recording.',
            ]);
        }

        if ($assignmentId !== null) {
            $assignment = TeacherAssignment::query()
                ->whereKey($assignmentId)
                ->where('teacher_id', $teacher->id)
                ->first();
            if ($assignment === null) {
                abort(404);
            }
            $surahNumber ??= (int) $assignment->surah_number;
            $ayahStart ??= (int) $assignment->ayah_start;
            $ayahEnd ??= (int) $assignment->ayah_end;
        }

        if ($surahNumber !== null) {
            $ayahStart ??= 1;
            $ayahEnd = max($ayahStart, $ayahEnd ?? $ayahStart);
        }

        $note = new TeacherNote;
        $note->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'organisation_id' => $teacher->organisation_id,
            'teacher_assignment_id' => $assignmentId,
            'surah_number' => $surahNumber,
            'ayah_start' => $ayahStart,
            'ayah_end' => $ayahEnd,
            'kind' => $noteKind->value,
            'body' => $body,
        ])->save();

        if ($audio !== null) {
            $audioService = app(TeacherAssignmentMessageAudioService::class);
            if (! $audioService->store($note, $audio, $durationMs)) {
                $note->delete();
                throw ValidationException::withMessages([
                    'audio' => 'Use a supported voice recording smaller than 8 MB.',
                ]);
            }
        }

        return $note->refresh();
    }

    /**
     * @return array<string, mixed>
     */
    public function learnerSupport(User $user): array
    {
        TeacherFeatures::abortUnlessEnabled();

        $assignments = TeacherAssignmentRecipient::query()
            ->where('student_id', $user->id)
            ->whereHas('assignment')
            ->with(['assignment.teacher:id,name,account_role,organisation_id,deleted_at', 'assignment.organisation:id,name', 'assignment.learningGroup:id,name', 'assignment.notes.teacher:id,name', 'latestSelfAssessment'])
            ->orderByRaw("CASE WHEN status IN ('pending', 'overdue', 'in_progress') THEN 0 ELSE 1 END")
            ->orderBy(TeacherAssignment::select('due_at')->whereColumn('teacher_assignments.id', 'teacher_assignment_recipients.teacher_assignment_id'))
            ->orderBy('id')
            ->limit(50)
            ->get();

        if ($assignments->isNotEmpty()) {
            $teacherIds = $assignments->map(fn (TeacherAssignmentRecipient $recipient) => $recipient->assignment?->teacher_id)->filter()->unique();
            foreach ($teacherIds as $teacherId) {
                $teacher = User::query()->find($teacherId);
                if ($teacher) {
                    $this->assignments->refreshStatuses($teacher, [(int) $user->id]);
                }
            }
            $assignments = TeacherAssignmentRecipient::query()
                ->where('student_id', $user->id)
                ->whereHas('assignment')
                ->with(['assignment.teacher:id,name,account_role,organisation_id,deleted_at', 'assignment.organisation:id,name', 'assignment.learningGroup:id,name', 'assignment.notes.teacher:id,name', 'latestSelfAssessment'])
                ->orderByRaw("CASE WHEN status IN ('pending', 'overdue', 'in_progress') THEN 0 ELSE 1 END")
                ->orderBy(TeacherAssignment::select('due_at')->whereColumn('teacher_assignments.id', 'teacher_assignment_recipients.teacher_assignment_id'))
                ->orderBy('id')
                ->limit(50)
                ->get();
        }

        $completedSessions = UserSession::query()
            ->where('user_id', $user->id)
            ->whereIn('teacher_assignment_recipient_id', $assignments->modelKeys())
            ->where('is_onboarding_example', false)
            ->where('status', UserSessionStatus::Completed->value)
            ->get();
        $scoredAttempts = AiReciteAttempt::query()
            ->validScored()
            ->where('user_id', $user->id)
            ->whereIn('teacher_assignment_recipient_id', $assignments->modelKeys())
            ->get();
        $unfinishedSessions = UserSession::query()
            ->where('user_id', $user->id)
            ->whereIn('teacher_assignment_recipient_id', $assignments->modelKeys())
            ->where('is_onboarding_example', false)
            ->whereIn('status', UserSessionStatus::unfinishedDatabaseValues())
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->get();

        $feedback = TeacherNote::query()
            ->where('student_id', $user->id)
            ->where('kind', TeacherNoteKind::Feedback->value)
            ->whereNull('teacher_assignment_id')
            ->whereNull('parent_user_id')
            ->with('teacher:id,name')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (TeacherNote $note) => [
                'id' => (int) $note->id,
                'body' => $note->body,
                'teacher_name' => $note->teacher?->name,
                'created_at' => $note->created_at?->toIso8601String(),
                'source' => 'general',
            ])->all();

        $mushafMarks = app(MushafAnnotationService::class)->publishedForAssignments(
            $user,
            $assignments->map(fn (TeacherAssignmentRecipient $recipient) => $recipient->assignment)->filter()->values(),
        );
        $assignmentPayloads = $assignments
            ->map(function (TeacherAssignmentRecipient $recipient) use ($completedSessions, $scoredAttempts, $unfinishedSessions, $user, $mushafMarks) {
                $payload = $this->assignments->presentRecipient(
                    $recipient,
                    false,
                    $completedSessions,
                    $scoredAttempts,
                    $unfinishedSessions,
                    (int) $user->id,
                );
                $teacher = $recipient->assignment?->teacher;
                $payload['teacher_name'] = $teacher?->name;
                $payload['teacher_id'] = $recipient->assignment?->teacher_id ? (int) $recipient->assignment->teacher_id : null;
                $payload['organisation_name'] = $recipient->assignment?->organisation?->name;
                $groupName = trim((string) ($recipient->assignment?->learningGroup?->name ?? ''));
                $payload['group_name'] = $groupName !== '' ? $groupName : null;
                $payload['teacher_access'] = $teacher instanceof User && $this->access->allows($teacher, $user);
                $payload['mushaf_annotations'] = $mushafMarks[(int) ($recipient->assignment?->id ?? 0)] ?? [];

                return $payload;
            })
            ->sort(fn (array $a, array $b) => $this->sortLearnerAssignments($a, $b))
            ->values()
            ->all();

        $payload = [
            'account_role' => $user->account_role?->value,
            'teacher_dashboard_url' => $user->isTeacher() ? route('teacher.dashboard') : null,
            'assignments' => $assignmentPayloads,
            'feedback' => $feedback,
            'direct_threads' => $this->directMessages->threadsForStudent($user),
            'overview' => $this->learnerOverview($user, $assignments),
            'learning' => $this->learnerLearning($user, $assignmentPayloads),
            'circle' => $circle = $this->circle->present($user),
            'learning_plan' => $circle['learning_plans'][0] ?? null,
            'recitation_difficulties' => $this->learnerRecitationDifficulties($user),
            'hifz_summary' => app(StudentHifzProgressService::class)->forMyLearningPane($user),
        ];

        $attendance = $this->attendance->learnerSummary($user);
        if ($attendance !== null) {
            $payload['attendance'] = $attendance;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function learnerRecitationDifficulties(User $user): array
    {
        $page = $this->difficulties->listForStudent($user, $user, 8, null, null, false);
        $counts = [
            'recurring' => MemorisationWeakSpot::query()
                ->where('user_id', $user->id)
                ->where('status', MemorisationWeakSpot::STATUS_ACTIVE)
                ->where('affected_attempt_count', '>=', 2)
                ->where(function ($query) {
                    $query->whereNull('teacher_review_status')
                        ->orWhere('teacher_review_status', '!=', MemorisationWeakSpot::REVIEW_DISMISSED);
                })
                ->count(),
            'improving' => MemorisationWeakSpot::query()
                ->where('user_id', $user->id)
                ->where('status', MemorisationWeakSpot::STATUS_IMPROVING)
                ->count(),
            'resolved' => MemorisationWeakSpot::query()
                ->where('user_id', $user->id)
                ->where(function ($query) {
                    $query->where('status', MemorisationWeakSpot::STATUS_RESOLVED)
                        ->orWhere('teacher_review_status', MemorisationWeakSpot::REVIEW_DISMISSED);
                })
                ->count(),
            'insufficient_data' => MemorisationWeakSpot::query()
                ->where('user_id', $user->id)
                ->where('status', MemorisationWeakSpot::STATUS_ACTIVE)
                ->where('affected_attempt_count', '<', 2)
                ->count(),
        ];

        return [
            'counts' => $counts,
            'items' => collect($page->items())->values()->all(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $assignments
     * @return array<string, mixed>
     */
    private function learnerLearning(User $user, array $assignments): array
    {
        $weakSpots = MemorisationWeakSpot::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [MemorisationWeakSpot::STATUS_ACTIVE, MemorisationWeakSpot::STATUS_IMPROVING])
            ->where('affected_attempt_count', '>=', 1)
            ->where(function ($query) {
                $query->whereNull('teacher_review_status')
                    ->orWhere('teacher_review_status', '!=', MemorisationWeakSpot::REVIEW_DISMISSED);
            })
            ->withCount('occurrences')
            ->orderByDesc('affected_attempt_count')
            ->orderByDesc('last_identified_at')
            ->limit(8)
            ->get()
            ->map(function (MemorisationWeakSpot $spot) {
                $presented = $this->difficulties->present($spot, includeHistory: false);

                return [
                    ...$presented,
                    'label' => $presented['ayah_label'],
                    'issue' => $this->learnerWeakSpotIssue($spot),
                    'source' => 'ai_suggestion',
                    'href' => $this->memorisationEvidenceUrl(
                        (int) $spot->surah_number,
                        (int) $spot->ayah_number,
                        (int) $spot->ayah_number,
                        true
                    ),
                ];
            })->all();

        $revisionPlans = MemorisationPracticePlan::query()
            ->where('user_id', $user->id)
            ->where('status', MemorisationPracticePlan::STATUS_ACTIVE)
            ->whereNotNull('recommended_review_at')
            ->orderBy('recommended_review_at')
            ->limit(6)
            ->get()
            ->map(function (MemorisationPracticePlan $plan) {
                $surah = (int) $plan->surah_number;
                $from = (int) $plan->start_ayah;
                $to = (int) ($plan->end_ayah ?: $from);

                return [
                    'id' => (int) $plan->id,
                    'label' => QuranMetadata::name($surah)." · {$from}–{$to}",
                    'surah_number' => $surah,
                    'ayah_start' => $from,
                    'ayah_end' => $to,
                    'due_at' => $plan->recommended_review_at?->toIso8601String(),
                    'overdue' => $plan->recommended_review_at !== null && $plan->recommended_review_at->isPast(),
                    'source' => 'murajaah',
                    'issue' => $plan->recommended_review_at !== null && $plan->recommended_review_at->isPast()
                        ? 'Scheduled muraja\'ah is overdue.'
                        : 'Scheduled muraja\'ah is coming up.',
                    'href' => $this->memorisationEvidenceUrl($surah, $from, $to, true),
                ];
            })->all();

        $submissions = [];
        foreach ($assignments as $row) {
            if (empty($row['student_submitted_at']) && empty($row['completion_evidence']['submissions'])) {
                continue;
            }
            $assignment = is_array($row['assignment'] ?? null) ? $row['assignment'] : [];
            $evidence = is_array($row['evidence'] ?? null) ? $row['evidence'] : [];
            $submissions[] = [
                'recipient_id' => (int) ($row['id'] ?? 0),
                'title' => trim(sprintf(
                    '%s · %s–%s',
                    $assignment['surah_name'] ?? '',
                    $assignment['ayah_start'] ?? '',
                    $assignment['ayah_end'] ?? '',
                )),
                'surah_name' => $assignment['surah_name'] ?? null,
                'ayah_start' => isset($assignment['ayah_start']) ? (int) $assignment['ayah_start'] : null,
                'ayah_end' => isset($assignment['ayah_end']) ? (int) $assignment['ayah_end'] : null,
                'submitted_at' => $row['student_submitted_at'] ?? null,
                'review_state' => $row['review_state'] ?? null,
                'status' => $row['status'] ?? null,
                'teacher_name' => $row['teacher_name'] ?? null,
                'kind' => $assignment['kind'] ?? null,
                'attempt_count' => (int) ($row['progress']['activity_count'] ?? $row['completion_evidence']['activity_count'] ?? 0),
                'submission_count' => is_array($row['completion_evidence']['submissions'] ?? null)
                    ? count($row['completion_evidence']['submissions'])
                    : ($row['student_submitted_at'] ? 1 : 0),
                'teacher_instructions' => $assignment['feedback'] ?? null,
                'teacher_correction' => is_array($row['completion_evidence'] ?? null)
                    ? ($row['completion_evidence']['correction_note'] ?? null)
                    : null,
                'teacher_feedback' => $this->latestSubmissionFeedback($row),
                'practice_href' => $row['href'] ?? null,
                'assigned_range' => [
                    'surah' => (int) ($assignment['surah_number'] ?? 0),
                    'from' => (int) ($assignment['ayah_start'] ?? 0),
                    'to' => (int) ($assignment['ayah_end'] ?? $assignment['ayah_start'] ?? 0),
                ],
                'audio' => $evidence['audio'] ?? null,
                'transcript' => $evidence['transcript'] ?? null,
                'self_assessment' => is_array($row['self_assessment'] ?? null)
                    ? $row['self_assessment']
                    : null,
                'history' => is_array($row['completion_evidence']['submissions'] ?? null)
                    ? $row['completion_evidence']['submissions']
                    : [],
            ];
        }

        usort($submissions, fn (array $a, array $b) => strcmp((string) ($b['submitted_at'] ?? ''), (string) ($a['submitted_at'] ?? '')));

        $taskFeedback = TeacherNote::query()
            ->where('student_id', $user->id)
            ->where('kind', TeacherNoteKind::Feedback->value)
            ->whereNotNull('teacher_assignment_id')
            ->whereNull('parent_user_id')
            ->with(['teacher:id,name', 'assignment:id,surah_number,ayah_start,ayah_end'])
            ->latest('id')
            ->limit(20)
            ->get();

        $recipientIds = TeacherAssignmentRecipient::query()
            ->where('student_id', $user->id)
            ->whereIn('teacher_assignment_id', $taskFeedback->pluck('teacher_assignment_id')->filter()->unique())
            ->get(['id', 'teacher_assignment_id'])
            ->keyBy('teacher_assignment_id');

        $taskFeedback = $taskFeedback
            ->map(function (TeacherNote $note) use ($recipientIds) {
                $payload = $this->presentLearnerFeedbackNote($note, $recipientIds->get((int) $note->teacher_assignment_id)?->id);
                if ($payload === null) {
                    return null;
                }
                $assignment = $note->assignment;
                if ($assignment) {
                    $surah = (int) $assignment->surah_number;
                    $payload['task_title'] = QuranMetadata::passageLabel(
                        $surah,
                        (int) $assignment->ayah_start,
                        (int) $assignment->ayah_end,
                    );
                }

                return $payload;
            })
            ->filter()
            ->values()
            ->all();

        $recitationNoteIds = TeacherRecitationReview::query()
            ->where('student_id', $user->id)
            ->whereNotNull('feedback_note_id')
            ->pluck('feedback_note_id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $feedbackInbox = collect($taskFeedback)
            ->merge(collect($this->learnerGeneralFeedback($user)))
            ->unique('id')
            ->map(function (array $item) use ($recitationNoteIds) {
                $item['recitation'] = $recitationNoteIds->has((int) ($item['id'] ?? 0));
                if ($item['recitation']) {
                    $item['feedback_type'] = 'recitation_feedback';
                }

                return $item;
            })
            ->merge($this->learnerCorrectionFeedback($assignments))
            ->sortByDesc('created_at')
            ->groupBy('conversation_key')
            ->map(function ($items) {
                $ordered = $items->sortByDesc('created_at')->values();
                $latest = $ordered->first();
                if (! is_array($latest)) {
                    return null;
                }
                $correction = $ordered->first(fn (array $item) => ($item['feedback_type'] ?? null) === 'correction_request');
                $latest['conversation_message_count'] = $ordered->count();
                $latest['unread'] = $ordered->contains(fn (array $item) => (bool) ($item['unread'] ?? false));
                if (is_array($correction) && ! empty($correction['action_href'])) {
                    $latest['correction_action'] = [
                        'href' => $correction['action_href'],
                        'label' => 'Practise correction',
                    ];
                }

                return $latest;
            })
            ->filter()
            ->sortByDesc('created_at')
            ->values()
            ->take(12)
            ->all();

        return [
            'feedback_inbox' => $feedbackInbox,
            'word_corrections' => $this->wordCoachings->forStudent($user),
            'weak_focus' => array_slice($weakSpots, 0, 4),
            'revision_queue' => array_slice($revisionPlans, 0, 4),
            'submissions' => array_slice($submissions, 0, 10),
        ];
    }

    /**
     * Latest teacher feedback already present on the assignment thread.
     * Parent conversations and private notes are not in that thread.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>|null
     */
    private function latestSubmissionFeedback(array $row): ?array
    {
        $messages = collect(is_array($row['messages'] ?? null) ? $row['messages'] : [])
            ->filter(fn (array $message) => ($message['sender'] ?? null) === 'teacher'
                && ($message['message_kind'] ?? null) === TeacherNoteKind::Feedback->value)
            ->sortByDesc('created_at')
            ->values();
        $latest = $messages->first();
        if (! is_array($latest)) {
            return null;
        }

        return [
            'id' => $latest['id'] ?? null,
            'body' => $latest['body'] ?? '',
            'audio' => $latest['audio'] ?? null,
            'created_at' => $latest['created_at'] ?? null,
            'teacher_name' => $row['teacher_name'] ?? null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function presentLearnerFeedbackNote(TeacherNote $note, ?int $recipientId = null): ?array
    {
        $body = trim((string) $note->body);
        $audio = app(TeacherAssignmentMessageAudioService::class)->payload($note);
        $hasAudioRecord = (bool) $note->audio_path;
        if ($body === '' && ! $hasAudioRecord && ! ($audio['available'] ?? false)) {
            return null;
        }

        $surah = $note->surah_number ? (int) $note->surah_number : null;
        $from = $note->ayah_start ? (int) $note->ayah_start : null;
        $to = $note->ayah_end ? (int) $note->ayah_end : $from;
        $passageLabel = null;
        if ($surah && $from) {
            $passageLabel = QuranMetadata::name($surah).' · '.$from.($to && $to !== $from ? '–'.$to : '');
        }

        $preview = $body !== ''
            ? (mb_strlen($body) > 120 ? mb_substr($body, 0, 117).'…' : $body)
            : (($audio['available'] ?? false) ? 'Voice feedback' : 'Voice feedback is unavailable.');
        $assignment = $note->assignment;
        $feedbackType = $hasAudioRecord || ($audio['available'] ?? false)
            ? 'voice_feedback'
            : 'written_feedback';

        return [
            'id' => (int) $note->id,
            'body' => $body,
            'preview' => $preview,
            'audio' => $audio,
            'passage' => $surah && $from ? [
                'surah_number' => $surah,
                'surah_name' => QuranMetadata::name($surah),
                'ayah_start' => $from,
                'ayah_end' => $to,
                'label' => $passageLabel,
            ] : null,
            'teacher_name' => $note->teacher?->name,
            'teacher_id' => $note->teacher_id ? (int) $note->teacher_id : null,
            'created_at' => $note->created_at?->toIso8601String(),
            'read_at' => $note->read_at?->toIso8601String(),
            'source' => 'task',
            'feedback_type' => $feedbackType,
            'task_title' => $passageLabel,
            'recipient_id' => $recipientId ? (int) $recipientId : null,
            'related_assignment' => $assignment ? [
                'id' => (int) $assignment->id,
                'recipient_id' => $recipientId ? (int) $recipientId : null,
                'title' => $passageLabel,
            ] : null,
            'conversation_key' => $recipientId
                ? 'assignment:'.(int) $recipientId
                : 'teacher:'.(int) $note->teacher_id,
            'unread' => $note->read_at === null,
        ];
    }

    /**
     * Correction requests are persisted on the assignment recipient rather
     * than duplicated as messages. Present them in the same conversation
     * index while keeping the assignment workflow as the source of truth.
     *
     * @param  list<array<string, mixed>>  $assignments
     * @return Collection<int, array<string, mixed>>
     */
    private function learnerCorrectionFeedback(array $assignments): Collection
    {
        return collect($assignments)
            ->filter(fn (array $row) => ($row['review_state'] ?? null) === 'needs_correction')
            ->map(function (array $row) {
                $assignment = is_array($row['assignment'] ?? null) ? $row['assignment'] : [];
                $evidence = is_array($row['completion_evidence'] ?? null) ? $row['completion_evidence'] : [];
                $recipientId = (int) ($row['id'] ?? 0);
                $surah = (int) ($assignment['surah_number'] ?? 0);
                $from = (int) ($assignment['ayah_start'] ?? 0);
                $to = (int) ($assignment['ayah_end'] ?? $from);
                $passageLabel = $surah && $from
                    ? QuranMetadata::name($surah).' · '.$from.($to !== $from ? '–'.$to : '')
                    : null;
                $requestedAt = (string) ($evidence['correction_requested_at'] ?? $row['updated_at'] ?? now()->toIso8601String());
                $body = trim((string) ($evidence['correction_note'] ?? ''));
                if ($body === '') {
                    $body = 'Your teacher asked you to correct and resubmit this assignment.';
                }

                return [
                    'id' => 'correction-'.$recipientId.'-'.sha1($requestedAt),
                    'body' => $body,
                    'preview' => mb_strlen($body) > 120 ? mb_substr($body, 0, 117).'…' : $body,
                    'audio' => [
                        'available' => false,
                        'url' => null,
                        'mime' => null,
                        'duration_ms' => null,
                        'reason' => 'not_recorded',
                    ],
                    'passage' => $surah && $from ? [
                        'surah_number' => $surah,
                        'surah_name' => QuranMetadata::name($surah),
                        'ayah_start' => $from,
                        'ayah_end' => $to,
                        'label' => $passageLabel,
                    ] : null,
                    'teacher_name' => $row['teacher_name'] ?? null,
                    'teacher_id' => isset($row['teacher_id']) ? (int) $row['teacher_id'] : null,
                    'created_at' => $requestedAt,
                    'read_at' => null,
                    'source' => 'correction',
                    'feedback_type' => 'correction_request',
                    'task_title' => $passageLabel,
                    'recipient_id' => $recipientId,
                    'related_assignment' => [
                        'id' => (int) ($row['assignment_id'] ?? $assignment['id'] ?? 0),
                        'recipient_id' => $recipientId,
                        'title' => $passageLabel,
                    ],
                    'conversation_key' => 'assignment:'.$recipientId,
                    'action_href' => $row['href'] ?? null,
                    'unread' => true,
                    'recitation' => false,
                ];
            })
            ->values();
    }

    private function learnerWeakSpotIssue(MemorisationWeakSpot $spot): string
    {
        if ($spot->spot_type === MemorisationWeakSpot::TYPE_WORD && $spot->word_index !== null) {
            return 'A word in this ayah was missed or unclear in recent recitation checks.';
        }
        if ($spot->spot_type === MemorisationWeakSpot::TYPE_AYAH) {
            return 'This ayah was flagged as weak in your recent recitation checks.';
        }

        return 'Your recent practice sessions suggest revisiting this ayah.';
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function learnerGeneralFeedback(User $user): array
    {
        return TeacherNote::query()
            ->where('student_id', $user->id)
            ->where('kind', TeacherNoteKind::Feedback->value)
            ->whereNull('teacher_assignment_id')
            ->whereNull('parent_user_id')
            ->with('teacher:id,name')
            ->latest('id')
            ->limit(10)
            ->get()
            ->map(function (TeacherNote $note) {
                $payload = $this->presentLearnerFeedbackNote($note);
                if ($payload === null) {
                    return null;
                }
                $payload['source'] = 'general';

                return $payload;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, TeacherAssignmentRecipient>  $assignments
     * @return array<string, mixed>
     */
    private function learnerOverview(User $user, $assignments): array
    {
        $today = today();
        $recipientQuery = TeacherAssignmentRecipient::query()->where('student_id', $user->id)->whereHas('assignment');
        $dueToday = (clone $recipientQuery)
            ->whereIn('status', [AssignmentStatus::Pending->value, AssignmentStatus::InProgress->value, AssignmentStatus::Overdue->value])
            ->whereHas('assignment', fn ($query) => $query->whereBetween('due_at', [$today->copy()->startOfDay(), $today->copy()->endOfDay()]))
            ->count();
        $submitted = (clone $recipientQuery)->where('status', AssignmentStatus::AwaitingConfirmation->value)->count();

        $revisionQuery = MemorisationPracticePlan::query()
            ->where('user_id', $user->id)
            ->where('status', MemorisationPracticePlan::STATUS_ACTIVE)
            ->whereNotNull('recommended_review_at');

        $revisionOverdue = (clone $revisionQuery)->where('recommended_review_at', '<', now())->count();
        $revisionUpcoming = (clone $revisionQuery)
            ->whereBetween('recommended_review_at', [now(), now()->addDays(7)])
            ->count();

        return [
            'tasks_due_today' => $dueToday,
            'submitted_awaiting_review' => $submitted,
            'revision_overdue' => $revisionOverdue,
            'revision_upcoming' => $revisionUpcoming,
            ...$this->learnerWeeklyEngagement($user, $assignments),
        ];
    }

    /**
     * @param  Collection<int, TeacherAssignmentRecipient>  $assignments
     * @return array{weekly_completed: int, weekly_goal: int, active_days_this_week: int, practice_streak_days: int}
     */
    private function learnerWeeklyEngagement(User $user, Collection $assignments): array
    {
        $weekStart = now()->startOfWeek();
        $weekEnd = now()->endOfWeek();

        $dueThisWeek = TeacherAssignmentRecipient::query()
            ->where('student_id', $user->id)
            ->where('status', '!=', AssignmentStatus::Cancelled->value)
            ->whereHas('assignment', fn ($query) => $query->whereBetween('due_at', [$weekStart, $weekEnd]));
        $weeklyGoal = (clone $dueThisWeek)->count();
        $weeklyCompleted = (clone $dueThisWeek)->where('status', AssignmentStatus::Completed->value)->count();

        $activeDaysThisWeek = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->whereNotNull('last_activity_at')
            ->where('last_activity_at', '>=', $weekStart)
            ->pluck('last_activity_at')
            ->map(fn ($value) => Carbon::parse($value)->toDateString())
            ->unique()
            ->count();

        return [
            'weekly_completed' => $weeklyCompleted,
            'weekly_goal' => $weeklyGoal,
            'active_days_this_week' => (int) $activeDaysThisWeek,
            'practice_streak_days' => $this->learnerPracticeStreakDays($user),
        ];
    }

    private function learnerPracticeStreakDays(User $user): int
    {
        $dates = UserSession::query()
            ->where('user_id', $user->id)
            ->where('is_onboarding_example', false)
            ->whereNotNull('last_activity_at')
            ->orderByDesc('last_activity_at')
            ->pluck('last_activity_at')
            ->map(fn ($value) => Carbon::parse($value)->toDateString())
            ->unique()
            ->values();

        if ($dates->isEmpty()) {
            return 0;
        }

        $cursor = now()->startOfDay();
        $yesterday = $cursor->copy()->subDay()->toDateString();
        $mostRecent = $dates->first();

        if ($mostRecent !== $cursor->toDateString() && $mostRecent !== $yesterday) {
            return 0;
        }

        if ($mostRecent === $yesterday) {
            $cursor = $cursor->subDay();
        }

        $set = $dates->flip();
        $streak = 0;
        while ($set->has($cursor->toDateString())) {
            $streak++;
            $cursor->subDay();
        }

        return $streak;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function metricsFor(User $teacher, array $ids): array
    {
        $metrics = [];
        foreach ($ids as $id) {
            $metrics[$id] = [
                'sessions' => 0,
                'practice_seconds' => null,
                'active_days' => 0,
                'ayahs_practised' => 0,
                'memorised_ayahs' => 0,
                'learning_ayahs' => 0,
                'last_activity_at' => null,
                'ai_success_rate' => null,
                'ai_attempts' => 0,
                'weak_count' => 0,
                'recurring_weak' => 0,
                'weak_example' => null,
                'revision_overdue' => 0,
                'revision_due_today' => 0,
                'revision_upcoming' => 0,
                'assignments' => ['pending' => 0, 'in_progress' => 0, 'completed' => 0, 'overdue' => 0, 'awaiting_confirmation' => 0],
                'active_7' => false,
                'active_30' => false,
                'needs_attention' => false,
                'repeated_absence' => false,
                'absence_weeks' => 0,
                'attention_awaiting_recipient_id' => null,
                'attention_awaiting_attempt_id' => null,
                'attention_overdue_recipient_id' => null,
                'recommendation' => [
                    'type' => 'insufficient_data',
                    'reason' => 'No authorised practice or recitation evidence is available yet.',
                    'advisory' => true,
                    'requires_teacher_approval' => true,
                ],
            ];
        }

        if ($ids === []) {
            return $metrics;
        }

        $sessions = UserSession::query()
            ->whereIn('user_id', $ids)
            ->where('is_onboarding_example', false)
            ->selectRaw('user_id, COUNT(*) as sessions, SUM(session_duration_seconds) as seconds, MAX(last_activity_at) as last_activity_at')
            ->groupBy('user_id')
            ->get();

        foreach ($sessions as $row) {
            $id = (int) $row->user_id;
            $metrics[$id]['sessions'] = (int) $row->sessions;
            $metrics[$id]['practice_seconds'] = (int) $row->sessions > 0 ? (int) $row->seconds : null;
            if ($row->last_activity_at) {
                $metrics[$id]['last_activity_at'] = Carbon::parse($row->last_activity_at)->toIso8601String();
            }
        }

        $sessionActivityDays = UserSession::query()
            ->whereIn('user_id', $ids)
            ->where('is_onboarding_example', false)
            ->whereNotNull('last_activity_at')
            ->selectRaw('user_id, DATE(last_activity_at) as activity_day');

        $aiActivityDays = AiReciteAttempt::query()
            ->whereIn('user_id', $ids)
            ->whereNotNull('created_at')
            ->selectRaw('user_id, DATE(created_at) as activity_day');

        $activeDayCounts = DB::query()
            ->fromSub($sessionActivityDays->union($aiActivityDays), 'activity_days')
            ->selectRaw('user_id, COUNT(DISTINCT activity_day) as active_days')
            ->groupBy('user_id')
            ->pluck('active_days', 'user_id');

        foreach ($activeDayCounts as $userId => $count) {
            $id = (int) $userId;
            if (isset($metrics[$id])) {
                $metrics[$id]['active_days'] = (int) $count;
            }
        }

        foreach (AiReciteAttempt::query()
            ->whereIn('user_id', $ids)
            ->whereNotNull('created_at')
            ->selectRaw('user_id, MAX(created_at) as latest_at')
            ->groupBy('user_id')
            ->get() as $row) {
            $id = (int) $row->user_id;
            if (! isset($metrics[$id]) || $row->latest_at === null) {
                continue;
            }
            // A recorded check still counts as activity when scoring failed.
            // Keep Last seen and active-window filters on the same source.
            $at = Carbon::parse($row->latest_at)->toIso8601String();
            if ($metrics[$id]['last_activity_at'] === null || $at > $metrics[$id]['last_activity_at']) {
                $metrics[$id]['last_activity_at'] = $at;
            }
        }

        foreach (MemorisationProgress::query()
            ->whereIn('user_id', $ids)
            ->selectRaw("user_id, COUNT(*) as ayahs_practised, SUM(CASE WHEN status IN ('memorised', 'mastered') THEN 1 ELSE 0 END) as memorised_ayahs")
            ->groupBy('user_id')
            ->get() as $row) {
            $id = (int) $row->user_id;
            if (! isset($metrics[$id])) {
                continue;
            }
            $memorised = (int) $row->memorised_ayahs;
            $practised = (int) $row->ayahs_practised;
            $metrics[$id]['ayahs_practised'] = $practised;
            $metrics[$id]['memorised_ayahs'] = $memorised;
            $metrics[$id]['learning_ayahs'] = max(0, $practised - $memorised);
        }

        $ai = AiReciteAttempt::query()->validScored()->whereIn('user_id', $ids)->get([
            'id', 'user_id', 'user_session_id', 'memorisation_assessment_id', 'teacher_assignment_recipient_id',
            'session_recommendation_id', 'attempt_number', 'ayah_range', 'accuracy_percent', 'band', 'created_at',
        ]);
        $ai = $this->dedupeScoredAttempts($ai);
        $aiBuckets = [];
        foreach ($ai as $attempt) {
            $id = (int) $attempt->user_id;
            $aiBuckets[$id][] = (int) $attempt->accuracy_percent;
            if ($attempt->created_at) {
                $current = $metrics[$id]['last_activity_at'] ?? null;
                $at = $attempt->created_at->toIso8601String();
                if ($current === null || $at > $current) {
                    $metrics[$id]['last_activity_at'] = $at;
                }
            }
        }
        $recentWording = [];
        $priorWording = [];
        $cutoffRecent = now()->subDays(7);
        $cutoffPrior = now()->subDays(14);
        foreach ($ai as $attempt) {
            $id = (int) $attempt->user_id;
            if ($attempt->created_at === null || ! isset($metrics[$id])) {
                continue;
            }
            $score = (int) $attempt->accuracy_percent;
            if ($attempt->created_at->gte($cutoffRecent)) {
                $recentWording[$id][] = $score;
            } elseif ($attempt->created_at->gte($cutoffPrior)) {
                $priorWording[$id][] = $score;
            }
        }
        foreach ($aiBuckets as $id => $scores) {
            $metrics[$id]['ai_attempts'] = count($scores);
            $metrics[$id]['ai_success_rate'] = round(array_sum($scores) / count($scores), 1);
        }

        $spots = MemorisationWeakSpot::query()
            ->whereIn('user_id', $ids)
            ->where('status', MemorisationWeakSpot::STATUS_ACTIVE)
            ->orderByDesc('affected_attempt_count')
            ->get(['user_id', 'surah_number', 'ayah_number', 'spot_type', 'affected_attempt_count', 'word_index']);
        $seenSpots = [];
        $seenRecurringAyahs = [];
        foreach ($spots as $spot) {
            $id = (int) $spot->user_id;
            if (! isset($metrics[$id])) {
                continue;
            }
            // Retries can write an exact duplicate. Word-level findings for
            // different words remain separate, rather than disappearing into a
            // generic ayah issue.
            $spotKey = implode(':', [
                $id,
                (int) $spot->surah_number,
                (int) $spot->ayah_number,
                (string) ($spot->spot_type ?: 'unknown'),
                $spot->word_index === null ? 'ayah' : (string) $spot->word_index,
            ]);
            if (isset($seenSpots[$spotKey])) {
                continue;
            }
            $seenSpots[$spotKey] = true;
            $ayahKey = implode(':', [$id, (int) $spot->surah_number, (int) $spot->ayah_number]);
            if ((int) $spot->affected_attempt_count >= 2 && ! isset($seenRecurringAyahs[$ayahKey])) {
                $seenRecurringAyahs[$ayahKey] = true;
                $metrics[$id]['weak_count']++;
                $metrics[$id]['recurring_weak']++;
                if ($metrics[$id]['weak_example'] === null) {
                    $metrics[$id]['weak_example'] = [
                        'surah_name' => QuranMetadata::name((int) $spot->surah_number),
                        'surah_number' => (int) $spot->surah_number,
                        'ayah_number' => (int) $spot->ayah_number,
                        'spot_type' => $spot->spot_type,
                        'word_index' => $spot->word_index,
                    ];
                }
            }
        }

        $plans = MemorisationPracticePlan::query()
            ->whereIn('user_id', $ids)
            ->where('status', MemorisationPracticePlan::STATUS_ACTIVE)
            ->whereNotNull('recommended_review_at')
            ->get(['id', 'user_id', 'surah_number', 'start_ayah', 'end_ayah', 'practice_scope', 'recommended_review_at'])
            ->unique(fn (MemorisationPracticePlan $plan) => implode('|', [
                (int) $plan->user_id,
                (int) $plan->surah_number,
                (int) $plan->start_ayah,
                (int) $plan->end_ayah,
                (string) ($plan->practice_scope ?: 'legacy'),
                $plan->recommended_review_at?->toIso8601String() ?: 'unscheduled',
            ]));
        foreach ($plans as $plan) {
            $id = (int) $plan->user_id;
            if (! isset($metrics[$id]) || $plan->recommended_review_at === null) {
                continue;
            }
            $reviewDay = $plan->recommended_review_at->copy()->startOfDay();
            $today = now()->startOfDay();
            if ($reviewDay->lt($today)) {
                $metrics[$id]['revision_overdue']++;
            } elseif ($reviewDay->equalTo($today)) {
                $metrics[$id]['revision_due_today']++;
            } else {
                $metrics[$id]['revision_upcoming']++;
            }
        }

        $viewerTimezone = $this->practicePreferences->timezone($teacher);
        $recipients = TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $ids)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with('assignment:id,teacher_id,learning_group_id,due_at')
            ->get();
        foreach ($recipients as $recipient) {
            $id = (int) $recipient->student_id;
            if (! isset($metrics[$id])) {
                continue;
            }
            $assignment = $recipient->assignment;
            if ((string) ($assignment?->activity ?? '') === 'tajweed') {
                continue;
            }
            $status = $this->assignments->lifecycleStatus($recipient);
            $before = $metrics[$id]['assignments'];

            TeacherTaskState::applyAssignmentAggregate(
                $metrics[$id]['assignments'],
                $status,
                $this->assignments->reviewState($recipient),
                $recipient->started_at,
                $recipient->student_completed_at,
                $assignment?->due_at,
                $viewerTimezone,
            );

            $after = $metrics[$id]['assignments'];
            if ($after['awaiting_confirmation'] > $before['awaiting_confirmation']
                && (int) $recipient->id > (int) ($metrics[$id]['attention_awaiting_recipient_id'] ?? 0)) {
                $metrics[$id]['attention_awaiting_recipient_id'] = (int) $recipient->id;
            }
            if ($after['overdue'] > $before['overdue']
                && (int) $recipient->id > (int) ($metrics[$id]['attention_overdue_recipient_id'] ?? 0)) {
                $metrics[$id]['attention_overdue_recipient_id'] = (int) $recipient->id;
            }
        }

        $awaitingIds = collect($metrics)->pluck('attention_awaiting_recipient_id')->filter()->values();
        if ($awaitingIds->isNotEmpty()) {
            $latestAttempts = AiReciteAttempt::query()
                ->selectRaw('MAX(id) as id, teacher_assignment_recipient_id')
                ->whereIn('teacher_assignment_recipient_id', $awaitingIds->all())
                ->groupBy('teacher_assignment_recipient_id')
                ->pluck('id', 'teacher_assignment_recipient_id');
            foreach ($metrics as $id => $row) {
                $recipientId = $row['attention_awaiting_recipient_id'] ?? null;
                if ($recipientId && isset($latestAttempts[$recipientId])) {
                    $metrics[$id]['attention_awaiting_attempt_id'] = (int) $latestAttempts[$recipientId];
                }
            }
        }

        $absenceRows = TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('student_id', $ids)
            ->whereIn('learning_group_id', $this->access->teacherGroupIds($teacher))
            ->where('status', 'absent')
            ->whereDate('attendance_date', '>=', now()->subWeeks(2)->startOfWeek(Carbon::MONDAY)->toDateString())
            ->get(['student_id', 'attendance_date'])
            ->groupBy('student_id');
        foreach ($absenceRows as $studentId => $records) {
            $weeks = $records->map(fn (TeacherAttendanceRecord $record) => $record->attendance_date
                ->copy()->startOfWeek(Carbon::MONDAY)->toDateString())->unique()->sortDesc()->values();
            $consecutive = $weeks->sliding(2)->contains(function (Collection $pair): bool {
                if ($pair->count() !== 2) {
                    return false;
                }

                return (int) Carbon::parse($pair[1])->diffInDays(Carbon::parse($pair[0])) === 7;
            });
            if (isset($metrics[(int) $studentId])) {
                $metrics[(int) $studentId]['absence_weeks'] = $weeks->count();
                $metrics[(int) $studentId]['repeated_absence'] = $consecutive;
            }
        }

        $humanAssessments = TeacherRecitationAssessment::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('student_id', $ids)
            ->latest('updated_at')
            ->latest('id')
            ->get(['id', 'student_id', 'tajweed_score', 'annotation', 'updated_at'])
            ->unique('student_id')
            ->keyBy('student_id');

        $cutoff7 = now()->subDays(7);
        $cutoff30 = now()->subDays(30);
        foreach ($metrics as $id => $row) {
            $last = $row['last_activity_at'] ? Carbon::parse($row['last_activity_at']) : null;
            $metrics[$id]['active_7'] = $last !== null && $last->gte($cutoff7);
            $metrics[$id]['active_30'] = $last !== null && $last->gte($cutoff30);
            $metrics[$id]['needs_attention'] = ! $metrics[$id]['active_7']
                || $row['repeated_absence']
                || $row['revision_overdue'] > 0
                || $row['assignments']['overdue'] > 0
                || $row['assignments']['awaiting_confirmation'] > 0
                || $row['recurring_weak'] > 0
                || ($row['ai_attempts'] >= 2 && $row['ai_success_rate'] !== null && $row['ai_success_rate'] < 65);
            $assessment = $humanAssessments->get($id);
            $note = trim((string) ($assessment?->annotation ?? ''));
            $metrics[$id]['last_teacher_assessment'] = $assessment === null ? null : [
                'tajweed_score' => $assessment->tajweed_score === null ? null : (int) $assessment->tajweed_score,
                'note' => $note !== '' ? $note : null,
                'assessed_at' => $assessment->updated_at?->toIso8601String(),
                'source' => 'teacher',
            ];
            $recent = $recentWording[$id] ?? [];
            $prior = $priorWording[$id] ?? [];
            if (count($recent) >= 2 && count($prior) >= 2) {
                $recentAvg = array_sum($recent) / count($recent);
                $priorAvg = array_sum($prior) / count($prior);
                $metrics[$id]['wording_trend'] = $recentAvg > $priorAvg + 3
                    ? 'up'
                    : ($recentAvg < $priorAvg - 3 ? 'down' : 'flat');
            } else {
                $metrics[$id]['wording_trend'] = null;
            }
            $metrics[$id]['recommendation'] = $this->recommendationFor(
                $metrics[$id],
                $humanAssessments->get($id),
            );
        }

        return $metrics;
    }

    /**
     * Recommendations are advisory summaries of evidence the teacher may inspect.
     * AI word matching can flag recall risk, but never establishes tajweed quality.
     *
     * @param  array<string, mixed>  $metric
     * @return array<string, mixed>
     */
    private function recommendationFor(array $metric, ?TeacherRecitationAssessment $humanAssessment): array
    {
        $base = [
            'advisory' => true,
            'requires_teacher_approval' => true,
            'ai_word_match_is_tajweed' => false,
        ];

        if ((int) $metric['recurring_weak'] > 0) {
            return $base + [
                'type' => 'focus',
                'reason' => sprintf(
                    '%d recurring ayah finding%s across scored recitation evidence.',
                    (int) $metric['recurring_weak'],
                    (int) $metric['recurring_weak'] === 1 ? '' : 's',
                ),
                'evidence' => ['recurring_findings' => (int) $metric['recurring_weak']],
            ];
        }

        if ((int) $metric['revision_overdue'] > 0) {
            return $base + [
                'type' => 'needs_help',
                'reason' => sprintf('%d scheduled review%s overdue.', (int) $metric['revision_overdue'], (int) $metric['revision_overdue'] === 1 ? ' is' : 's are'),
                'evidence' => ['overdue_reviews' => (int) $metric['revision_overdue']],
            ];
        }

        if ((int) ($metric['assignments']['overdue'] ?? 0) > 0) {
            return $base + [
                'type' => 'needs_help',
                'reason' => sprintf('%d teacher-assigned task%s overdue.', (int) $metric['assignments']['overdue'], (int) $metric['assignments']['overdue'] === 1 ? ' is' : 's are'),
                'evidence' => ['overdue_tasks' => (int) $metric['assignments']['overdue']],
            ];
        }

        if ($metric['repeated_absence']) {
            return $base + [
                'type' => 'needs_help',
                'reason' => 'Teacher-recorded absences occurred in consecutive weeks.',
                'evidence' => ['attendance_source' => 'teacher_recorded', 'absence_weeks' => (int) $metric['absence_weeks']],
            ];
        }

        if ((int) $metric['ai_attempts'] >= 2 && $metric['ai_success_rate'] !== null && (float) $metric['ai_success_rate'] < 65) {
            return $base + [
                'type' => 'needs_help',
                'reason' => sprintf(
                    'AI word match averages %s%% across %d checks; this indicates recall evidence, not a tajweed assessment.',
                    rtrim(rtrim(number_format((float) $metric['ai_success_rate'], 1), '0'), '.'),
                    (int) $metric['ai_attempts'],
                ),
                'evidence' => ['word_match_average' => (float) $metric['ai_success_rate'], 'scored_checks' => (int) $metric['ai_attempts']],
            ];
        }

        if ($humanAssessment?->tajweed_score !== null && (int) $humanAssessment->tajweed_score >= 4 && $metric['active_30']) {
            return $base + [
                'type' => 'ready_next',
                'reason' => sprintf(
                    'Recent teacher assessment: %d/5, with authorised practice activity in the last 30 days.',
                    (int) $humanAssessment->tajweed_score,
                ),
                'evidence' => [
                    'teacher_assessment_score' => (int) $humanAssessment->tajweed_score,
                    'teacher_assessed_at' => $humanAssessment->updated_at?->toIso8601String(),
                    'active_30_days' => true,
                ],
            ];
        }

        $reason = (int) $metric['ai_attempts'] > 0
            ? 'Recitation evidence is available, but a teacher assessment is still needed before advancing.'
            : 'No scored recitation evidence is available yet.';

        return $base + [
            'type' => 'insufficient_data',
            'reason' => $reason,
            'evidence' => ['scored_checks' => (int) $metric['ai_attempts']],
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, mixed>
     */
    private function activityChart(array $ids, Carbon $start, int $days): array
    {
        $counts = [];
        if ($ids !== []) {
            $sessions = UserSession::query()
                ->whereIn('user_id', $ids)
                ->where('is_onboarding_example', false)
                ->where('last_activity_at', '>=', $start)
                ->get(['last_activity_at']);
            foreach ($sessions as $session) {
                if ($session->last_activity_at === null) {
                    continue;
                }
                $key = $session->last_activity_at->toDateString();
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        }

        $points = [];
        $total = 0;
        for ($offset = 0; $offset < $days; $offset++) {
            $date = $start->copy()->addDays($offset)->toDateString();
            $value = (int) ($counts[$date] ?? 0);
            $total += $value;
            $points[] = ['date' => $date, 'sessions' => $value];
        }

        return [
            'days' => $days,
            'metric' => 'practice_sessions',
            'points' => $points,
            'total' => $total,
            'is_empty' => $total === 0,
        ];
    }

    /**
     * Daily assignment completions and wording-match averages.
     * Wording averages are the scored checks recorded that day. They are not a passage-by-passage comparison.
     *
     * @param  list<int>  $ids
     * @return array{completions: array<string, mixed>, wording: array<string, mixed>}
     */
    private function classInsights(User $teacher, array $ids, Carbon $start, int $days): array
    {
        $completed = [];
        TeacherAssignmentRecipient::query()
            ->whereNotNull('completed_at')
            ->where('completed_at', '>=', $start)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->get(['completed_at'])
            ->each(function (TeacherAssignmentRecipient $recipient) use (&$completed): void {
                $key = $recipient->completed_at?->toDateString();
                if ($key === null) {
                    return;
                }
                $completed[$key] = ($completed[$key] ?? 0) + 1;
            });

        $wordingTotals = [];
        $wordingCounts = [];
        if ($ids !== []) {
            AiReciteAttempt::query()
                ->whereIn('user_id', $ids)
                ->whereNotNull('accuracy_percent')
                ->whereIn('band', ['strong', 'mixed', 'weak'])
                ->where('created_at', '>=', $start)
                ->get(['created_at', 'accuracy_percent'])
                ->each(function (AiReciteAttempt $attempt) use (&$wordingTotals, &$wordingCounts): void {
                    $key = $attempt->created_at?->toDateString();
                    if ($key === null || $attempt->accuracy_percent === null) {
                        return;
                    }
                    $wordingTotals[$key] = ($wordingTotals[$key] ?? 0) + (float) $attempt->accuracy_percent;
                    $wordingCounts[$key] = ($wordingCounts[$key] ?? 0) + 1;
                });
        }

        $completionPoints = [];
        $wordingPoints = [];
        $completionTotal = 0;
        $sampleTotal = 0;
        $sampleSum = 0.0;
        for ($offset = 0; $offset < $days; $offset++) {
            $date = $start->copy()->addDays($offset)->toDateString();
            $count = (int) ($completed[$date] ?? 0);
            $completionTotal += $count;
            $completionPoints[] = ['date' => $date, 'completed' => $count];
            $samples = (int) ($wordingCounts[$date] ?? 0);
            $average = $samples > 0 ? round($wordingTotals[$date] / $samples, 1) : null;
            $sampleTotal += $samples;
            $sampleSum += $samples > 0 ? $wordingTotals[$date] : 0;
            $wordingPoints[] = ['date' => $date, 'average' => $average, 'samples' => $samples];
        }

        return [
            'completions' => [
                'days' => $days,
                'metric' => 'assignments_completed',
                'points' => $completionPoints,
                'total' => $completionTotal,
            ],
            'wording' => [
                'days' => $days,
                'metric' => 'daily_wording_match_average',
                'comparable_passages' => false,
                'points' => $wordingPoints,
                'samples' => $sampleTotal,
                'average' => $sampleTotal > 0 ? round($sampleSum / $sampleTotal, 1) : null,
            ],
        ];
    }

    /**
     * Daily assignment-recipient outcomes for the overview charts.
     *
     * A completion belongs to the date the recipient was marked complete. A due or
     * scheduled revision belongs to the assignment's due date. Both measures are
     * deliberately recipient-based so that a task assigned to several students is
     * represented in the same way as the assignment counts elsewhere in the desk.
     *
     * @param  list<int>  $ids
     * @return array{assignment_completion: array<string, mixed>, revision_consistency: array<string, mixed>}
     */
    private function assignmentTrends(User $teacher, array $ids, Carbon $start, int $days): array
    {
        $dates = [];
        for ($offset = 0; $offset < $days; $offset++) {
            $dates[] = $start->copy()->addDays($offset)->toDateString();
        }

        $assignment = $this->emptyAssignmentTrend($dates, $days, 'assignments_due');
        $revision = $this->emptyAssignmentTrend($dates, $days, 'revisions_scheduled');
        if ($ids === []) {
            return [
                'assignment_completion' => $assignment,
                'revision_consistency' => $revision,
            ];
        }

        $end = $start->copy()->addDays($days)->subSecond();
        $recipients = TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $ids)
            ->where(function ($query) use ($start, $end): void {
                $query->whereBetween('completed_at', [$start, $end])
                    ->orWhereHas('assignment', fn ($assignment) => $assignment->whereBetween('due_at', [$start, $end]));
            })
            ->whereHas('assignment', fn ($assignment) => $assignment->where('teacher_id', $teacher->id))
            ->with(['assignment:id,teacher_id,due_at,activity,hifz_category'])
            ->get(['id', 'teacher_assignment_id', 'student_id', 'completed_at']);

        foreach ($recipients as $recipient) {
            $assignmentDate = $recipient->assignment?->due_at?->toDateString();
            $completedDate = $recipient->completed_at?->toDateString();
            $isRevision = $recipient->assignment?->activity === 'revision'
                || (in_array($recipient->assignment?->activity, [null, ''], true)
                    && in_array($recipient->assignment?->hifz_category, ['sabqi', 'manzil'], true));

            $this->addAssignmentTrendPoint($assignment, $completedDate, $assignmentDate);
            if ($isRevision) {
                $this->addAssignmentTrendPoint($revision, $completedDate, $assignmentDate);
            }
        }

        return [
            'assignment_completion' => $this->finaliseAssignmentTrend($assignment),
            'revision_consistency' => $this->finaliseAssignmentTrend($revision),
        ];
    }

    /**
     * @param  list<string>  $dates
     * @return array<string, mixed>
     */
    private function emptyAssignmentTrend(array $dates, int $days, string $secondaryMetric): array
    {
        return [
            'days' => $days,
            'unit' => 'assignment_recipients',
            'secondary_metric' => $secondaryMetric,
            'definition' => [
                'completed' => 'Recipient records completed on that date.',
                'scheduled' => 'Recipient records whose assignment was due on that date.',
            ],
            'points' => array_map(fn (string $date) => ['date' => $date, 'completed' => 0, 'scheduled' => 0], $dates),
            'completed_sample_size' => 0,
            'scheduled_sample_size' => 0,
            'is_empty' => true,
        ];
    }

    /**
     * @param  array<string, mixed>  $trend
     */
    private function addAssignmentTrendPoint(array &$trend, ?string $completedDate, ?string $scheduledDate): void
    {
        foreach ($trend['points'] as &$point) {
            if ($point['date'] === $completedDate) {
                $point['completed']++;
                $trend['completed_sample_size']++;
            }
            if ($point['date'] === $scheduledDate) {
                $point['scheduled']++;
                $trend['scheduled_sample_size']++;
            }
        }
        unset($point);
    }

    /**
     * @param  array<string, mixed>  $trend
     * @return array<string, mixed>
     */
    private function finaliseAssignmentTrend(array $trend): array
    {
        $trend['is_empty'] = $trend['completed_sample_size'] === 0 && $trend['scheduled_sample_size'] === 0;

        return $trend;
    }

    /**
     * @param  array<int, array<string, mixed>>  $metrics
     * @return array{active: list<array<string, mixed>>, inactive: list<array<string, mixed>>}
     */
    private function activityLists(array $metrics): array
    {
        $users = User::query()->whereIn('id', array_keys($metrics))->get()->keyBy('id');
        $rows = collect($metrics)->map(function (array $metric, int $id) use ($users) {
            $user = $users->get($id);

            return ProfileAvatar::mergeIntoUserArray([
                'id' => $id,
                'name' => $user?->name,
                'last_activity_at' => $metric['last_activity_at'],
                'active_7' => $metric['active_7'],
                'needs_attention' => $metric['needs_attention'],
                'repeated_absence' => $metric['repeated_absence'],
                'ai_success_rate' => $metric['ai_success_rate'],
                'ai_attempts' => $metric['ai_attempts'],
                'recurring_weak' => $metric['recurring_weak'],
                'revision_overdue' => $metric['revision_overdue'],
                'assignments' => $metric['assignments'],
                'attention_awaiting_recipient_id' => $metric['attention_awaiting_recipient_id'] ?? null,
                'attention_awaiting_attempt_id' => $metric['attention_awaiting_attempt_id'] ?? null,
                'attention_overdue_recipient_id' => $metric['attention_overdue_recipient_id'] ?? null,
            ], $user);
        })->filter(fn (array $row) => $row['name']);

        return [
            'active' => $rows->filter(fn (array $row) => $row['active_7'])
                ->sortByDesc('last_activity_at')->take(6)->values()->all(),
            'inactive' => $rows->filter(fn (array $row) => ! $row['active_7'])
                ->sortBy('last_activity_at')->take(6)->values()->all(),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function recentAi(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return AiReciteAttempt::query()
            ->validScored()
            ->whereIn('user_id', $ids)
            ->with('user:id,name')
            ->latest('created_at')
            ->limit(8)
            ->get()
            ->map(function (AiReciteAttempt $attempt) {
                $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];

                return [
                    'id' => (int) $attempt->id,
                    'student_id' => (int) $attempt->user_id,
                    'student_name' => $attempt->user?->name,
                    'accuracy_percent' => (int) $attempt->accuracy_percent,
                    'band' => $attempt->band,
                    'surah_number' => (int) ($range['surah'] ?? $range['surah_number'] ?? 0) ?: null,
                    'surah_name' => $range['surah_name'] ?? QuranMetadata::name((int) ($range['surah'] ?? 0)),
                    'ayah_start' => isset($range['from']) ? (int) $range['from'] : null,
                    'ayah_end' => isset($range['to']) ? (int) $range['to'] : null,
                    'created_at' => $attempt->created_at?->toIso8601String(),
                ];
            })->all();
    }

    /**
     * @param  list<int>  $ids
     * @return array<string, int>
     */
    /**
     * @param  array<int, array<string, mixed>>  $metrics
     * @return array{learning: int, practising: int, revising: int, mastered: int}
     */
    private function stageDistribution(array $metrics): array
    {
        $dist = ['learning' => 0, 'practising' => 0, 'revising' => 0, 'mastered' => 0];
        foreach ($metrics as $row) {
            if (($row['recommendation']['type'] ?? null) === 'ready_next') {
                $dist['mastered']++;
            } elseif (($row['revision_overdue'] ?? 0) > 0 || ($row['revision_upcoming'] ?? 0) > 0) {
                $dist['revising']++;
            } elseif ($row['active_7'] ?? false) {
                $dist['practising']++;
            } else {
                $dist['learning']++;
            }
        }

        return $dist;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function activePlanProgressByStudent(User $teacher, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $plans = LearningPlan::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('student_id', $ids)
            ->where('status', LearningPlanStatus::Active->value)
            ->with(['items.assignment.recipients'])
            ->get();

        $out = [];
        foreach ($plans as $plan) {
            $presented = $this->learningPlans->presentPlan($plan);
            $studentId = (int) $plan->student_id;
            $out[$studentId] = [
                'id' => (int) $plan->id,
                'percent' => (int) ($presented['progress']['percent'] ?? 0),
                'overdue' => (int) ($presented['progress']['overdue'] ?? 0),
                'total' => (int) ($presented['progress']['total'] ?? 0),
                'completed' => (int) ($presented['progress']['completed'] ?? 0),
            ];
        }

        return $out;
    }

    private function learningStatusSortRank(string $key): int
    {
        return match ($key) {
            ClassLearningPerformanceService::STATUS_REQUIRES_SUPPORT => 0,
            ClassLearningPerformanceService::STATUS_BEHIND_PLAN => 1,
            ClassLearningPerformanceService::STATUS_INSUFFICIENT_EVIDENCE => 2,
            ClassLearningPerformanceService::STATUS_IMPROVING => 3,
            ClassLearningPerformanceService::STATUS_ON_TRACK => 4,
            default => 5,
        };
    }

    /**
     * Latest explicit teacher judgement in the selected window.
     * Students with no judgement in that window stay not assessed.
     *
     * @param  list<int>  $ids
     * @return array{
     *     improving: int,
     *     on_track: int,
     *     requires_support: int,
     *     not_assessed: int,
     *     student_ids: array<string, list<int>>
     * }
     */
    private function classProgressJudgements(User $teacher, array $ids, int $days): array
    {
        $buckets = [
            'improving' => [],
            'on_track' => [],
            'requires_support' => [],
            'not_assessed' => [],
        ];
        $ids = array_values(array_unique(array_map(static fn ($id) => (int) $id, $ids)));
        if ($ids === []) {
            return [
                'improving' => 0,
                'on_track' => 0,
                'requires_support' => 0,
                'not_assessed' => 0,
                'student_ids' => $buckets,
            ];
        }

        $since = now()->subDays(max(1, $days) - 1)->startOfDay();
        $latest = [];
        $rows = TeacherHomeworkProgressAssessment::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('student_id', $ids)
            ->whereNull('superseded_at')
            ->where('assessed_at', '>=', $since)
            ->orderByDesc('assessed_at')
            ->orderByDesc('id')
            ->get(['student_id', 'status']);
        foreach ($rows as $row) {
            $studentId = (int) $row->student_id;
            if (isset($latest[$studentId])) {
                continue;
            }
            $status = $row->status instanceof TeacherHomeworkProgressStatus
                ? $row->status->value
                : (string) $row->status;
            if (isset($buckets[$status])) {
                $latest[$studentId] = $status;
            }
        }

        foreach ($ids as $id) {
            $status = $latest[$id] ?? 'not_assessed';
            $buckets[$status][] = $id;
        }

        return [
            'improving' => count($buckets['improving']),
            'on_track' => count($buckets['on_track']),
            'requires_support' => count($buckets['requires_support']),
            'not_assessed' => count($buckets['not_assessed']),
            'student_ids' => $buckets,
        ];
    }

    private function assignmentCounts(User $teacher, array $ids): array
    {
        $counts = ['pending' => 0, 'in_progress' => 0, 'completed' => 0, 'overdue' => 0, 'awaiting_confirmation' => 0, 'outstanding' => 0, 'revision_outstanding' => 0];
        if ($ids === []) {
            return $counts;
        }

        $timezone = $this->practicePreferences->timezone($teacher);
        $recipients = TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $ids)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with('assignment:id,teacher_id,learning_group_id,due_at,activity,hifz_category')
            ->get();

        foreach ($recipients as $recipient) {
            $assignment = $recipient->assignment;
            $status = $this->assignments->lifecycleStatus($recipient);
            $activity = (string) ($assignment?->activity ?? '');
            if ($activity === 'tajweed') {
                continue;
            }
            $category = (string) ($assignment?->hifz_category ?? '');
            $isRevision = $activity === 'revision'
                || ($activity === '' && in_array($category, ['sabqi', 'manzil'], true));
            if ($isRevision && $status !== AssignmentStatus::Completed->value) {
                $counts['revision_outstanding']++;
            }

            TeacherTaskState::applyAssignmentAggregate(
                $counts,
                $status,
                $this->assignments->reviewState($recipient),
                $recipient->started_at,
                $recipient->student_completed_at,
                $assignment?->due_at,
                $timezone,
            );
        }

        return $counts;
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function outstandingRevision(User $teacher, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $ids)
            ->where('status', '!=', AssignmentStatus::Completed->value)
            ->whereHas('assignment', function ($query) use ($teacher) {
                $query->where('teacher_id', $teacher->id)
                    ->where(function ($inner) {
                        $inner->where('activity', 'revision')
                            ->orWhere(function ($legacy) {
                                $legacy->whereNull('activity')->whereIn('hifz_category', ['sabqi', 'manzil']);
                            });
                    });
            })
            ->with(['assignment:id,surah_number,ayah_start,ayah_end,due_at,activity', 'student:id,name'])
            ->latest('id')
            ->limit(6)
            ->get()
            ->map(function (TeacherAssignmentRecipient $recipient) {
                $assignment = $recipient->assignment;
                $surah = (int) ($assignment->surah_number ?? 0);

                return [
                    'recipient_id' => (int) $recipient->id,
                    'student_id' => (int) $recipient->student_id,
                    'student_name' => $recipient->student?->name,
                    'label' => QuranMetadata::passageLabel(
                        $surah,
                        (int) ($assignment->ayah_start ?? 0),
                        (int) ($assignment->ayah_end ?? 0),
                    ),
                    'due_at' => $assignment?->due_at?->toIso8601String(),
                    'overdue' => $this->assignments->isDateOverdue($recipient, $assignment),
                    'status' => $this->assignments->lifecycleStatus($recipient),
                ];
            })
            ->all();
    }

    /**
     * Homework waiting for this teacher's review.
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function awaitingHomework(User $teacher, array $ids): array
    {
        return $this->homeworkQueueRows($teacher, $ids, true, false);
    }

    /**
     * Open homework whose due date has passed.
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function overdueHomework(User $teacher, array $ids): array
    {
        return $this->homeworkQueueRows($teacher, $ids, false, true);
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function homeworkQueueRows(User $teacher, array $ids, bool $awaitingReview, bool $overdueOnly): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $ids)
            ->where('status', '!=', AssignmentStatus::Completed->value)
            ->where('status', '!=', AssignmentStatus::Cancelled->value)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with(['assignment:id,surah_number,ayah_start,ayah_end,due_at,activity,hifz_category', 'student:id,name'])
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(function (TeacherAssignmentRecipient $recipient) {
                $assignment = $recipient->assignment;
                $surah = (int) ($assignment->surah_number ?? 0);

                return [
                    'recipient_id' => (int) $recipient->id,
                    'student_id' => (int) $recipient->student_id,
                    'student_name' => $recipient->student?->name,
                    'label' => QuranMetadata::passageLabel(
                        $surah,
                        (int) ($assignment->ayah_start ?? 0),
                        (int) ($assignment->ayah_end ?? 0),
                    ),
                    'due_at' => $assignment?->due_at?->toIso8601String(),
                    'overdue' => $this->assignments->isDateOverdue($recipient, $assignment),
                    'status' => $this->assignments->lifecycleStatus($recipient),
                    'awaiting_review' => $this->assignments->lifecycleStatus($recipient) === AssignmentStatus::AwaitingConfirmation->value,
                ];
            });

        if ($awaitingReview) {
            $rows = $rows->filter(fn (array $row) => $row['awaiting_review'] === true);
        }
        if ($overdueOnly) {
            $rows = $rows->filter(fn (array $row) => $row['overdue'] === true && $row['awaiting_review'] !== true)
                ->sortBy(fn (array $row) => (string) ($row['due_at'] ?? '9999'));
        }

        return $rows->take(6)->values()->all();
    }

    /**
     * Open revision recommendations this teacher still has to accept or assign.
     * Dismissed and already assigned rows stay out of the queue.
     *
     * @return list<array<string, mixed>>
     */
    private function revisionDecisions(User $teacher): array
    {
        $rows = [];
        $seen = [];
        foreach (RevisionRecommendation::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('status', [
                RevisionRecommendationStatus::Pending->value,
                RevisionRecommendationStatus::Accepted->value,
            ])
            ->with('student:id,name')
            ->orderByRaw("case status when 'accepted' then 0 else 1 end")
            ->latest('id')
            ->limit(20)
            ->get() as $row) {
            $status = $row->status instanceof RevisionRecommendationStatus ? $row->status->value : (string) $row->status;
            $surah = (int) $row->surah_number;
            $start = (int) $row->ayah_start;
            $end = (int) $row->ayah_end;
            if ($end < $start) {
                $end = $start;
            }
            $key = (int) $row->student_id.':'.(string) $row->activity.':'.$surah.':'.$start.':'.$end;
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $rows[] = [
                'id' => (int) $row->id,
                'student_id' => (int) $row->student_id,
                'student_name' => $row->student?->name,
                'status' => $status,
                'label' => QuranMetadata::passageLabel($surah, $start, $end),
            ];
            if (count($rows) >= 5) {
                break;
            }
        }

        return $rows;
    }

    /**
     * @return array{active: int, average_percent: int|null, rows: list<array<string, mixed>>}
     */
    private function planProgress(User $teacher): array
    {
        $plans = LearningPlan::query()
            ->where('teacher_id', $teacher->id)
            ->where('status', LearningPlanStatus::Active->value)
            ->with(['student:id,name', 'items.assignment.recipients'])
            ->latest('id')
            ->limit(20)
            ->get();

        $rows = $plans->map(function (LearningPlan $plan) {
            $presented = $this->learningPlans->presentPlan($plan);

            return [
                'id' => (int) $plan->id,
                'student_id' => (int) $plan->student_id,
                'student_name' => $plan->student?->name,
                'title' => $plan->title,
                'percent' => (int) ($presented['progress']['percent'] ?? 0),
                'completed' => (int) ($presented['progress']['completed'] ?? 0),
                'total' => (int) ($presented['progress']['total'] ?? 0),
                'overdue' => (int) ($presented['progress']['overdue'] ?? 0),
            ];
        })->sortBy([
            ['overdue', 'desc'],
            ['percent', 'asc'],
        ])->values();

        $average = $rows->isEmpty() ? null : (int) round((float) $rows->avg('percent'));

        return [
            'active' => $rows->count(),
            'average_percent' => $average,
            'rows' => $rows->take(5)->all(),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    private function recentCompletions(User $teacher, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $ids)
            ->where('status', AssignmentStatus::Completed->value)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with(['assignment:id,surah_number,ayah_start,ayah_end,activity', 'student:id,name'])
            ->orderByDesc('completed_at')
            ->limit(6)
            ->get()
            ->map(function (TeacherAssignmentRecipient $recipient) {
                $assignment = $recipient->assignment;
                $surah = (int) ($assignment->surah_number ?? 0);

                return [
                    'recipient_id' => (int) $recipient->id,
                    'student_id' => (int) $recipient->student_id,
                    'student_name' => $recipient->student?->name,
                    'label' => QuranMetadata::passageLabel(
                        $surah,
                        (int) ($assignment->ayah_start ?? 0),
                        (int) ($assignment->ayah_end ?? 0),
                    ),
                    'activity' => $assignment?->activity,
                    'completed_at' => $recipient->completed_at?->toIso8601String(),
                ];
            })
            ->all();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Collection<int, LearningGroup>>
     */
    private function sharedGroups(User $teacher, array $ids): Collection
    {
        $groupIds = $this->access->teacherGroupIds($teacher);
        if ($ids === [] || $groupIds->isEmpty()) {
            return collect();
        }

        return GroupMembership::query()
            ->whereIn('user_id', $ids)
            ->whereIn('learning_group_id', $groupIds)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->where('analytics_consent_status', AnalyticsConsentStatus::Granted->value)
            ->where('analytics_consent_version', GroupMembership::ANALYTICS_CONSENT_VERSION)
            ->whereColumn('analytics_consent_user_id', 'user_id')
            ->with('learningGroup:id,name')
            ->get()
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->map(fn (GroupMembership $membership) => $membership->learningGroup)->filter()->unique('id')->values());
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @return array<string, mixed>
     */
    private function overviewSection(User $teacher, User $student, array $metrics): array
    {
        $saved = UserSession::query()
            ->where('user_id', $student->id)
            ->where('is_onboarding_example', false)
            ->whereIn('status', UserSessionStatus::unfinishedDatabaseValues())
            ->latest('last_activity_at')
            ->first();

        return [
            'metrics' => [
                'sessions' => $metrics['sessions'],
                'practice_seconds' => $metrics['practice_seconds'],
                'active_days' => $metrics['active_days'],
                'memorised_ayahs' => $metrics['memorised_ayahs'],
                'learning_ayahs' => $metrics['learning_ayahs'],
                'ayahs_practised' => $metrics['ayahs_practised'],
                'last_activity_at' => $metrics['last_activity_at'],
                'needs_attention' => (bool) ($metrics['needs_attention'] ?? false),
                'ai_success_rate' => $metrics['ai_success_rate'] ?? null,
                'ai_attempts' => (int) ($metrics['ai_attempts'] ?? 0),
                'active_7' => (bool) ($metrics['active_7'] ?? false),
                'weak_count' => (int) ($metrics['weak_count'] ?? 0),
                'revision_overdue' => (int) ($metrics['revision_overdue'] ?? 0),
                'assignments' => $metrics['assignments'],
                'recommendation' => $metrics['recommendation'],
            ],
            'calendar' => $this->calendar((int) $student->id),
            ...$this->attendanceOverviewPayload($teacher, $student),
            'hifz_this_week' => $this->hifzThisWeek($teacher, $student),
            'latest_saved' => $saved ? $this->presentSession($saved) : null,
            'learning_history' => app(DashboardService::class)->activityLog($student, 20),
            'self_assessments' => app(StudentSelfAssessmentService::class)->forTeacher($teacher, $student),
            'teaching' => $this->teachingSupport($teacher, $student),
        ];
    }

    /**
     * Three profile stats from recorded attendance, assignments, and teacher ratings.
     * Homework completion is never treated as memorisation mastery.
     *
     * @param  array<string, mixed>  $metrics
     * @param  array<string, mixed>  $overview
     * @param  array<string, mixed>  $hifz
     * @return array<string, mixed>
     */
    private function profileSummary(User $teacher, User $student, array $metrics, array $overview, array $hifz): array
    {
        $lessons = is_array($hifz['lessons'] ?? null) ? $hifz['lessons'] : [];
        $completed = (int) ($lessons['completed'] ?? 0);
        $total = (int) ($lessons['total'] ?? 0);
        $attendance = is_array($overview['attendance_summary'] ?? null) ? $overview['attendance_summary'] : [];
        $scores = TeacherRecitationAssessment::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->whereBetween('tajweed_score', [1, 5])
            ->pluck('tajweed_score');
        $last = is_array($metrics['last_teacher_assessment'] ?? null) ? $metrics['last_teacher_assessment'] : null;

        return [
            'attendance_percent' => array_key_exists('rate_percent', $attendance) ? $attendance['rate_percent'] : null,
            'attendance_total' => (int) ($attendance['total'] ?? 0),
            'attendance_source' => 'teacher_recorded',
            'homework_completion_percent' => $total > 0 ? (int) round(($completed / $total) * 100) : null,
            'homework_completed' => $completed,
            'homework_total' => $total,
            'homework_is_memorisation' => false,
            'teacher_stars' => $scores->isEmpty() ? null : [
                'average' => round((float) $scores->avg(), 1),
                'count' => $scores->count(),
                'source' => 'teacher_assessment',
            ],
            'latest_assessment' => $last,
        ];
    }

    /**
     * Compact profile blocks. Reuses assignments, word-match spots, and teacher findings.
     *
     * @return array<string, mixed>
     */
    private function teachingSupport(User $teacher, User $student): array
    {
        $recipients = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with('assignment:id,surah_number,ayah_start,ayah_end,activity,due_at,hifz_category')
            ->latest('id')
            ->limit(40)
            ->get();

        $presentTask = function (TeacherAssignmentRecipient $recipient): array {
            $assignment = $recipient->assignment;
            $surah = (int) ($assignment->surah_number ?? 0);
            $start = (int) ($assignment->ayah_start ?? 0);
            $end = (int) ($assignment->ayah_end ?: $start);
            $status = $recipient->status instanceof AssignmentStatus ? $recipient->status->value : (string) $recipient->status;

            return [
                'id' => (int) $recipient->id,
                'label' => QuranMetadata::name($surah).' · '.$start.($end !== $start ? '–'.$end : ''),
                'activity' => (string) ($assignment->activity ?: ($assignment->hifz_category ?: 'revision')),
                'status' => $status,
                'due_on' => $assignment?->due_at?->toDateString(),
                'overdue' => $status !== AssignmentStatus::Completed->value
                    && $assignment?->due_at !== null
                    && $assignment->due_at->isPast(),
            ];
        };

        $isCompleted = fn (TeacherAssignmentRecipient $recipient): bool => ($recipient->status instanceof AssignmentStatus
            ? $recipient->status
            : AssignmentStatus::tryFrom((string) $recipient->status)) === AssignmentStatus::Completed;

        $spots = MemorisationWeakSpot::query()
            ->where('user_id', $student->id)
            ->orderByDesc('last_identified_at')
            ->limit(40)
            ->get();

        $compactSpot = function (MemorisationWeakSpot $spot, string $kind): array {
            return [
                'id' => (int) $spot->id,
                'label' => QuranMetadata::name((int) $spot->surah_number).' · '.(int) $spot->ayah_number,
                'kind' => $kind,
                'count' => (int) $spot->affected_attempt_count,
                'is_tajweed_assessment' => false,
                'status' => (string) $spot->status,
                'review' => $spot->teacher_review_status,
            ];
        };

        $observations = $this->wordCoachings->recurringTeacherMistakes($teacher, $student);

        return [
            'upcoming' => $recipients->reject($isCompleted)->take(5)->map($presentTask)->values()->all(),
            'completed' => $recipients->filter($isCompleted)->take(4)->map($presentTask)->values()->all(),
            'practice_areas' => [
                'word_match' => $spots
                    ->filter(fn (MemorisationWeakSpot $spot) => $spot->status === MemorisationWeakSpot::STATUS_ACTIVE
                        && $spot->teacher_review_status === null
                        && (int) $spot->affected_attempt_count >= 2)
                    ->take(6)
                    ->map(fn (MemorisationWeakSpot $spot) => $compactSpot($spot, 'word_match'))
                    ->values()
                    ->all(),
                'teacher_confirmed' => array_values([
                    ...$spots
                        ->filter(fn (MemorisationWeakSpot $spot) => $spot->teacher_review_status === MemorisationWeakSpot::REVIEW_CONFIRMED
                            && $spot->status !== MemorisationWeakSpot::STATUS_RESOLVED)
                        ->take(6)
                        ->map(fn (MemorisationWeakSpot $spot) => $compactSpot($spot, 'teacher_confirmed'))
                        ->values()
                        ->all(),
                ]),
                'teacher_observations' => $observations,
                'resolved' => $spots
                    ->filter(fn (MemorisationWeakSpot $spot) => $spot->status === MemorisationWeakSpot::STATUS_RESOLVED
                        || $spot->teacher_review_status === MemorisationWeakSpot::REVIEW_DISMISSED)
                    ->take(6)
                    ->map(fn (MemorisationWeakSpot $spot) => $compactSpot($spot, 'resolved'))
                    ->values()
                    ->all(),
            ],
        ];
    }

    /**
     * @return array{attendance: list<array{date: string, status: string, group: string, notes: string|null, source: string}>, attendance_summary: array{rate_percent: int|null, total: int, counts: array{present: int, absent: int, late: int, excused: int}, source: string}}
     */
    private function attendanceOverviewPayload(User $teacher, User $student): array
    {
        $summary = $this->attendance->profileForStudent($teacher, $student);

        return [
            'attendance' => $summary['history'],
            'attendance_summary' => [
                'rate_percent' => $summary['rate_percent'],
                'total' => $summary['total'],
                'counts' => $summary['counts'],
                'source' => 'teacher_recorded',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function analyticsSection(User $teacher, User $student, array $metrics): array
    {
        $overview = $this->overviewSection($teacher, $student, $metrics);
        $practice = $this->practiceSection($student);
        $weak = $this->weakSection($student, $teacher);
        $ai = $this->aiSection($teacher, $student);
        $revision = $this->revisionSection($teacher, $student);

        return [
            'metrics' => $overview['metrics'],
            'calendar' => $overview['calendar'],
            'latest_saved' => $practice['latest_saved'] ?? $overview['latest_saved'],
            'sessions' => array_slice($practice['sessions'] ?? [], 0, 6),
            'weak' => array_slice($weak['items'] ?? [], 0, 6),
            'success_rate' => $ai['success_rate'] ?? null,
            'attempts' => array_slice($ai['attempts'] ?? [], 0, 6),
            'revisit' => array_slice($revision['revisit'] ?? [], 0, 6),
            'plans' => array_slice($revision['plans'] ?? [], 0, 6),
        ];
    }

    /**
     * @return list<array{date: string, active: bool}>
     */
    private function calendar(int $studentId): array
    {
        $start = now()->subDays(34)->startOfDay();
        $active = [];
        UserSession::query()
            ->where('user_id', $studentId)
            ->where('is_onboarding_example', false)
            ->where('last_activity_at', '>=', $start)
            ->get(['last_activity_at'])
            ->each(function (UserSession $session) use (&$active) {
                if ($session->last_activity_at) {
                    $active[$session->last_activity_at->toDateString()] = true;
                }
            });
        AiReciteAttempt::query()
            ->where('user_id', $studentId)
            ->where('created_at', '>=', $start)
            ->get(['created_at'])
            ->each(function (AiReciteAttempt $attempt) use (&$active) {
                if ($attempt->created_at) {
                    $active[$attempt->created_at->toDateString()] = true;
                }
            });

        $days = [];
        for ($i = 0; $i < 35; $i++) {
            $date = $start->copy()->addDays($i)->toDateString();
            $days[] = ['date' => $date, 'active' => isset($active[$date])];
        }

        return $days;
    }

    /** @return array{sabaq: int, sabqi: int, manzil: int, total: int, manzil_neglected: bool} */
    private function hifzThisWeek(User $teacher, User $student): array
    {
        $start = now()->startOfWeek(Carbon::MONDAY);
        $counts = ['sabaq' => 0, 'sabqi' => 0, 'manzil' => 0];
        $assignmentMatch = fn ($query) => $query->where('teacher_id', $teacher->id)->whereNotNull('hifz_category');

        $sessions = UserSession::query()
            ->where('user_id', $student->id)
            ->where('is_onboarding_example', false)
            ->where('status', UserSessionStatus::Completed->value)
            ->where('last_activity_at', '>=', $start)
            ->whereHas('assignmentRecipient.assignment', $assignmentMatch)
            ->with('assignmentRecipient.assignment')
            ->get();
        foreach ($sessions as $session) {
            if ($session->assignmentRecipient?->assignment?->kind !== AssignmentKind::Practice) {
                continue;
            }
            $category = $session->assignmentRecipient->assignment->hifz_category;
            if (isset($counts[$category])) {
                $counts[$category]++;
            }
        }

        $attempts = AiReciteAttempt::query()
            ->validScored()
            ->where('user_id', $student->id)
            ->where('created_at', '>=', $start)
            ->whereHas('assignmentRecipient.assignment', $assignmentMatch)
            ->with('assignmentRecipient.assignment')
            ->get();
        foreach ($this->dedupeScoredAttempts($attempts) as $attempt) {
            if ($attempt->assignmentRecipient?->assignment?->kind !== AssignmentKind::AiRecite) {
                continue;
            }
            $category = $attempt->assignmentRecipient->assignment->hifz_category;
            if (isset($counts[$category])) {
                $counts[$category]++;
            }
        }

        $total = array_sum($counts);

        return $counts + ['total' => $total, 'manzil_neglected' => $total >= 2 && $counts['manzil'] === 0];
    }

    /**
     * @return array<string, mixed>
     */
    private function practiceSection(User $student): array
    {
        $sessions = UserSession::query()
            ->where('user_id', $student->id)
            ->where('is_onboarding_example', false)
            ->with('assignmentRecipient.assignment')
            ->latest('last_activity_at')
            ->latest('id')
            ->limit(30)
            ->get();

        $attemptsBySession = $sessions->isEmpty()
            ? collect()
            : AiReciteAttempt::query()
                ->where('user_id', $student->id)
                ->whereIn('user_session_id', $sessions->pluck('id'))
                ->with('assessment:id,status,recognition_data')
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
                ->groupBy('user_session_id');

        $presented = $sessions
            ->map(function (UserSession $session) use ($attemptsBySession) {
                $attempt = $attemptsBySession->get($session->id)?->first();

                return $this->presentSession(
                    $session,
                    $attempt instanceof AiReciteAttempt ? $this->presentAttemptEvidence($attempt) : null,
                );
            })
            ->all();

        $saved = UserSession::query()
            ->where('user_id', $student->id)
            ->where('is_onboarding_example', false)
            ->whereIn('status', UserSessionStatus::unfinishedDatabaseValues())
            ->latest('last_activity_at')
            ->first();

        return [
            'sessions' => $presented,
            'latest_saved' => $saved ? $this->presentSession($saved) : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentSession(UserSession $session, ?array $evidence = null): array
    {
        $meta = is_array($session->metadata) ? $session->metadata : [];
        $config = is_array($meta['config'] ?? null) ? $meta['config'] : [];
        $status = $session->status instanceof UserSessionStatus ? $session->status->value : (string) $session->status;
        $ayahStart = isset($config['rangeStart']) ? (int) $config['rangeStart'] : (isset($meta['range_start']) ? (int) $meta['range_start'] : null);
        $ayahEnd = isset($config['rangeEnd']) ? (int) $config['rangeEnd'] : (isset($meta['range_end']) ? (int) $meta['range_end'] : null);
        $surahNumber = $session->surah_number ? (int) $session->surah_number : null;
        $assignedRange = $this->presentAssignmentRange($session->assignmentRecipient?->assignment);
        $practicedRange = ($surahNumber && $ayahStart)
            ? [
                'surah' => $surahNumber,
                'from' => $ayahStart,
                'to' => (int) ($ayahEnd ?: $ayahStart),
                'surah_name' => QuranMetadata::name($surahNumber),
            ]
            : null;

        return [
            'id' => (int) $session->id,
            'status' => $status,
            'surah_number' => $surahNumber,
            'surah_name' => $surahNumber ? QuranMetadata::name($surahNumber) : null,
            'ayah_number' => $session->ayah_number ? (int) $session->ayah_number : null,
            'ayah_start' => $ayahStart,
            'ayah_end' => $ayahEnd,
            'duration_seconds' => (int) $session->session_duration_seconds,
            'started_at' => $session->started_at?->toIso8601String(),
            'ended_at' => $session->ended_at?->toIso8601String(),
            'last_activity_at' => $session->last_activity_at?->toIso8601String(),
            'assigned_range' => $assignedRange,
            'practiced_range' => $practicedRange,
            'evidence' => $evidence,
        ];
    }

    /**
     * The teacher's current plan for this student, preferring an active plan.
     *
     * @return array{id: int, title: string, status: string}|null
     */
    private function currentLearningPlan(User $teacher, User $student): ?array
    {
        $rank = [
            LearningPlanStatus::Active->value => 0,
            LearningPlanStatus::Paused->value => 1,
            LearningPlanStatus::Draft->value => 2,
            LearningPlanStatus::Completed->value => 3,
        ];
        $plan = LearningPlan::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->where('status', '!=', LearningPlanStatus::Archived->value)
            ->get(['id', 'title', 'status'])
            ->sortByDesc('id')
            ->sortBy(function (LearningPlan $plan) use ($rank) {
                $status = $plan->status instanceof LearningPlanStatus ? $plan->status->value : (string) $plan->status;

                return $rank[$status] ?? 9;
            })
            ->first();
        if (! $plan instanceof LearningPlan) {
            return null;
        }
        $status = $plan->status instanceof LearningPlanStatus ? $plan->status->value : (string) $plan->status;

        return [
            'id' => (int) $plan->id,
            'title' => trim((string) $plan->title),
            'status' => $status,
        ];
    }

    /**
     * Open tasks whose range includes an ayah, so a repeated flag is not assigned twice unnoticed.
     *
     * @return Collection<int, TeacherAssignment>
     */
    private function openAssignmentsForStudent(User $teacher, User $student): Collection
    {
        return TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->whereHas('recipients', function ($query) use ($student) {
                $query->where('student_id', $student->id)
                    ->where('status', '!=', AssignmentStatus::Completed->value);
            })
            ->get(['id', 'surah_number', 'ayah_start', 'ayah_end']);
    }

    /**
     * @param  Collection<int, TeacherAssignment>  $assignments
     */
    private function assignmentCoversAyah(Collection $assignments, int $surah, int $ayah): bool
    {
        return $assignments->contains(function (TeacherAssignment $assignment) use ($surah, $ayah) {
            $from = (int) $assignment->ayah_start;
            $to = max($from, (int) ($assignment->ayah_end ?: $from));

            return (int) $assignment->surah_number === $surah && $ayah >= $from && $ayah <= $to;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function weakSection(User $student, ?User $teacher = null): array
    {
        $openAssignments = $teacher ? $this->openAssignmentsForStudent($teacher, $student) : collect();
        $spots = MemorisationWeakSpot::query()
            ->where('user_id', $student->id)
            ->where('status', MemorisationWeakSpot::STATUS_ACTIVE)
            ->where('affected_attempt_count', '>=', 2)
            ->where(function ($query) {
                $query->whereNull('teacher_review_status')
                    ->orWhere('teacher_review_status', '!=', MemorisationWeakSpot::REVIEW_DISMISSED);
            })
            ->withCount('occurrences')
            ->orderByDesc('last_identified_at')
            ->orderByDesc('id')
            ->orderByDesc('affected_attempt_count')
            ->get()
            ->unique(fn (MemorisationWeakSpot $spot) => implode(':', [
                (int) $spot->user_id,
                (int) $spot->surah_number,
                (int) $spot->ayah_number,
                (string) ($spot->spot_type ?: 'unknown'),
                $spot->word_index === null ? 'ayah' : (string) $spot->word_index,
            ]))
            ->take(40)
            ->values();

        $evidenceAttempts = $this->attemptsForWeakSpots($student, $spots);
        $items = $spots->map(function (MemorisationWeakSpot $spot) use ($evidenceAttempts, $openAssignments) {
            $presented = $this->difficulties->present($spot, includeHistory: false);
            $presented['evidence_url'] = $this->memorisationEvidenceUrl(
                (int) $spot->surah_number,
                (int) $spot->ayah_number,
                (int) $spot->ayah_number,
                true
            );
            $presented['evidence'] = ($attempt = $this->attemptForWeakSpot($spot, $evidenceAttempts))
                ? $this->presentAttemptEvidence($attempt)
                : null;
            $presented['active_revision'] = $this->assignmentCoversAyah(
                $openAssignments,
                (int) $spot->surah_number,
                (int) $spot->ayah_number,
            );

            return $presented;
        })->all();

        return ['items' => $items];
    }

    /**
     * @return array<string, mixed>
     */
    private function aiSection(User $teacher, User $student): array
    {
        $attempts = AiReciteAttempt::query()
            ->where('user_id', $student->id)
            ->with(['assignmentRecipient.assignment', 'assessment:id,status,recognition_data'])
            ->latest('created_at')
            ->latest('id')
            ->limit(30)
            ->get();
        $attempts = $this->dedupeScoredAttempts($attempts);
        $humanAssessments = TeacherRecitationAssessment::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('ai_recite_attempt_id', $attempts->pluck('id'))
            ->get()
            ->keyBy('ai_recite_attempt_id');
        $reviews = TeacherRecitationReview::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('ai_recite_attempt_id', $attempts->pluck('id'))
            ->get(['ai_recite_attempt_id', 'status', 'teacher_assignment_id'])
            ->keyBy('ai_recite_attempt_id');

        // Directory and profile use the same full-history denominator. The
        // visible history remains limited to the most recent 30 checks.
        $scored = AiReciteAttempt::query()
            ->validScored()
            ->where('user_id', $student->id)
            ->get([
                'id', 'user_session_id', 'memorisation_assessment_id', 'teacher_assignment_recipient_id',
                'session_recommendation_id', 'attempt_number', 'ayah_range', 'accuracy_percent', 'created_at', 'band',
            ]);
        $scored = $this->dedupeScoredAttempts($scored);
        $rate = $scored->isEmpty() ? null : round((float) $scored->avg('accuracy_percent'), 1);

        return [
            'success_rate' => $rate,
            'score_count' => $scored->count(),
            'score_window_start' => $scored->min('created_at')?->toIso8601String(),
            'score_window_end' => $scored->max('created_at')?->toIso8601String(),
            'difficulties' => $this->difficulties->studentSummary($teacher, $student),
            'attempts' => $attempts->map(function (AiReciteAttempt $attempt) use ($humanAssessments, $reviews) {
                $human = $humanAssessments->get($attempt->id);
                $review = $reviews->get($attempt->id);

                return [
                    'id' => (int) $attempt->id,
                    'review' => [
                        'status' => $review?->status === TeacherRecitationReview::REVIEWED ? 'reviewed' : 'pending',
                        'has_revision' => $review?->teacher_assignment_id !== null,
                    ],
                    'teacher_assessment' => $human ? [
                        'score' => $human->tajweed_score !== null ? (int) $human->tajweed_score : null,
                        'annotation' => $human->annotation,
                        'observations' => is_array($human->observations) ? array_diff_key($human->observations, ['published_feedback' => true]) : null,
                        'source' => 'teacher',
                        'updated_at' => $human->updated_at?->toIso8601String(),
                    ] : null,
                    'accuracy_percent' => $attempt->accuracy_percent !== null && in_array($attempt->band, ['strong', 'mixed', 'weak'], true)
                        ? (int) $attempt->accuracy_percent : null,
                    'band' => $attempt->band,
                    'created_at' => $attempt->created_at?->toIso8601String(),
                    'range' => is_array($attempt->ayah_range) ? [
                        'surah_number' => (int) ($attempt->ayah_range['surah'] ?? $attempt->ayah_range['surah_number'] ?? 0) ?: null,
                        'surah_name' => $attempt->ayah_range['surah_name'] ?? QuranMetadata::name((int) ($attempt->ayah_range['surah'] ?? 0)),
                        'from' => isset($attempt->ayah_range['from']) ? (int) $attempt->ayah_range['from'] : null,
                        'to' => isset($attempt->ayah_range['to']) ? (int) $attempt->ayah_range['to'] : null,
                    ] : null,
                    'issues' => AiReciteWordIssues::fromAttempt($attempt),
                    'assessment_status' => $attempt->assessment?->status,
                    'evidence' => $this->presentAttemptEvidence($attempt),
                ];
            })->all(),
            'trend' => $scored->sortByDesc('created_at')->take(30)->sortBy('created_at')->map(fn (AiReciteAttempt $attempt) => [
                'at' => $attempt->created_at?->toIso8601String(),
                'accuracy_percent' => (int) $attempt->accuracy_percent,
                'band' => $attempt->band,
            ])->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, MemorisationWeakSpot>  $spots
     * @return Collection<int, AiReciteAttempt>
     */
    private function attemptsForWeakSpots(User $student, Collection $spots): Collection
    {
        if ($spots->isEmpty()) {
            return collect();
        }

        return AiReciteAttempt::query()
            ->where('user_id', $student->id)
            ->with('assessment:id,status,recognition_data')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    /**
     * Prefer the check that created or most recently confirmed this finding,
     * then fall back to the newest check covering the same ayah.
     *
     * @param  Collection<int, AiReciteAttempt>  $attempts
     */
    private function attemptForWeakSpot(MemorisationWeakSpot $spot, Collection $attempts): ?AiReciteAttempt
    {
        $assessmentIds = collect([$spot->last_assessment_id, $spot->source_assessment_id])
            ->filter()
            ->map(fn ($id) => (int) $id);

        $linked = $attempts->first(fn (AiReciteAttempt $attempt) => (
            $attempt->memorisation_assessment_id
            && $assessmentIds->contains((int) $attempt->memorisation_assessment_id)
        ));
        if ($linked instanceof AiReciteAttempt) {
            return $linked;
        }

        return $attempts->first(function (AiReciteAttempt $attempt) use ($spot) {
            $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
            $surah = (int) ($range['surah'] ?? $range['surah_number'] ?? 0);
            $from = (int) ($range['from'] ?? $range['start'] ?? 0);
            $to = (int) ($range['to'] ?? $range['end'] ?? $from);

            return $surah === (int) $spot->surah_number
                && $from > 0
                && (int) $spot->ayah_number >= $from
                && (int) $spot->ayah_number <= max($from, $to);
        });
    }

    /** @return array{surah: int, from: int, to: int, surah_name: string}|null */
    private function presentAssignmentRange(?TeacherAssignment $assignment): ?array
    {
        if (! $assignment) {
            return null;
        }

        $surah = (int) $assignment->surah_number;
        $from = (int) $assignment->ayah_start;
        $to = (int) ($assignment->ayah_end ?: $from);
        if ($surah < 1 || $from < 1) {
            return null;
        }

        return [
            'surah' => $surah,
            'from' => $from,
            'to' => max($from, $to),
            'surah_name' => QuranMetadata::name($surah),
        ];
    }

    /** @return array<string, mixed> */
    private function presentAttemptEvidence(AiReciteAttempt $attempt): array
    {
        $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
        $assignedRange = $this->presentAssignmentRange($attempt->assignmentRecipient?->assignment);
        $assessment = $attempt->assessment;
        $assessmentStatus = $assessment?->status;
        $transcript = $this->attemptTranscript($attempt);
        $words = TeacherRecitationWordEvidence::fromAttempt($attempt);

        return [
            'attempt_id' => (int) $attempt->id,
            'audio' => $this->audio->payload($attempt),
            'assessment_status' => $assessmentStatus,
            'state' => in_array($assessmentStatus, [MemorisationAssessment::STATUS_PENDING, MemorisationAssessment::STATUS_PROCESSING], true)
                ? 'processing'
                : 'ready',
            'transcript' => $transcript,
            'transcript_state' => $transcript !== null
                ? 'available'
                : (in_array($assessmentStatus, [MemorisationAssessment::STATUS_PENDING, MemorisationAssessment::STATUS_PROCESSING], true)
                    ? 'processing'
                    : 'not_recorded'),
            'range' => [
                'surah' => (int) ($range['surah'] ?? $range['surah_number'] ?? $assessment?->surah_number ?? 0) ?: null,
                'from' => (int) ($range['from'] ?? $range['start'] ?? $assessment?->start_ayah ?? 0) ?: null,
                'to' => (int) ($range['to'] ?? $range['end'] ?? $assessment?->end_ayah ?? 0) ?: null,
            ],
            'assigned_range' => $assignedRange,
            'words' => $words,
        ];
    }

    private function attemptTranscript(AiReciteAttempt $attempt): ?string
    {
        $recognition = is_array($attempt->assessment?->recognition_data)
            ? $attempt->assessment->recognition_data
            : [];
        $candidates = [
            data_get($recognition, 'raw.transcript'),
            data_get($recognition, 'normalised.transcript'),
            $recognition['transcript'] ?? null,
        ];
        foreach ($candidates as $candidate) {
            $value = trim((string) $candidate);
            if ($value !== '') {
                return mb_substr($value, 0, 5000);
            }
        }

        $heard = collect(is_array($attempt->word_statuses) ? $attempt->word_statuses : [])
            ->map(function ($word) {
                if (! is_array($word)) {
                    return null;
                }

                return $word['detected_token']
                    ?? $word['detected']
                    ?? $word['actual']
                    ?? $word['recognised']
                    ?? $word['recognized']
                    ?? $word['heard']
                    ?? null;
            })
            ->filter(fn ($word) => is_string($word) && trim($word) !== '')
            ->map(fn (string $word) => trim($word))
            ->values();

        return $heard->isEmpty() ? null : mb_substr($heard->implode(' '), 0, 5000);
    }

    /**
     * Retries can duplicate the same persisted check. Keep the newest row for
     * an identical session/range/score event so averages and history agree.
     */
    private function dedupeScoredAttempts(Collection $attempts): Collection
    {
        return $attempts
            ->sortByDesc('id')
            ->unique(function (AiReciteAttempt $attempt): string {
                $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
                $event = $attempt->user_session_id
                    ? 'session:'.$attempt->user_session_id
                    : ($attempt->memorisation_assessment_id
                        ? 'assessment:'.$attempt->memorisation_assessment_id
                        : ($attempt->teacher_assignment_recipient_id
                            ? 'assignment:'.$attempt->teacher_assignment_recipient_id
                            : ($attempt->session_recommendation_id
                                ? 'recommendation:'.$attempt->session_recommendation_id
                                : 'row:'.$attempt->id)));

                return implode('|', [
                    $event,
                    (string) ($range['surah'] ?? $range['surah_number'] ?? ''),
                    (string) ($range['from'] ?? ''),
                    (string) ($range['to'] ?? ''),
                    (string) ($attempt->attempt_number ?? ''),
                    (string) $attempt->accuracy_percent,
                    (string) $attempt->band,
                ]);
            })
            ->sortByDesc('created_at')
            ->values();
    }

    private function memorisationEvidenceUrl(int $surah, int $from, int $to, bool $review = false): string
    {
        return route('memorisation', array_filter([
            'surah' => $surah,
            'from' => $from,
            'to' => $to,
            'review' => $review ? 1 : null,
        ], static fn ($value) => $value !== null && $value !== ''));
    }

    private function unreadStudentMessageCount(User $teacher, User $student): int
    {
        return $this->unreadMessageSnapshot($teacher, [(int) $student->id])['count'];
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, int>
     */
    private function unreadMessageCountsByStudent(User $teacher, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $notes = TeacherNote::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('student_id', $studentIds)
            ->whereNull('read_at')
            ->where(function ($query) {
                $query->where(function ($direct) {
                    $direct->whereNull('teacher_assignment_id')
                        ->where('kind', TeacherNoteKind::StudentMessage->value);
                })->orWhere(function ($task) {
                    $task->whereNotNull('teacher_assignment_id')
                        ->where('kind', TeacherNoteKind::Note->value);
                });
            })
            ->get(['id', 'student_id']);

        $counts = [];
        foreach ($notes->unique('id') as $note) {
            $studentId = (int) $note->student_id;
            $counts[$studentId] = ($counts[$studentId] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Classifies each scored recitation for this teacher without writing review rows.
     * Awaiting: linked to this teacher's assignment, or already opened for review, and not reviewed.
     * Reviewed: this teacher has marked the check heard.
     * History: earlier AI checks that do not need this teacher, including legacy AI-only sessions.
     *
     * @param  list<int>  $studentIds
     * @return array{
     *     count: int,
     *     student_id: int|null,
     *     attempt_id: int|null,
     *     actionable: list<array<string, mixed>>,
     *     reviewed: list<array<string, mixed>>,
     *     history: list<array<string, mixed>>,
     *     reviewed_count: int,
     *     history_count: int,
     *     legacy_ai_only_unreviewed: int
     * }
     */
    private function recitationsAwaitingReview(User $teacher, array $studentIds): array
    {
        $empty = [
            'count' => 0,
            'student_id' => null,
            'attempt_id' => null,
            'actionable' => [],
            'reviewed' => [],
            'history' => [],
            'reviewed_count' => 0,
            'history_count' => 0,
            'legacy_ai_only_unreviewed' => 0,
        ];
        if ($studentIds === []) {
            return $empty;
        }

        $attempts = AiReciteAttempt::query()
            ->validScored()
            ->whereIn('user_id', $studentIds)
            ->get([
                'id',
                'user_id',
                'user_session_id',
                'memorisation_assessment_id',
                'teacher_assignment_recipient_id',
                'session_recommendation_id',
                'attempt_number',
                'ayah_range',
                'accuracy_percent',
                'band',
                'audio_path',
                'audio_expires_at',
                'created_at',
            ]);
        if ($attempts->isEmpty()) {
            return $empty;
        }

        $attemptIds = $attempts->pluck('id')->map(fn ($id) => (int) $id)->all();
        $reviewedLookup = array_fill_keys(
            TeacherRecitationReview::query()
                ->where('teacher_id', $teacher->id)
                ->where('status', TeacherRecitationReview::REVIEWED)
                ->whereIn('ai_recite_attempt_id', $attemptIds)
                ->pluck('ai_recite_attempt_id')
                ->map(fn ($id) => (int) $id)
                ->all(),
            true
        );
        $openReviewLookup = array_fill_keys(
            TeacherRecitationReview::query()
                ->where('teacher_id', $teacher->id)
                ->where('status', TeacherRecitationReview::PENDING)
                ->whereIn('ai_recite_attempt_id', $attemptIds)
                ->pluck('ai_recite_attempt_id')
                ->map(fn ($id) => (int) $id)
                ->all(),
            true
        );
        $ownRecipientRows = TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $studentIds)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->get(['id', 'completion_evidence']);
        $ownRecipients = array_fill_keys(
            $ownRecipientRows->pluck('id')->map(fn ($id) => (int) $id)->all(),
            true
        );
        $heardByRecipient = $ownRecipientRows->mapWithKeys(function (TeacherAssignmentRecipient $recipient) {
            $evidence = is_array($recipient->completion_evidence) ? $recipient->completion_evidence : [];

            return [(int) $recipient->id => (int) ($evidence['teacher_reviewed_attempt_id'] ?? 0)];
        });
        $names = User::query()->whereIn('id', $studentIds)->pluck('name', 'id');
        $latestIn = fn ($group) => $group->sortByDesc(fn (AiReciteAttempt $row) => $row->created_at?->getTimestamp() ?? 0)->first();

        $actionable = [];
        $reviewedRows = [];
        $historyRows = [];
        $legacy = 0;
        foreach ($attempts->groupBy(fn (AiReciteAttempt $attempt) => $this->scoredAttemptEventKey($attempt)) as $group) {
            /** @var AiReciteAttempt $latest */
            $latest = $latestIn($group);
            $reviewedAttempt = $latestIn($group->filter(fn (AiReciteAttempt $row) => isset($reviewedLookup[(int) $row->id])));
            $recipientId = (int) ($latest->teacher_assignment_recipient_id ?? 0);
            $linked = $recipientId > 0 && isset($ownRecipients[$recipientId]);
            $opened = $group->contains(fn (AiReciteAttempt $row) => isset($openReviewLookup[(int) $row->id]));

            if ($reviewedAttempt instanceof AiReciteAttempt) {
                $reviewedRows[] = $this->presentRecitationQueueRow($reviewedAttempt, $names, 'reviewed');

                continue;
            }
            if ($linked || $opened) {
                $heardAttemptId = $recipientId > 0 ? (int) ($heardByRecipient[$recipientId] ?? 0) : 0;
                $newerUnreviewed = $heardAttemptId > 0 && $group->contains(
                    fn (AiReciteAttempt $row) => (int) $row->id > $heardAttemptId && ! isset($reviewedLookup[(int) $row->id])
                );
                if ($heardAttemptId > 0 && ! $newerUnreviewed) {
                    $heardAttempt = $group->first(fn (AiReciteAttempt $row) => (int) $row->id === $heardAttemptId) ?? $latest;
                    $reviewedRows[] = $this->presentRecitationQueueRow($heardAttempt, $names, 'reviewed');

                    continue;
                }
                $actionable[] = $this->presentRecitationQueueRow($latest, $names, 'awaiting');

                continue;
            }

            if ($recipientId === 0) {
                $legacy++;
            }
            $historyRows[] = $this->presentRecitationQueueRow($latest, $names, 'history');
        }

        $actionable = $this->sortRecitationQueue($actionable);
        $reviewedRows = $this->sortRecitationQueue($reviewedRows);
        $historyRows = $this->sortRecitationQueue($historyRows);
        $first = $actionable[0] ?? null;

        return [
            'count' => count($actionable),
            'student_id' => $first ? (int) $first['student_id'] : null,
            'attempt_id' => $first ? (int) $first['id'] : null,
            'actionable' => $actionable,
            'reviewed' => $reviewedRows,
            'history' => $historyRows,
            'reviewed_count' => count($reviewedRows),
            'history_count' => count($historyRows),
            'legacy_ai_only_unreviewed' => $legacy,
        ];
    }

    /**
     * @param  Collection<int, string>  $names
     * @return array<string, mixed>
     */
    private function presentRecitationQueueRow(AiReciteAttempt $attempt, $names, string $status): array
    {
        $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
        $surah = (int) ($range['surah'] ?? $range['surah_number'] ?? 0);

        return [
            'id' => (int) $attempt->id,
            'student_id' => (int) $attempt->user_id,
            'student_name' => $names->get((int) $attempt->user_id),
            'accuracy_percent' => (int) $attempt->accuracy_percent,
            'band' => $attempt->band,
            'surah_number' => $surah ?: null,
            'surah_name' => $range['surah_name'] ?? QuranMetadata::name($surah),
            'ayah_start' => isset($range['from']) ? (int) $range['from'] : (isset($range['start']) ? (int) $range['start'] : null),
            'ayah_end' => isset($range['to']) ? (int) $range['to'] : (isset($range['end']) ? (int) $range['end'] : null),
            'created_at' => $attempt->created_at?->toIso8601String(),
            'created_ts' => $attempt->created_at?->getTimestamp() ?? 0,
            'review_status' => $status,
            'has_recording' => $this->audio->hasPlayableAudio($attempt),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function sortRecitationQueue(array $rows): array
    {
        usort($rows, fn (array $a, array $b) => ($b['created_ts'] ?? 0) <=> ($a['created_ts'] ?? 0));

        return array_map(function (array $row) {
            unset($row['created_ts']);

            return $row;
        }, $rows);
    }

    private function scoredAttemptEventKey(AiReciteAttempt $attempt): string
    {
        $range = is_array($attempt->ayah_range) ? $attempt->ayah_range : [];
        $surah = (string) ($range['surah'] ?? $range['surah_number'] ?? '');
        $from = (string) ($range['from'] ?? $range['start'] ?? '');
        $to = (string) ($range['to'] ?? $range['end'] ?? '');
        $recipientId = (int) ($attempt->teacher_assignment_recipient_id ?? 0);
        if ($recipientId > 0) {
            return implode('|', [
                'assignment:'.$recipientId,
                $surah,
                $from,
                $to,
                (string) $attempt->accuracy_percent,
                (string) $attempt->band,
            ]);
        }

        $event = $attempt->user_session_id
            ? 'session:'.$attempt->user_session_id
            : ($attempt->memorisation_assessment_id
                ? 'assessment:'.$attempt->memorisation_assessment_id
                : ($attempt->teacher_assignment_recipient_id
                    ? 'assignment:'.$attempt->teacher_assignment_recipient_id
                    : ($attempt->session_recommendation_id
                        ? 'recommendation:'.$attempt->session_recommendation_id
                        : 'row:'.$attempt->id)));

        return implode('|', [
            $event,
            $surah,
            $from,
            $to,
            (string) ($attempt->attempt_number ?? ''),
            (string) $attempt->accuracy_percent,
            (string) $attempt->band,
        ]);
    }

    /**
     * Unread student messages visible in a direct thread or a task thread.
     * Each note is counted once. Overdue tasks stay on the assignment status,
     * which is refreshed from the due date's end of day in the application timezone.
     *
     * @param  list<int>  $studentIds
     * @return array{count: int, student_id: int|null}
     */
    private function unreadMessageSnapshot(User $teacher, array $studentIds): array
    {
        if ($studentIds === []) {
            return ['count' => 0, 'student_id' => null];
        }

        $notes = TeacherNote::query()
            ->where('teacher_id', $teacher->id)
            ->whereIn('student_id', $studentIds)
            ->whereNull('read_at')
            ->where(function ($query) {
                $query->where(function ($direct) {
                    $direct->whereNull('teacher_assignment_id')
                        ->where('kind', TeacherNoteKind::StudentMessage->value);
                })->orWhere(function ($task) {
                    $task->whereNotNull('teacher_assignment_id')
                        ->where('kind', TeacherNoteKind::Note->value);
                });
            })
            ->orderByDesc('id')
            ->get(['id', 'student_id']);

        return [
            'count' => $notes->unique('id')->count(),
            'student_id' => $notes->first() ? (int) $notes->first()->student_id : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function tasksSection(User $teacher, User $student): array
    {
        $revision = $this->revisionSection($teacher, $student);
        $assignments = collect($revision['assignments'] ?? [])->map(function (array $recipient) use ($student) {
            $attempt = AiReciteAttempt::query()
                ->where('user_id', $student->id)
                ->where('teacher_assignment_recipient_id', $recipient['id'])
                ->with('assessment:id,status,recognition_data')
                ->latest('created_at')
                ->latest('id')
                ->first();
            $recipient['evidence'] = $attempt ? $this->presentAttemptEvidence($attempt) : null;

            return $recipient;
        })->all();

        return [
            'assignments' => $assignments,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function focusSection(User $teacher, User $student): array
    {
        $weak = $this->weakSection($student, $teacher);
        $revision = $this->revisionSection($teacher, $student);

        return [
            'items' => $weak['items'] ?? [],
            'plans' => $revision['plans'] ?? [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function revisionSection(User $teacher, User $student): array
    {
        $plans = MemorisationPracticePlan::query()
            ->where('user_id', $student->id)
            ->where('status', MemorisationPracticePlan::STATUS_ACTIVE)
            ->whereNotNull('recommended_review_at')
            ->latest('id')
            ->get()
            // A retry can create the same scheduled event more than once. Keep
            // separate dates/scopes, but collapse exact event duplicates.
            ->unique(fn (MemorisationPracticePlan $plan) => implode('|', [
                (int) $plan->surah_number,
                (int) $plan->start_ayah,
                (int) $plan->end_ayah,
                (string) ($plan->practice_scope ?: 'legacy'),
                $plan->recommended_review_at?->toIso8601String() ?: 'unscheduled',
            ]))
            ->take(20)
            ->map(function (MemorisationPracticePlan $plan) {
                return [
                    'id' => (int) $plan->id,
                    'title' => $plan->title,
                    'status' => $plan->status,
                    'surah_number' => (int) $plan->surah_number,
                    'surah_name' => QuranMetadata::name((int) $plan->surah_number),
                    'ayah_start' => (int) $plan->start_ayah,
                    'ayah_end' => (int) $plan->end_ayah,
                    'review_type' => $plan->practice_scope ?: 'legacy',
                    'recommended_review_at' => $plan->recommended_review_at?->toIso8601String(),
                    'overdue' => $plan->status === MemorisationPracticePlan::STATUS_ACTIVE
                        && $plan->recommended_review_at !== null
                        && $plan->recommended_review_at->isPast(),
                    'retest_metrics' => $plan->retest_metrics,
                    'evidence_url' => $this->memorisationEvidenceUrl((int) $plan->surah_number, (int) $plan->start_ayah, (int) $plan->end_ayah, true),
                ];
            })->all();

        $revisitSpots = MemorisationWeakSpot::query()
            ->where('user_id', $student->id)
            ->where('status', MemorisationWeakSpot::STATUS_ACTIVE)
            ->where('affected_attempt_count', '>=', 2)
            ->orderByDesc('last_identified_at')
            ->orderByDesc('id')
            ->orderByDesc('affected_attempt_count')
            ->get()
            ->unique(fn (MemorisationWeakSpot $spot) => implode(':', [
                (int) $spot->surah_number,
                (int) $spot->ayah_number,
                (string) ($spot->spot_type ?: 'unknown'),
                $spot->word_index === null ? 'ayah' : (string) $spot->word_index,
            ]))
            ->take(12)
            ->values();
        $revisitAttempts = $this->attemptsForWeakSpots($student, $revisitSpots);
        $revisit = $revisitSpots->map(fn (MemorisationWeakSpot $spot) => [
            'surah_name' => QuranMetadata::name((int) $spot->surah_number),
            'surah_number' => (int) $spot->surah_number,
            'ayah_number' => (int) $spot->ayah_number,
            'spot_type' => $spot->spot_type,
            'word_index' => $spot->word_index,
            'affected_attempt_count' => (int) $spot->affected_attempt_count,
            'last_identified_at' => $spot->last_identified_at?->toIso8601String(),
            'evidence_url' => $this->memorisationEvidenceUrl((int) $spot->surah_number, (int) $spot->ayah_number, (int) $spot->ayah_number, true),
            'evidence' => ($attempt = $this->attemptForWeakSpot($spot, $revisitAttempts))
                ? $this->presentAttemptEvidence($attempt)
                : null,
        ])->all();

        $assignments = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereHas('assignment', fn ($query) => $query->where('teacher_id', $teacher->id))
            ->with(['assignment.notes.teacher:id,name', 'latestSelfAssessment'])
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (TeacherAssignmentRecipient $recipient) => $this->assignments->presentRecipient($recipient, true, null, null, null, (int) $teacher->id))
            ->all();

        return [
            'plans' => $plans,
            'revisit' => $revisit,
            'assignments' => $assignments,
        ];
    }

    /**
     * Rows for the overview “needs attention” strip — same shape as student directory rows,
     * built from overview cache data so the client avoids a second full /students request.
     *
     * @param  list<int>  $ids
     * @param  array<int, array<string, mixed>>  $metrics
     * @param  array<int, array<string, mixed>>  $homeworkSnapshots
     * @param  array<int, mixed>  $planByStudent
     * @return list<array<string, mixed>>
     */
    private function attentionPreviewRows(
        User $teacher,
        array $ids,
        array $metrics,
        array $homeworkSnapshots,
        array $planByStudent,
        int $limit = 100,
    ): array {
        if ($ids === []) {
            return [];
        }

        $attentionIds = collect($ids)->filter(function (int $id) use ($metrics, $homeworkSnapshots) {
            $metric = $metrics[$id] ?? null;
            if (! is_array($metric)) {
                return false;
            }
            if (($metric['needs_attention'] ?? false) === true) {
                return true;
            }
            $monitoring = $homeworkSnapshots[$id] ?? null;

            return is_array($monitoring)
                && ($monitoring['attention']['needs_attention'] ?? false) === true;
        })->values();

        if ($attentionIds->isEmpty()) {
            return [];
        }

        $selected = $attentionIds->map(fn ($id) => (int) $id)->all();
        $users = User::query()->whereIn('id', $selected)->get()->keyBy('id');
        $groups = $this->sharedGroups($teacher, $selected);

        $rows = collect($selected)->map(function (int $id) use ($users, $metrics, $groups, $homeworkSnapshots, $planByStudent) {
            $user = $users->get($id);
            if ($user === null) {
                return null;
            }
            $metric = $metrics[$id];

            $row = ProfileAvatar::mergeIntoUserArray([
                'id' => $id,
                'name' => $user->name,
                'email' => $user->email,
                'groups' => $groups->get($id, collect())->map(fn (LearningGroup $group) => [
                    'id' => (int) $group->id,
                    'name' => $group->name,
                ])->values()->all(),
                'sessions' => $metric['sessions'],
                'active_days' => $metric['active_days'],
                'ayahs_practised' => $metric['ayahs_practised'],
                'memorised_ayahs' => $metric['memorised_ayahs'],
                'learning_ayahs' => $metric['learning_ayahs'],
                'last_activity_at' => $metric['last_activity_at'],
                'ai_success_rate' => $metric['ai_success_rate'],
                'ai_attempts' => $metric['ai_attempts'],
                'weak_count' => $metric['weak_count'],
                'recurring_weak' => $metric['recurring_weak'],
                'weak_example' => $metric['weak_example'],
                'revision_overdue' => $metric['revision_overdue'],
                'revision_upcoming' => $metric['revision_upcoming'],
                'assignments' => $metric['assignments'],
                'needs_attention' => $metric['needs_attention'],
                'repeated_absence' => $metric['repeated_absence'],
                'active_7' => (bool) ($metric['active_7'] ?? false),
                'attention_awaiting_recipient_id' => $metric['attention_awaiting_recipient_id'] ?? null,
                'attention_awaiting_attempt_id' => $metric['attention_awaiting_attempt_id'] ?? null,
                'attention_overdue_recipient_id' => $metric['attention_overdue_recipient_id'] ?? null,
                'recommendation' => $metric['recommendation'],
            ], $user);

            $row['monitoring'] = $homeworkSnapshots[$id] ?? null;
            if (($row['monitoring']['attention']['needs_attention'] ?? false) === true) {
                $row['needs_attention'] = true;
            }
            $plan = $planByStudent[$id] ?? null;
            $row['learning_status'] = $this->classPerformance->learningStatus(
                $metric,
                is_array($row['recommendation'] ?? null) ? $row['recommendation'] : [],
                $plan,
            );
            $row['revision_consistency'] = $this->classPerformance->revisionConsistency($row['monitoring']);
            $row['last_teacher_assessment'] = $metric['last_teacher_assessment'] ?? null;
            $row['wording_trend'] = $metric['wording_trend'] ?? null;

            return $row;
        })->filter()->values();

        return $rows
            ->sortBy(fn (array $row) => [
                -((int) ($row['assignments']['overdue'] ?? 0)),
                -((int) ($row['assignments']['awaiting_confirmation'] ?? 0)),
                -((int) $row['revision_overdue']),
                $row['ai_success_rate'] === null ? 100 : $row['ai_success_rate'],
                -((int) $row['recurring_weak']),
                $row['last_activity_at'] ?? '',
            ])
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * Organisation discovery for teachers plus learners this teacher may already access.
     *
     * @param  list<int>  $authorizedStudentIds
     * @return array<string, mixed>
     */
    private function organisationRoster(User $teacher, array $authorizedStudentIds): array
    {
        $teacher->loadMissing('organisation');
        $organisation = $teacher->organisation;

        if ($organisation === null) {
            return [
                'organisation' => null,
                'teachers' => [],
                'students' => [],
            ];
        }

        $teacherRows = OrganisationMembership::query()
            ->with('user:id,name,email,account_role')
            ->where('organisation_id', $organisation->id)
            ->where('membership_role', MembershipRole::Teacher->value)
            ->where('status', MembershipStatus::Approved->value)
            ->orderBy('id')
            ->get();

        $teachers = $teacherRows
            ->map(function (OrganisationMembership $row) use ($teacher) {
                $user = $row->user;
                if (! $user instanceof User) {
                    return null;
                }

                return [
                    'id' => (int) $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_you' => (int) $user->id === (int) $teacher->id,
                    'is_institution_admin' => (bool) $row->is_institution_admin,
                ];
            })
            ->filter()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();

        $students = [];
        if ($authorizedStudentIds !== []) {
            $students = User::query()
                ->whereIn('id', $authorizedStudentIds)
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $user) => [
                    'id' => (int) $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ])
                ->values()
                ->all();
        }

        return [
            'organisation' => [
                'id' => (int) $organisation->id,
                'name' => $organisation->name,
                'type' => $organisation->type instanceof OrganisationType
                    ? $organisation->type->value
                    : (string) $organisation->type,
            ],
            'teachers' => $teachers,
            'students' => $students,
        ];
    }

    private function teacherProfile(User $teacher): array
    {
        $teacher->loadMissing('organisation');
        $institutionAdmin = false;
        if ($teacher->organisation !== null) {
            $institutionAdmin = OrganisationMembership::query()
                ->where('user_id', $teacher->id)
                ->where('organisation_id', $teacher->organisation->id)
                ->where('membership_role', MembershipRole::Teacher->value)
                ->where('status', MembershipStatus::Approved->value)
                ->where('is_institution_admin', true)
                ->exists();
        }

        return ProfileAvatar::mergeIntoUserArray([
            'id' => (int) $teacher->id,
            'name' => $teacher->name,
            'email' => $teacher->email,
            'viewer_timezone' => $this->practicePreferences->timezone($teacher),
            'is_institution_admin' => $institutionAdmin,
            'organisation' => $teacher->organisation ? [
                'id' => (int) $teacher->organisation->id,
                'name' => $teacher->organisation->name,
                'type' => $teacher->organisation->type instanceof OrganisationType
                    ? $teacher->organisation->type->value
                    : (string) $teacher->organisation->type,
                'profile_summary' => $teacher->organisation->profile_summary,
            ] : null,
            'practice_url' => route('dashboard'),
            'profile_url' => route('profile.show'),
        ], $teacher);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function surahCatalog(): array
    {
        $surahs = [];
        for ($number = 1; $number <= 114; $number++) {
            $surahs[] = [
                'number' => $number,
                'name' => QuranMetadata::name($number),
                'ayah_count' => QuranMetadata::ayahCount($number),
            ];
        }

        return $surahs;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<int, array<string, mixed>>  $snapshots
     * @return list<array<string, mixed>>
     */
    private function withMonitoring(array $rows, array $snapshots): array
    {
        return array_map(function (array $row) use ($snapshots) {
            $row['monitoring'] = $snapshots[(int) ($row['id'] ?? 0)] ?? null;
            if (($row['monitoring']['attention']['needs_attention'] ?? false) === true) {
                $row['needs_attention'] = true;
            }

            return $row;
        }, $rows);
    }

    private function presentGroup(User $teacher, LearningGroup $group, bool $teaches, Collection $authorized, bool $withPerformance = false, string $period = 'week'): array
    {
        $memberships = $teaches
            ? GroupMembership::query()->where('learning_group_id', $group->id)->with('user:id,name,account_role')->get()
            : collect();

        $requests = $memberships
            ->filter(fn (GroupMembership $membership) => $membership->membership_role === MembershipRole::Student && $membership->status === MembershipStatus::Pending)
            ->map(fn (GroupMembership $membership) => $this->presentMembership($membership))
            ->values()
            ->all();

        $students = $memberships
            ->filter(fn (GroupMembership $membership) => $membership->membership_role === MembershipRole::Student && $membership->status === MembershipStatus::Approved)
            ->map(fn (GroupMembership $membership) => $this->presentMembership($membership))
            ->values()
            ->all();

        $visibleIds = collect($students)
            ->filter(fn (array $row) => $row['sharing'])
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->intersect($authorized)
            ->values()
            ->all();

        $payload = [
            'id' => (int) $group->id,
            'name' => $group->name,
            'teaches' => $teaches,
            'pending_requests' => $teaches ? count($requests) : GroupMembership::query()
                ->where('learning_group_id', $group->id)
                ->where('membership_role', MembershipRole::Student->value)
                ->where('status', MembershipStatus::Pending->value)
                ->count(),
            'authorised_students' => count($visibleIds),
            'requests' => $teaches ? $requests : [],
            'students' => $teaches ? $students : [],
        ];

        if ($withPerformance) {
            $this->assignments->refreshStatuses($teacher, $visibleIds);
            $metrics = $this->metricsFor($teacher, $visibleIds);
            $rates = collect($metrics)->pluck('ai_success_rate')->filter(fn ($rate) => $rate !== null);
            $period = $period === 'month' ? 'month' : 'week';
            $snapshots = $this->homework->forStudents(
                $visibleIds,
                (int) $teacher->id,
                $period,
                $this->practicePreferences->timezone($teacher),
            );
            $payload['students'] = collect($payload['students'])->map(function (array $student) use ($snapshots) {
                $student['monitoring'] = $snapshots[(int) ($student['user_id'] ?? 0)] ?? null;

                return $student;
            })->all();
            $payload['monitoring'] = $this->homework->rollup($snapshots);
            $payload['performance'] = [
                'students' => count($visibleIds),
                'ai_success_rate' => $rates->isEmpty() ? null : round((float) $rates->avg(), 1),
                'needs_attention' => collect($metrics)->filter(fn (array $row) => $row['needs_attention'])->keys()
                    ->merge(collect($snapshots)->filter(
                        fn (array $row) => ($row['attention']['needs_attention'] ?? false) === true
                    )->keys())
                    ->unique()
                    ->count(),
                'sessions' => collect($metrics)->sum('sessions'),
                'overdue_revisions' => collect($metrics)->sum('revision_overdue'),
            ];
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function presentMembership(GroupMembership $membership): array
    {
        $sharing = $membership->analytics_consent_status === AnalyticsConsentStatus::Granted
            && $membership->analytics_consent_version === GroupMembership::ANALYTICS_CONSENT_VERSION
            && (int) $membership->analytics_consent_user_id === (int) $membership->user_id;

        return [
            'id' => (int) $membership->id,
            'user_id' => (int) $membership->user_id,
            'name' => $membership->user?->name,
            'status' => $membership->status instanceof MembershipStatus ? $membership->status->value : (string) $membership->status,
            'sharing' => $sharing,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function studentGroups(User $student): array
    {
        if ($student->organisation_id === null) {
            return [];
        }

        $groups = LearningGroup::query()
            ->where('organisation_id', $student->organisation_id)
            ->orderBy('name')
            ->get();
        $memberships = GroupMembership::query()
            ->where('user_id', $student->id)
            ->whereIn('learning_group_id', $groups->pluck('id'))
            ->get()
            ->keyBy('learning_group_id');

        return $groups->map(function (LearningGroup $group) use ($memberships) {
            $membership = $memberships->get($group->id);
            $sharing = $membership
                && $membership->analytics_consent_status === AnalyticsConsentStatus::Granted
                && $membership->analytics_consent_version === GroupMembership::ANALYTICS_CONSENT_VERSION
                && (int) $membership->analytics_consent_user_id === (int) $membership->user_id;

            return [
                'id' => (int) $group->id,
                'name' => $group->name,
                'membership_id' => $membership ? (int) $membership->id : null,
                'status' => $membership ? ($membership->status instanceof MembershipStatus ? $membership->status->value : (string) $membership->status) : null,
                'sharing' => (bool) $sharing,
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private function sortLearnerAssignments(array $a, array $b): int
    {
        $rank = fn (string $status): int => match ($status) {
            AssignmentStatus::Overdue->value => 0,
            AssignmentStatus::Pending->value => 1,
            AssignmentStatus::InProgress->value => 2,
            AssignmentStatus::AwaitingConfirmation->value => 2,
            AssignmentStatus::Completed->value => 4,
            AssignmentStatus::Cancelled->value => 5,
            default => 4,
        };

        $statusCompare = $rank((string) ($a['status'] ?? '')) <=> $rank((string) ($b['status'] ?? ''));
        if ($statusCompare !== 0) {
            return $statusCompare;
        }

        $dueA = isset($a['assignment']['due_at']) ? Carbon::parse($a['assignment']['due_at']) : null;
        $dueB = isset($b['assignment']['due_at']) ? Carbon::parse($b['assignment']['due_at']) : null;
        if ($dueA !== null || $dueB !== null) {
            if ($dueA === null) {
                return 1;
            }
            if ($dueB === null) {
                return -1;
            }
            $dueCompare = $dueA->getTimestamp() <=> $dueB->getTimestamp();
            if ($dueCompare !== 0) {
                return $dueCompare;
            }
        }

        $updatedA = isset($a['updated_at']) ? Carbon::parse($a['updated_at']) : null;
        $updatedB = isset($b['updated_at']) ? Carbon::parse($b['updated_at']) : null;
        if ($updatedA !== null && $updatedB !== null) {
            return $updatedB->getTimestamp() <=> $updatedA->getTimestamp();
        }

        return ((int) ($b['id'] ?? 0)) <=> ((int) ($a['id'] ?? 0));
    }

    private function assertAuthorised(User $teacher, User $student): void
    {
        if (! $this->access->allows($teacher, $student)) {
            abort(404);
        }
    }

    private function assertHistoricallyVisible(User $teacher, User $student): void
    {
        if (! $this->access->allowsHistorical($teacher, $student)) {
            abort(404);
        }
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Collection<int, LearningGroup>>
     */
    private function sharedArchivedGroups(User $teacher, array $ids): Collection
    {
        $groupIds = $this->access->teacherGroupIds($teacher);
        if ($ids === [] || $groupIds->isEmpty()) {
            return collect();
        }

        return GroupMembership::query()
            ->whereIn('user_id', $ids)
            ->whereIn('learning_group_id', $groupIds)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Revoked->value)
            ->whereNotNull('archived_at')
            ->with('learningGroup:id,name')
            ->get()
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->map(fn (GroupMembership $membership) => $membership->learningGroup)->filter()->unique('id')->values());
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Carbon>
     */
    private function archivedAtByStudent(User $teacher, array $ids): Collection
    {
        $groupIds = $this->access->teacherGroupIds($teacher);
        if ($ids === [] || $groupIds->isEmpty()) {
            return collect();
        }

        return GroupMembership::query()
            ->whereIn('user_id', $ids)
            ->whereIn('learning_group_id', $groupIds)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Revoked->value)
            ->whereNotNull('archived_at')
            ->get(['user_id', 'archived_at'])
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows->max('archived_at'));
    }

    private function foldTeacherStudentSearchText(string $text): string
    {
        if ($text === '') {
            return '';
        }
        if (preg_match('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}]/u', $text) !== 1) {
            return mb_strtolower($text);
        }

        return preg_replace_callback(
            '/[^\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}]+/u',
            static fn (array $match) => mb_strtolower($match[0]),
            $text,
        ) ?? $text;
    }
}
