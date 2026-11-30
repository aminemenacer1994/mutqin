<?php

namespace App\Services\Learning;

use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherLesson;
use App\Models\User;
use App\Notifications\LearningTaskNotification;
use App\Services\Achievements\PracticePreferences;
use App\Services\Parent\ParentNoticeService;
use App\Support\HomeworkTrack;
use Illuminate\Support\Carbon;

/**
 * Homework, revision and upcoming-lesson reminders on the existing notice channel.
 * A repeated run keeps the same source key, and the daily cap stops a burst.
 * This service never creates assignments or changes a learning plan.
 */
final class HomeworkReminderService
{
    public function __construct(
        private readonly LearningTaskNotifier $notifier,
        private readonly ParentNoticeService $parents,
        private readonly PracticePreferences $preferences,
    ) {}

    /**
     * @return array{sent: int, skipped: int}
     */
    public function dispatch(int $limit = 200): array
    {
        if (! config('mutqin.homework_monitoring.reminders.enabled', true)) {
            return ['sent' => 0, 'skipped' => 0];
        }

        $limit = max(1, $limit);
        $sent = 0;
        $skipped = 0;
        /** @var array<int, int> $used */
        $used = [];

        $lead = (int) config('mutqin.homework_monitoring.reminders.homework_lead_hours', 24);
        $includeOverdue = (bool) config('mutqin.homework_monitoring.reminders.include_overdue', true);
        $includeRevision = (bool) config('mutqin.homework_monitoring.reminders.include_revision', true);

        $recipients = TeacherAssignmentRecipient::query()
            ->whereIn('status', [
                AssignmentStatus::Pending->value,
                AssignmentStatus::InProgress->value,
                AssignmentStatus::Overdue->value,
            ])
            ->whereHas('assignment', function ($query) use ($lead) {
                $query->whereNotNull('due_at')->where('due_at', '<=', now()->addHours($lead));
            })
            ->with(['assignment', 'student'])
            ->orderBy('id')
            ->limit($limit)
            ->get();

        foreach ($recipients as $recipient) {
            $student = $recipient->student;
            $assignment = $recipient->assignment;
            if (! $student instanceof User || ! $assignment instanceof TeacherAssignment || $assignment->due_at === null) {
                $skipped++;

                continue;
            }
            $overdue = $assignment->due_at->copy()->endOfDay()->isPast();
            if ($overdue && ! $includeOverdue) {
                $skipped++;

                continue;
            }
            $track = HomeworkTrack::resolve($assignment->activity, $assignment->hifz_category);
            $revision = HomeworkTrack::isRevision($assignment->activity, $track);
            if ($revision && ! $includeRevision && ! $overdue) {
                $skipped++;

                continue;
            }
            $kind = $revision ? 'revision' : ($overdue ? 'overdue' : 'due_soon');
            if (! $this->allow($student, $used)) {
                $skipped++;

                continue;
            }
            $delivered = $this->notifier->remindHomework($student, $recipient, $kind);
            if ($delivered) {
                $used[(int) $student->id] = ($used[(int) $student->id] ?? $this->sentToday($student)) + 1;
                $sent++;
                $due = $assignment->due_at->toDateString();
                if ($kind === 'overdue') {
                    $this->parents->homeworkOverdueNotice($student, (int) $recipient->id);
                } elseif ($kind === 'revision') {
                    $this->parents->learningUpdate($student, 'parent-revision-monitor:'.$recipient->id.':'.$due);
                } else {
                    $this->parents->homeworkDueSoon($student, (int) $recipient->id, $due);
                }
            } else {
                $skipped++;
            }
        }

        $lessonLead = (int) config('mutqin.homework_monitoring.reminders.lesson_lead_hours', 24);
        $lessons = TeacherLesson::query()
            ->whereDate('lesson_date', '>=', today()->toDateString())
            ->whereDate('lesson_date', '<=', now()->addHours($lessonLead)->toDateString())
            ->orderBy('lesson_date')
            ->limit($limit)
            ->get();
        if ($lessons->isNotEmpty()) {
            $memberships = GroupMembership::query()
                ->whereIn('learning_group_id', $lessons->pluck('learning_group_id')->all())
                ->where('membership_role', MembershipRole::Student->value)
                ->where('status', MembershipStatus::Approved->value)
                ->with('user')
                ->get()
                ->groupBy(fn (GroupMembership $membership) => (int) $membership->learning_group_id);

            foreach ($lessons as $lesson) {
                foreach ($memberships->get((int) $lesson->learning_group_id, collect()) as $membership) {
                    $student = $membership->user;
                    if (! $student instanceof User) {
                        $skipped++;

                        continue;
                    }
                    if (! $this->allow($student, $used)) {
                        $skipped++;

                        continue;
                    }
                    if ($this->notifier->remindLesson($student, $lesson)) {
                        $used[(int) $student->id] = ($used[(int) $student->id] ?? $this->sentToday($student)) + 1;
                        $sent++;
                        $date = $lesson->lesson_date instanceof Carbon
                            ? $lesson->lesson_date->toDateString()
                            : Carbon::parse((string) $lesson->lesson_date)->toDateString();
                        $this->parents->learningUpdate($student, 'parent-lesson-soon:'.$lesson->id.':'.$student->id.':'.$date);
                    } else {
                        $skipped++;
                    }
                }
            }
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /**
     * @param  array<int, int>  $used
     */
    private function allow(User $student, array &$used): bool
    {
        if ($this->isQuietHours($student)) {
            return false;
        }
        $id = (int) $student->id;
        $used[$id] ??= $this->sentToday($student);
        $max = (int) config('mutqin.homework_monitoring.reminders.max_per_student_per_day', 3);

        return $used[$id] < $max;
    }

    private function sentToday(User $student): int
    {
        $start = now()->timezone($this->preferences->timezone($student))->startOfDay()->timezone((string) config('app.timezone', 'UTC'));

        return $student->notifications()
            ->where('type', LearningTaskNotification::class)
            ->where('created_at', '>=', $start)
            ->count();
    }

    private function isQuietHours(User $student): bool
    {
        $hour = (int) now()->timezone($this->preferences->timezone($student))->format('G');
        $start = (int) config('mutqin.revision_reminders.quiet_hours.start', 22);
        $end = (int) config('mutqin.revision_reminders.quiet_hours.end', 7);
        if ($start === $end) {
            return false;
        }
        if ($start > $end) {
            return $hour >= $start || $hour < $end;
        }

        return $hour >= $start && $hour < $end;
    }
}
