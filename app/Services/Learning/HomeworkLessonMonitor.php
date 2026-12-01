<?php

namespace App\Services\Learning;

use App\Enums\AssignmentStatus;
use App\Enums\LearningPlanItemStatus;
use App\Enums\LearningPlanStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\TeacherNoteKind;
use App\Models\AiReciteAttempt;
use App\Models\GroupMembership;
use App\Models\LearningPlanItem;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAttendanceRecord;
use App\Models\TeacherLesson;
use App\Models\TeacherNote;
use App\Models\TeacherRecitationAssessment;
use App\Services\Teacher\TeacherAttendanceService;
use App\Support\AssignmentDisplayStatus;
use App\Support\HomeworkTrack;
use App\Support\QuranMetadata;
use App\Support\RecitationAlignmentStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Derived homework and lesson snapshot from assignments, attendance, lessons,
 * valid recitation checks and published feedback.
 *
 * Counts of records we looked up may be zero. Rates stay null when the
 * denominator is missing. Session duration is never read.
 */
final class HomeworkLessonMonitor
{
    public function __construct(private readonly TeacherAttendanceService $attendance) {}

    /**
     * @return array{period: string, timezone: string, from: Carbon, to: Carbon, local_today: string}
     */
    public function window(string $period, string $timezone, ?Carbon $now = null): array
    {
        $timezone = $this->timezone($timezone);
        $localNow = ($now ?? now())->copy()->timezone($timezone);
        $period = $period === 'month' ? 'month' : 'week';
        if ($period === 'month') {
            $start = $localNow->copy()->startOfMonth();
            $end = $localNow->copy()->endOfMonth();
        } else {
            $start = $localNow->copy()->startOfWeek(Carbon::MONDAY);
            $end = $localNow->copy()->endOfWeek(Carbon::SUNDAY);
        }

        return [
            'period' => $period,
            'timezone' => $timezone,
            'from' => $start->copy()->timezone((string) config('app.timezone', 'UTC')),
            'to' => $end->copy()->timezone((string) config('app.timezone', 'UTC')),
            'local_today' => $localNow->toDateString(),
        ];
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, array<string, mixed>>
     */
    public function forStudents(array $studentIds, ?int $teacherId, string $period, string $timezone): array
    {
        $window = $this->window($period, $timezone);

        return $this->forStudentsInWindow(
            $studentIds,
            $teacherId,
            $window['from'],
            $window['to'],
            $window['timezone'],
            $window['period'],
            $window['local_today'],
        );
    }

    /**
     * @param  list<int>  $studentIds
     * @return array<int, array<string, mixed>>
     */
    public function forStudentsInWindow(
        array $studentIds,
        ?int $teacherId,
        Carbon $from,
        Carbon $to,
        string $timezone,
        string $period,
        ?string $localToday = null,
    ): array {
        $ids = collect($studentIds)->map(fn ($id) => (int) $id)->filter(fn (int $id) => $id > 0)->unique()->values()->all();
        $timezone = $this->timezone($timezone);
        $localToday ??= now()->timezone($timezone)->toDateString();
        $fromDate = $from->copy()->timezone($timezone)->toDateString();
        $toDate = $to->copy()->timezone($timezone)->toDateString();
        $snapshots = [];
        foreach ($ids as $id) {
            $snapshots[$id] = $this->blank($period, $timezone, $from, $to);
        }
        if ($ids === []) {
            return $snapshots;
        }

        $recipients = TeacherAssignmentRecipient::query()
            ->whereIn('student_id', $ids)
            ->when($teacherId, function ($query) use ($teacherId) {
                $query->whereHas('assignment', fn ($assignment) => $assignment->where('teacher_id', $teacherId));
            })
            ->with('assignment:id,teacher_id,activity,hifz_category,due_at,surah_number,ayah_start,ayah_end,learning_group_id,created_at')
            ->get();

        $attempts = AiReciteAttempt::query()
            ->whereIn('user_id', $ids)
            ->whereBetween('created_at', [$from, $to])
            ->get([
                'id', 'user_id', 'user_session_id', 'memorisation_assessment_id', 'teacher_assignment_recipient_id',
                'session_recommendation_id', 'attempt_number', 'ayah_range', 'accuracy_percent', 'band', 'word_statuses', 'created_at',
            ]);
        $rawAttemptCounts = $attempts->countBy(fn (AiReciteAttempt $attempt) => (int) $attempt->user_id);
        $usable = $this->dedupe($attempts->filter(fn (AiReciteAttempt $attempt) => $this->isUsableAttempt($attempt)));
        $usableByUser = $usable->groupBy(fn (AiReciteAttempt $attempt) => (int) $attempt->user_id);
        $usableRecipientIds = $usable
            ->pluck('teacher_assignment_recipient_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->flip();

        $assessments = TeacherRecitationAssessment::query()
            ->whereIn('student_id', $ids)
            ->when($teacherId, fn ($query) => $query->where('teacher_id', $teacherId))
            ->whereBetween('updated_at', [$from, $to])
            ->get(['id', 'student_id']);
        $assessmentCounts = $assessments->countBy(fn (TeacherRecitationAssessment $row) => (int) $row->student_id);

        $notes = TeacherNote::query()
            ->whereIn('student_id', $ids)
            ->where('kind', TeacherNoteKind::Feedback->value)
            ->whereNull('parent_user_id')
            ->when($teacherId, fn ($query) => $query->where('teacher_id', $teacherId))
            ->whereBetween('created_at', [$from, $to])
            ->get(['id', 'student_id']);
        $noteCounts = $notes->countBy(fn (TeacherNote $note) => (int) $note->student_id);

        $attendanceRows = TeacherAttendanceRecord::query()
            ->whereIn('student_id', $ids)
            ->when($teacherId, fn ($query) => $query->where('teacher_id', $teacherId))
            ->whereBetween('attendance_date', [$fromDate, $toDate])
            ->orderBy('attendance_date')
            ->get();
        $attendanceByStudent = $attendanceRows->groupBy(fn (TeacherAttendanceRecord $row) => (int) $row->student_id);

        $memberships = GroupMembership::query()
            ->whereIn('user_id', $ids)
            ->where('membership_role', MembershipRole::Student->value)
            ->where('status', MembershipStatus::Approved->value)
            ->get(['user_id', 'learning_group_id']);
        $groupsByStudent = $memberships->groupBy(fn (GroupMembership $row) => (int) $row->user_id);
        $groupIds = $memberships->pluck('learning_group_id')->map(fn ($id) => (int) $id)->unique()->values();
        $lessonEnd = Carbon::parse($localToday, $timezone)->addDays(14)->toDateString();
        $lessons = $groupIds->isEmpty()
            ? collect()
            : TeacherLesson::query()
                ->whereIn('learning_group_id', $groupIds->all())
                ->when($teacherId, fn ($query) => $query->where('teacher_id', $teacherId))
                ->whereDate('lesson_date', '>=', $localToday)
                ->whereDate('lesson_date', '<=', $lessonEnd)
                ->orderBy('lesson_date')
                ->get();
        $lessonsByGroup = $lessons->groupBy(fn (TeacherLesson $lesson) => (int) $lesson->learning_group_id);
        $planItems = LearningPlanItem::query()
            ->whereHas('plan', function ($query) use ($ids, $teacherId) {
                $query->where('status', LearningPlanStatus::Active->value)
                    ->whereIn('student_id', $ids)
                    ->when($teacherId, fn ($plan) => $plan->where('teacher_id', $teacherId));
            })
            ->where('item_status', LearningPlanItemStatus::Planned->value)
            ->whereNull('teacher_assignment_id')
            ->with('plan:id,student_id,status')
            ->get(['id', 'learning_plan_id', 'activity', 'hifz_category', 'surah_number', 'ayah_start', 'ayah_end', 'due_on', 'item_status', 'teacher_assignment_id']);
        $planItemsByStudent = $planItems->groupBy(fn (LearningPlanItem $item) => (int) ($item->plan?->student_id ?? 0));

        foreach ($ids as $id) {
            $snapshots[$id] = $this->presentStudent(
                $id,
                $snapshots[$id],
                $recipients->filter(fn (TeacherAssignmentRecipient $row) => (int) $row->student_id === $id)->values(),
                $usableByUser->get($id, collect()),
                $usableRecipientIds,
                (int) ($rawAttemptCounts[$id] ?? 0),
                (int) ($assessmentCounts[$id] ?? 0),
                (int) ($noteCounts[$id] ?? 0),
                $attendanceByStudent->get($id, collect()),
                $groupsByStudent->get($id, collect()),
                $lessonsByGroup,
                $planItemsByStudent->get($id, collect()),
                $from,
                $to,
                $timezone,
            );
        }

        return $snapshots;
    }

    /**
     * @param  array<int, array<string, mixed>>  $snapshots
     * @return array<string, mixed>
     */
    public function rollup(array $snapshots): array
    {
        $assigned = 0;
        $completed = 0;
        $outstanding = 0;
        $overdue = 0;
        $attention = 0;
        $attendanceRates = [];
        $revisionRates = [];
        foreach ($snapshots as $row) {
            $assigned += (int) ($row['tasks']['assigned'] ?? 0);
            $completed += (int) ($row['tasks']['completed'] ?? 0);
            $outstanding += (int) ($row['tasks']['outstanding'] ?? 0);
            $overdue += (int) ($row['tasks']['overdue'] ?? 0);
            if (($row['attention']['needs_attention'] ?? false) === true) {
                $attention++;
            }
            if (is_numeric($row['attendance']['rate'] ?? null)) {
                $attendanceRates[] = (float) $row['attendance']['rate'];
            }
            if (is_numeric($row['revision_consistency'] ?? null)) {
                $revisionRates[] = (float) $row['revision_consistency'];
            }
        }

        $first = $snapshots === [] ? null : reset($snapshots);

        return [
            'students' => count($snapshots),
            'period' => $first['period'] ?? 'week',
            'assigned' => $assigned,
            'completed' => $completed,
            'outstanding' => $outstanding,
            'overdue' => $overdue,
            'completion_rate' => $assigned > 0 ? round(($completed / $assigned) * 100, 1) : null,
            'needs_attention' => $attention,
            'attendance_rate' => $attendanceRates === [] ? null : round(array_sum($attendanceRates) / count($attendanceRates), 1),
            'revision_consistency' => $revisionRates === [] ? null : round(array_sum($revisionRates) / count($revisionRates), 1),
        ];
    }

    /**
     * Parents can read shared records and acknowledge supervised practice.
     * They cannot certify mastery or submit work as the student.
     *
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>|null
     */
    public function redactForGuardian(array $snapshot, bool $assignments, bool $attendance, bool $progress, bool $messages): ?array
    {
        if (! isset($snapshot['rules']) || (! $assignments && ! $attendance && ! $progress && ! $messages)) {
            return null;
        }

        $snapshot['rules']['parent_can_certify'] = false;
        $snapshot['actions'] = [
            'view_homework' => $assignments,
            'acknowledge_practice' => $assignments,
            'certify_mastery' => false,
            'submit_for_student' => false,
        ];

        if (! $assignments) {
            $snapshot['tasks'] = null;
            $snapshot['categories'] = null;
            $snapshot['evidence'] = null;
            $snapshot['latest_submission'] = null;
            $snapshot['upcoming_lessons'] = [];
            $snapshot['revision_consistency'] = null;
        }
        if (! $attendance) {
            $snapshot['attendance'] = null;
        }
        if (! $progress) {
            $snapshot['valid_practice_sessions'] = null;
            $snapshot['wording_percent'] = null;
        }
        if (! $messages) {
            $snapshot['published_feedback'] = null;
        }

        $snapshot['attention']['reasons'] = array_values(array_filter(
            $snapshot['attention']['reasons'] ?? [],
            function (array $reason) use ($assignments, $attendance, $progress): bool {
                return match ($reason['code'] ?? '') {
                    'overdue_homework', 'awaiting_review', 'revision_inconsistent' => $assignments,
                    'repeated_absence' => $attendance,
                    'low_wording' => $progress,
                    default => false,
                };
            }
        ));
        $snapshot['attention']['needs_attention'] = $snapshot['attention']['reasons'] !== [];
        $snapshot['plain'] = $this->plain($snapshot);

        return $snapshot;
    }

    /**
     * @param  Collection<int, TeacherAssignmentRecipient>  $recipients
     * @param  Collection<int, AiReciteAttempt>  $usableAttempts
     * @param  Collection<int, int>  $usableRecipientIds
     * @param  Collection<int, TeacherAttendanceRecord>  $attendanceRows
     * @param  Collection<int, GroupMembership>  $memberships
     * @param  Collection<int, Collection<int, TeacherLesson>>  $lessonsByGroup
     * @param  Collection<int, LearningPlanItem>  $planItems
     * @return array<string, mixed>
     */
    private function presentStudent(
        int $studentId,
        array $snapshot,
        Collection $recipients,
        Collection $usableAttempts,
        Collection $usableRecipientIds,
        int $rawAttempts,
        int $teacherAssessments,
        int $publishedFeedback,
        Collection $attendanceRows,
        Collection $memberships,
        Collection $lessonsByGroup,
        Collection $planItems,
        Carbon $from,
        Carbon $to,
        string $timezone,
    ): array {
        $tracks = $snapshot['categories'];
        $assigned = 0;
        $completed = 0;
        $outstanding = 0;
        $overdue = 0;
        $carried = 0;
        $overdueRecipient = null;
        $awaiting = 0;
        $selfReported = 0;
        $aiWording = 0;
        $teacherVerified = 0;
        $revisionDue = 0;
        $revisionDone = 0;
        $latest = null;

        foreach ($recipients as $recipient) {
            $assignment = $recipient->assignment;
            if (! $assignment instanceof TeacherAssignment) {
                continue;
            }
            $display = AssignmentDisplayStatus::resolve($recipient, $this->reviewState($recipient), $assignment, $timezone);
            if (in_array($display, ['cancelled', 'reassigned'], true)) {
                continue;
            }
            $track = HomeworkTrack::resolve($assignment->activity, $assignment->hifz_category);
            $done = $display === 'completed';
            $open = ! $done;
            $dateOverdue = $this->isOverdue($assignment, $open, $timezone);
            $inWindow = $this->inWindow($assignment, $recipient, $from, $to);
            $evidence = $this->evidenceKind($recipient, $display, $usableRecipientIds);

            $stamp = $recipient->student_completed_at ?? $recipient->completed_at;
            if ($stamp !== null && ($latest === null || $stamp->gt($latest['at']))) {
                $latest = [
                    'at' => $stamp,
                    'recipient_id' => (int) $recipient->id,
                    'display_status' => $display,
                    'evidence' => $evidence,
                    'track' => $track,
                    'label' => $this->passageLabel($assignment),
                ];
            }

            if (! $inWindow) {
                if ($open && $dateOverdue) {
                    $carried++;
                    $overdueRecipient = (int) $recipient->id;
                }

                continue;
            }

            $assigned++;
            if ($track !== null) {
                $tracks[$track]['assigned']++;
            }
            if ($done) {
                $completed++;
                $teacherVerified++;
                if ($track !== null) {
                    $tracks[$track]['completed']++;
                }
            } else {
                $outstanding++;
                if ($track !== null) {
                    $tracks[$track]['outstanding']++;
                }
                if ($dateOverdue || $display === 'overdue') {
                    $overdue++;
                    $overdueRecipient = (int) $recipient->id;
                    if ($track !== null) {
                        $tracks[$track]['overdue']++;
                    }
                }
                if ($display === 'awaiting_confirmation') {
                    $awaiting++;
                }
                if ($evidence === 'self_reported') {
                    $selfReported++;
                } elseif ($evidence === 'ai_wording') {
                    $aiWording++;
                }
            }

            if (HomeworkTrack::isRevision($assignment->activity, $track) && $assignment->due_at !== null) {
                $revisionDue++;
                if ($done) {
                    $revisionDone++;
                }
            }
        }

        $scores = $usableAttempts
            ->map(fn (AiReciteAttempt $attempt) => (int) $attempt->accuracy_percent)
            ->values();
        $attendance = $this->attendanceSnapshot($attendanceRows);
        $lessons = $this->upcomingLessons($studentId, $memberships, $lessonsByGroup, $recipients, $planItems, $timezone);

        $snapshot['categories'] = $tracks;
        $snapshot['tasks'] = [
            'assigned' => $assigned,
            'completed' => $completed,
            'outstanding' => $outstanding,
            'overdue' => $overdue,
            'overdue_recipient_id' => $overdueRecipient,
            'carried_overdue' => $carried,
            'awaiting_review' => $awaiting,
            'completion_rate' => $assigned > 0 ? round(($completed / $assigned) * 100, 1) : null,
        ];
        $snapshot['evidence'] = [
            'self_reported' => $selfReported,
            'ai_wording' => $aiWording,
            'teacher_verified' => $teacherVerified,
            'teacher_assessments' => $teacherAssessments,
        ];
        $snapshot['attendance'] = $attendance;
        $snapshot['revision_consistency'] = $revisionDue > 0 ? round(($revisionDone / $revisionDue) * 100, 1) : null;
        $snapshot['valid_practice_sessions'] = $rawAttempts > 0 ? $usableAttempts->count() : null;
        $snapshot['wording_percent'] = $scores->isEmpty() ? null : round((float) $scores->avg(), 1);
        $snapshot['latest_submission'] = $latest === null ? null : [
            'recipient_id' => $latest['recipient_id'],
            'at' => $latest['at']->toIso8601String(),
            'display_status' => $latest['display_status'],
            'evidence' => $latest['evidence'],
            'track' => $latest['track'],
            'label' => $latest['label'],
        ];
        $snapshot['upcoming_lessons'] = $lessons;
        $snapshot['published_feedback'] = $publishedFeedback;
        $snapshot['attention'] = $this->attention($snapshot, $attendanceRows);
        $snapshot['plain'] = $this->plain($snapshot);

        return $snapshot;
    }

    /**
     * @param  Collection<int, TeacherAttendanceRecord>  $rows
     * @return array<string, mixed>
     */
    private function attendanceSnapshot(Collection $rows): array
    {
        if ($rows->isEmpty()) {
            return [
                'marked' => null,
                'present' => null,
                'absent' => null,
                'late' => null,
                'excused' => null,
                'rate' => null,
                'latest_status' => null,
            ];
        }

        $counts = $this->attendance->presentCounts(
            $rows->countBy(fn (TeacherAttendanceRecord $row) => (string) $row->status)->all()
        );
        $latest = $rows->sortBy(fn (TeacherAttendanceRecord $row) => $row->attendance_date?->toDateString().':'.$row->id)->last();

        return [
            'marked' => (int) $counts['total'],
            'present' => (int) $counts['present'],
            'absent' => (int) $counts['absent'],
            'late' => (int) $counts['late'],
            'excused' => (int) $counts['excused'],
            'rate' => $counts['rate_percent'],
            'latest_status' => $latest?->status,
        ];
    }

    /**
     * @param  Collection<int, GroupMembership>  $memberships
     * @param  Collection<int, Collection<int, TeacherLesson>>  $lessonsByGroup
     * @param  Collection<int, TeacherAssignmentRecipient>  $recipients
     * @param  Collection<int, LearningPlanItem>  $planItems
     * @return list<array<string, mixed>>
     */
    private function upcomingLessons(int $studentId, Collection $memberships, Collection $lessonsByGroup, Collection $recipients, Collection $planItems, string $timezone): array
    {
        $rows = [];
        foreach ($memberships as $membership) {
            $groupLessons = $lessonsByGroup->get((int) $membership->learning_group_id, collect());
            foreach ($groupLessons as $lesson) {
                $rows[] = $lesson;
            }
        }
        $rows = collect($rows)
            ->unique(fn (TeacherLesson $lesson) => (int) $lesson->id)
            ->sortBy(fn (TeacherLesson $lesson) => $lesson->lesson_date?->toDateString())
            ->take(3)
            ->values();

        return $rows->map(function (TeacherLesson $lesson) use ($recipients, $planItems, $timezone) {
            $date = $lesson->lesson_date?->toDateString();
            $preparation = [];
            foreach ($recipients as $recipient) {
                $assignment = $recipient->assignment;
                if (! $assignment instanceof TeacherAssignment || $assignment->due_at === null || $date === null) {
                    continue;
                }
                $display = AssignmentDisplayStatus::resolve($recipient, $this->reviewState($recipient), $assignment, $timezone);
                if (in_array($display, ['completed', 'cancelled', 'reassigned'], true)) {
                    continue;
                }
                $dueDate = $assignment->due_at->copy()->timezone($timezone)->toDateString();
                if ($dueDate > $date) {
                    continue;
                }
                $preparation[] = [
                    'recipient_id' => (int) $recipient->id,
                    'plan_item_id' => null,
                    'label' => $this->passageLabel($assignment),
                    'display_status' => $display,
                    'track' => HomeworkTrack::resolve($assignment->activity, $assignment->hifz_category),
                    'source' => 'assignment',
                    'requires_teacher_approval' => false,
                ];
                if (count($preparation) >= 5) {
                    break;
                }
            }
            foreach ($planItems as $item) {
                if (count($preparation) >= 5 || $date === null || $item->due_on === null) {
                    continue;
                }
                if ($item->due_on->toDateString() > $date) {
                    continue;
                }
                $preparation[] = [
                    'recipient_id' => null,
                    'plan_item_id' => (int) $item->id,
                    'label' => $this->planLabel($item),
                    'display_status' => 'planned',
                    'track' => HomeworkTrack::resolve($item->activity, $item->hifz_category),
                    'source' => 'learning_plan',
                    'requires_teacher_approval' => true,
                ];
            }

            return [
                'id' => (int) $lesson->id,
                'date' => $date,
                'title' => trim((string) ($lesson->title ?? '')) ?: null,
                'group_id' => (int) $lesson->learning_group_id,
                'preparation' => $preparation,
            ];
        })->all();
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  Collection<int, TeacherAttendanceRecord>  $attendanceRows
     * @return array{needs_attention: bool, requires_teacher_approval: bool, changes_learning_plan: bool, reasons: list<array<string, mixed>>}
     */
    private function attention(array $snapshot, Collection $attendanceRows): array
    {
        $rules = config('mutqin.homework_monitoring.attention', []);
        $reasons = [];
        $overdue = (int) ($snapshot['tasks']['overdue'] ?? 0) + (int) ($snapshot['tasks']['carried_overdue'] ?? 0);
        if (($rules['overdue_homework'] ?? true) && $overdue > 0) {
            $reasons[] = ['code' => 'overdue_homework', 'count' => $overdue];
        }
        $awaiting = (int) ($snapshot['tasks']['awaiting_review'] ?? 0);
        if (($rules['awaiting_review'] ?? true) && $awaiting > 0) {
            $reasons[] = ['code' => 'awaiting_review', 'count' => $awaiting];
        }
        $revision = $snapshot['revision_consistency'];
        $below = (int) ($rules['revision_consistency_below'] ?? 50);
        if (($rules['revision_inconsistent'] ?? true) && is_numeric($revision) && (float) $revision < $below) {
            $reasons[] = ['code' => 'revision_inconsistent', 'count' => (float) $revision, 'below' => $below];
        }
        $absences = $attendanceRows->where('status', 'absent')->count();
        $absenceMin = (int) ($rules['repeated_absence_min'] ?? 2);
        if (($rules['repeated_absence'] ?? true) && $absences >= $absenceMin) {
            $reasons[] = ['code' => 'repeated_absence', 'count' => $absences];
        }
        $attempts = $snapshot['valid_practice_sessions'];
        $wording = $snapshot['wording_percent'];
        $minAttempts = (int) ($rules['min_wording_attempts'] ?? 2);
        $low = (int) ($rules['low_wording_percent'] ?? 65);
        if (($rules['low_wording'] ?? true) && is_numeric($attempts) && (int) $attempts >= $minAttempts && is_numeric($wording) && (float) $wording < $low) {
            $reasons[] = ['code' => 'low_wording', 'count' => (float) $wording, 'attempts' => (int) $attempts];
        }

        return [
            'needs_attention' => $reasons !== [],
            'requires_teacher_approval' => true,
            'changes_learning_plan' => false,
            'reasons' => $reasons,
        ];
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function plain(array $snapshot): string
    {
        $tasks = $snapshot['tasks'] ?? null;
        if (! is_array($tasks)) {
            $homework = 'Homework is not shared.';
        } elseif ((int) ($tasks['assigned'] ?? 0) === 0 && (int) ($tasks['carried_overdue'] ?? 0) === 0) {
            $homework = 'No homework was due in this period.';
        } else {
            $homework = sprintf(
                '%d of %d homework tasks were finished.',
                (int) ($tasks['completed'] ?? 0),
                (int) ($tasks['assigned'] ?? 0),
            );
            if ((int) ($tasks['overdue'] ?? 0) > 0) {
                $homework .= ' '.(int) $tasks['overdue'].' still overdue in this period.';
            }
            if ((int) ($tasks['carried_overdue'] ?? 0) > 0) {
                $homework .= ' '.(int) $tasks['carried_overdue'].' from an earlier period still overdue.';
            }
        }

        $attendance = $snapshot['attendance'] ?? null;
        if (! is_array($attendance)) {
            $attendanceText = 'Attendance is not shared.';
        } elseif ($attendance['marked'] === null) {
            $attendanceText = 'Attendance was not marked in this period.';
        } else {
            $attendanceText = sprintf(
                'Attendance was marked %d times. Latest mark: %s.',
                (int) $attendance['marked'],
                (string) ($attendance['latest_status'] ?? 'unmarked'),
            );
        }

        $revision = $snapshot['revision_consistency'] ?? null;
        $revisionText = is_numeric($revision)
            ? 'Revision consistency is '.(float) $revision.'%.'
            : 'Revision consistency is not available because no revision was due.';

        $practice = $snapshot['valid_practice_sessions'] ?? null;
        $practiceText = $practice === null
            ? 'No recitation check was recorded in this period.'
            : (int) $practice.' valid recitation checks. Time in the app is not counted.';

        return $homework.' '.$attendanceText.' '.$revisionText.' '.$practiceText;
    }

    private function inWindow(TeacherAssignment $assignment, TeacherAssignmentRecipient $recipient, Carbon $from, Carbon $to): bool
    {
        $due = $assignment->due_at;
        if ($due !== null && $due->betweenIncluded($from, $to)) {
            return true;
        }
        $completed = $recipient->completed_at ?? $recipient->student_completed_at;
        if ($completed !== null && $completed->betweenIncluded($from, $to)) {
            return true;
        }
        if ($due === null && $assignment->created_at !== null && $assignment->created_at->betweenIncluded($from, $to)) {
            return true;
        }

        return false;
    }

    private function isOverdue(TeacherAssignment $assignment, bool $open, string $timezone): bool
    {
        if (! $open || $assignment->due_at === null) {
            return false;
        }

        return $assignment->due_at->copy()->timezone($timezone)->endOfDay()->lt(now()->copy()->timezone($timezone));
    }

    /**
     * @param  Collection<int|string, mixed>  $usableRecipientIds
     */
    private function evidenceKind(TeacherAssignmentRecipient $recipient, string $display, Collection $usableRecipientIds): ?string
    {
        if ($display === 'completed') {
            return 'teacher_verified';
        }
        if ($usableRecipientIds->has((int) $recipient->id)) {
            return 'ai_wording';
        }
        if ($recipient->student_completed_at !== null || $display === 'awaiting_confirmation') {
            return 'self_reported';
        }

        return null;
    }

    private function reviewState(TeacherAssignmentRecipient $recipient): ?string
    {
        $status = $recipient->status instanceof AssignmentStatus
            ? $recipient->status->value
            : (string) $recipient->status;
        if ($status === AssignmentStatus::Completed->value) {
            return 'approved';
        }
        if ($status === AssignmentStatus::AwaitingConfirmation->value) {
            return 'submitted';
        }

        return null;
    }

    private function isUsableAttempt(AiReciteAttempt $attempt): bool
    {
        if ($attempt->accuracy_percent === null || ! in_array((string) $attempt->band, ['strong', 'mixed', 'weak'], true)) {
            return false;
        }
        $statuses = $attempt->word_statuses;
        if (! is_array($statuses)) {
            return true;
        }
        if ($statuses === []) {
            return false;
        }
        $counts = RecitationAlignmentStatus::countStatuses($statuses);

        return (int) ($counts['evaluated'] ?? 0) > 0;
    }

    /**
     * @param  Collection<int, AiReciteAttempt>  $attempts
     * @return Collection<int, AiReciteAttempt>
     */
    private function dedupe(Collection $attempts): Collection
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
            ->values();
    }

    /**
     * @return array<string, mixed>
     */
    private function blank(string $period, string $timezone, Carbon $from, Carbon $to): array
    {
        $tracks = [];
        foreach (HomeworkTrack::TRACKS as $track) {
            $tracks[$track] = ['assigned' => 0, 'completed' => 0, 'outstanding' => 0, 'overdue' => 0];
        }

        return [
            'period' => $period === 'month' ? 'month' : ($period === 'week' ? 'week' : $period),
            'timezone' => $timezone,
            'from' => $from->toIso8601String(),
            'to' => $to->toIso8601String(),
            'tasks' => [
                'assigned' => 0,
                'completed' => 0,
                'outstanding' => 0,
            'overdue' => 0,
            'overdue_recipient_id' => null,
            'carried_overdue' => 0,
                'awaiting_review' => 0,
                'completion_rate' => null,
            ],
            'categories' => $tracks,
            'evidence' => [
                'self_reported' => 0,
                'ai_wording' => 0,
                'teacher_verified' => 0,
                'teacher_assessments' => 0,
            ],
            'attendance' => [
                'marked' => null,
                'present' => null,
                'absent' => null,
                'late' => null,
                'excused' => null,
                'rate' => null,
                'latest_status' => null,
            ],
            'revision_consistency' => null,
            'valid_practice_sessions' => null,
            'wording_percent' => null,
            'latest_submission' => null,
            'upcoming_lessons' => [],
            'published_feedback' => 0,
            'attention' => [
                'needs_attention' => false,
                'requires_teacher_approval' => true,
                'changes_learning_plan' => false,
                'reasons' => [],
            ],
            'rules' => [
                'time_on_task_is_learning' => false,
                'missing_is_zero' => false,
                'parent_can_certify' => false,
                'plan_changes_require_teacher_approval' => true,
            ],
            'plain' => '',
        ];
    }

    private function passageLabel(TeacherAssignment $assignment): string
    {
        return $this->rangeLabel((int) $assignment->surah_number, (int) $assignment->ayah_start, (int) ($assignment->ayah_end ?: $assignment->ayah_start));
    }

    private function planLabel(LearningPlanItem $item): string
    {
        return $this->rangeLabel((int) $item->surah_number, (int) $item->ayah_start, (int) ($item->ayah_end ?: $item->ayah_start));
    }

    private function rangeLabel(int $surah, int $start, int $end): string
    {
        $name = QuranMetadata::name($surah) ?? 'Surah '.$surah;

        return $start === $end ? $name.' '.$start : $name.' '.$start.'–'.$end;
    }

    private function timezone(string $timezone): string
    {
        $timezone = trim($timezone);

        return $timezone !== '' && in_array($timezone, timezone_identifiers_list(), true)
            ? $timezone
            : (string) config('app.timezone', 'UTC');
    }
}
