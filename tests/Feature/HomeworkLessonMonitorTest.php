<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\ParentGuardianPermission;
use App\Models\AiReciteAttempt;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\LearningPlanItem;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\ParentStudentLink;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAttendanceRecord;
use App\Models\TeacherLesson;
use App\Models\User;
use App\Notifications\LearningTaskNotification;
use App\Services\Learning\HomeworkLessonMonitor;
use App\Services\Learning\HomeworkReminderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class HomeworkLessonMonitorTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_metrics_follow_records_and_ignore_invalid_or_missing_evidence(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 10:00:00', 'UTC'));
        config(['app.timezone' => 'UTC']);
        $teacher = User::factory()->create(['account_role' => AccountRole::Teacher->value]);
        $student = User::factory()->create(['account_role' => AccountRole::Student->value, 'name' => 'Yusuf']);
        $organisation = Organisation::factory()->create();

        $this->task($teacher, $organisation, $student, 'hifz', 'sabaq', Carbon::parse('2026-11-25 09:00:00'), AssignmentStatus::Completed, Carbon::parse('2026-11-26 09:00:00'));
        $this->task($teacher, $organisation, $student, 'revision', 'sabqi', Carbon::parse('2026-11-26 09:00:00'), AssignmentStatus::Pending);
        $this->task($teacher, $organisation, $student, 'revision', 'manzil', Carbon::parse('2026-11-27 09:00:00'), AssignmentStatus::Completed, Carbon::parse('2026-11-27 12:00:00'));
        $this->task($teacher, $organisation, $student, 'nazra', null, Carbon::parse('2026-11-24 09:00:00'), AssignmentStatus::Pending);
        $this->task($teacher, $organisation, $student, 'tajweed', null, Carbon::parse('2026-11-28 09:00:00'), AssignmentStatus::AwaitingConfirmation, null, Carbon::parse('2026-11-28 09:30:00'));
        $this->task($teacher, $organisation, $student, 'hifz', null, Carbon::parse('2026-11-23 09:00:00'), AssignmentStatus::Pending);
        $old = $this->task($teacher, $organisation, $student, 'hifz', 'sabaq', Carbon::parse('2026-11-01 09:00:00'), AssignmentStatus::Pending);

        $submitted = TeacherAssignmentRecipient::query()->where('status', AssignmentStatus::AwaitingConfirmation)->firstOrFail();
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $submitted->id,
            'source' => 'dashboard_ai_recite',
            'attempt_number' => 1,
            'accuracy_percent' => 80,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
            'duration_ms' => 999999,
            'created_at' => Carbon::parse('2026-11-28 09:00:00'),
        ]);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $submitted->id,
            'source' => 'dashboard_ai_recite',
            'attempt_number' => 1,
            'accuracy_percent' => 80,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
            'created_at' => Carbon::parse('2026-11-28 09:05:00'),
        ]);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'source' => 'dashboard_ai_recite',
            'attempt_number' => 2,
            'accuracy_percent' => null,
            'band' => 'unable',
            'word_statuses' => [],
            'duration_ms' => 5000,
            'created_at' => Carbon::parse('2026-11-28 09:10:00'),
        ]);

        TeacherAttendanceRecord::query()->forceCreate([
            'teacher_id' => $teacher->id,
            'learning_group_id' => LearningGroup::factory()->create(['organisation_id' => $organisation->id])->id,
            'student_id' => $student->id,
            'attendance_date' => '2026-11-27',
            'status' => 'present',
        ]);

        $snapshot = app(HomeworkLessonMonitor::class)->forStudents([(int) $student->id], (int) $teacher->id, 'week', 'UTC')[(int) $student->id];

        $this->assertSame(6, $snapshot['tasks']['assigned']);
        $this->assertSame(2, $snapshot['tasks']['completed']);
        $this->assertSame(1, $snapshot['tasks']['carried_overdue']);
        $this->assertSame($old->id > 0, true);
        $this->assertSame(1, $snapshot['categories']['sabaq']['completed']);
        $this->assertSame(1, $snapshot['categories']['sabqi']['outstanding']);
        $this->assertSame(1, $snapshot['categories']['manzil']['completed']);
        $this->assertSame(1, $snapshot['categories']['nazra']['assigned']);
        $this->assertSame(1, $snapshot['categories']['tajweed']['assigned']);
        $this->assertSame(1, $snapshot['categories']['hifz']['assigned']);
        $this->assertSame(50.0, $snapshot['revision_consistency']);
        $this->assertSame(1, $snapshot['valid_practice_sessions']);
        $this->assertSame(80.0, $snapshot['wording_percent']);
        $this->assertArrayNotHasKey('practice_seconds', $snapshot);
        $this->assertSame('present', $snapshot['attendance']['latest_status']);
        $this->assertSame('ai_wording', $snapshot['latest_submission']['evidence']);
        $this->assertNotEmpty($snapshot['attention']['reasons']);
        $this->assertTrue($snapshot['attention']['requires_teacher_approval']);
        $this->assertFalse($snapshot['attention']['changes_learning_plan']);

        $empty = app(HomeworkLessonMonitor::class)->forStudents([(int) $teacher->id], (int) $teacher->id, 'week', 'UTC')[(int) $teacher->id];
        $this->assertNull($empty['tasks']['completion_rate']);
        $this->assertNull($empty['revision_consistency']);
        $this->assertNull($empty['valid_practice_sessions']);
        $this->assertNull($empty['wording_percent']);
        $this->assertNull($empty['attendance']['rate']);
        $this->assertNull($empty['attendance']['latest_status']);
    }

    public function test_week_window_follows_the_viewer_timezone(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-30 10:00:00', 'UTC'));
        config(['app.timezone' => 'UTC']);
        $teacher = User::factory()->create(['account_role' => AccountRole::Teacher->value]);
        $student = User::factory()->create(['account_role' => AccountRole::Student->value]);
        $organisation = Organisation::factory()->create();
        $this->task($teacher, $organisation, $student, 'nazra', null, Carbon::parse('2026-11-29 12:00:00'), AssignmentStatus::Pending);

        $monitor = app(HomeworkLessonMonitor::class);
        $auckland = $monitor->forStudents([(int) $student->id], (int) $teacher->id, 'week', 'Pacific/Auckland')[(int) $student->id];
        $utc = $monitor->forStudents([(int) $student->id], (int) $teacher->id, 'week', 'UTC')[(int) $student->id];

        $this->assertSame(1, $auckland['tasks']['assigned']);
        $this->assertSame(0, $utc['tasks']['assigned']);
    }

    public function test_overdue_uses_the_end_of_the_due_day_in_the_viewer_timezone(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 10:00:00', 'UTC'));
        config(['app.timezone' => 'UTC']);
        $teacher = User::factory()->create(['account_role' => AccountRole::Teacher->value]);
        $student = User::factory()->create(['account_role' => AccountRole::Student->value]);
        $organisation = Organisation::factory()->create();
        $this->task($teacher, $organisation, $student, 'nazra', null, Carbon::parse('2026-11-28 00:00:00'), AssignmentStatus::Pending);

        $monitor = app(HomeworkLessonMonitor::class);
        $utc = $monitor->forStudents([(int) $student->id], (int) $teacher->id, 'week', 'UTC')[(int) $student->id];
        $ahead = $monitor->forStudents([(int) $student->id], (int) $teacher->id, 'week', 'Pacific/Kiritimati')[(int) $student->id];

        $this->assertSame(0, $utc['tasks']['overdue']);
        $this->assertSame(1, $ahead['tasks']['overdue']);
    }

    public function test_parent_snapshot_cannot_certify_or_impersonate_a_submission(): void
    {
        $snapshot = app(HomeworkLessonMonitor::class)->redactForGuardian([
            'rules' => ['parent_can_certify' => false],
            'tasks' => ['assigned' => 1, 'completed' => 0, 'outstanding' => 1, 'overdue' => 0, 'carried_overdue' => 0],
            'categories' => [],
            'evidence' => ['self_reported' => 1, 'ai_wording' => 0, 'teacher_verified' => 0],
            'attendance' => ['marked' => 1, 'latest_status' => 'late', 'rate' => 0],
            'revision_consistency' => null,
            'valid_practice_sessions' => null,
            'wording_percent' => null,
            'latest_submission' => ['recipient_id' => 4],
            'upcoming_lessons' => [],
            'published_feedback' => 1,
            'attention' => ['needs_attention' => true, 'reasons' => [
                ['code' => 'overdue_homework', 'count' => 1],
                ['code' => 'repeated_absence', 'count' => 2],
            ]],
        ], assignments: false, attendance: true, progress: false, messages: false);

        $this->assertNotNull($snapshot);
        $this->assertFalse($snapshot['actions']['certify_mastery']);
        $this->assertFalse($snapshot['actions']['submit_for_student']);
        $this->assertNull($snapshot['tasks']);
        $this->assertSame('late', $snapshot['attendance']['latest_status']);
        $this->assertSame(['repeated_absence'], array_column($snapshot['attention']['reasons'], 'code'));
    }

    public function test_reminders_do_not_repeat_or_change_a_learning_plan(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 10:00:00', 'UTC'));
        $this->enableParentFeatures();
        $teacher = User::factory()->create(['account_role' => AccountRole::Teacher->value]);
        $student = User::factory()->create(['account_role' => AccountRole::Student->value]);
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $student->id,
        ]);
        $organisation = Organisation::factory()->create();
        $first = $this->task($teacher, $organisation, $student, 'nazra', null, now()->addHours(6), AssignmentStatus::Pending);
        $this->task($teacher, $organisation, $student, 'hifz', 'sabqi', now()->addHours(8), AssignmentStatus::Pending);
        $assignments = TeacherAssignment::query()->count();
        config(['mutqin.homework_monitoring.reminders.max_per_student_per_day' => 1]);

        $result = app(HomeworkReminderService::class)->dispatch();
        $again = app(HomeworkReminderService::class)->dispatch();

        $this->assertSame(1, $result['sent']);
        $this->assertSame(0, $again['sent']);
        $this->assertSame(1, $student->notifications()->where('type', LearningTaskNotification::class)->count());
        $this->assertSame($assignments, TeacherAssignment::query()->count());
        $this->assertSame(0, LearningPlan::query()->count());
        $this->assertSame(AssignmentStatus::Pending, $first->status);
        $this->assertSame(1, $parent->notifications()->count());
    }

    public function test_teacher_and_parent_apis_share_the_monitoring_snapshot(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 10:00:00', 'UTC'));
        $this->enableTeacherFeatures();
        $this->enableParentFeatures();
        [$teacher, $student] = $this->classroom();
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $student->id,
            'permissions' => [ParentGuardianPermission::ViewAttendance->value],
        ]);
        $organisation = Organisation::query()->findOrFail($teacher->organisation_id);
        $this->task($teacher, $organisation, $student, 'nazra', null, now()->subDay(), AssignmentStatus::Pending);

        $this->actingAs($teacher)->getJson(route('api.teacher.students', ['period' => 'week']))
            ->assertOk()
            ->assertJsonPath('data.0.monitoring.tasks.assigned', 1)
            ->assertJsonPath('data.0.monitoring.tasks.overdue', 1)
            ->assertJsonPath('data.0.monitoring.rules.time_on_task_is_learning', false);

        $this->actingAs($parent)->getJson(route('api.parent.shell', ['period' => 'week']))
            ->assertOk()
            ->assertJsonPath('children.0.monitoring.tasks', null)
            ->assertJsonPath('children.0.monitoring.actions.certify_mastery', false)
            ->assertJsonPath('children.0.monitoring.actions.submit_for_student', false);

        $this->actingAs($parent)->postJson(route('api.teacher.assignment-recipients.approve', ['recipient' => 1]))
            ->assertForbidden();
    }

    public function test_upcoming_lessons_keep_the_learning_plan_unchanged(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-28 10:00:00', 'UTC'));
        config(['app.timezone' => 'UTC']);
        $this->enableTeacherFeatures();
        [$teacher, $student] = $this->classroom();
        $organisation = Organisation::query()->findOrFail($teacher->organisation_id);
        $groupId = (int) GroupMembership::query()->where('user_id', $student->id)->value('learning_group_id');
        $this->task($teacher, $organisation, $student, 'nazra', null, Carbon::parse('2026-11-28 09:00:00'), AssignmentStatus::Pending);
        $this->task($teacher, $organisation, $student, 'hifz', 'sabaq', Carbon::parse('2026-11-01 09:00:00'), AssignmentStatus::Pending);
        TeacherLesson::query()->forceCreate([
            'teacher_id' => $teacher->id,
            'learning_group_id' => $groupId,
            'lesson_date' => '2026-11-30',
            'title' => 'Sabqi',
        ]);
        TeacherLesson::query()->forceCreate([
            'teacher_id' => $teacher->id,
            'learning_group_id' => $groupId,
            'lesson_date' => '2026-12-07',
            'title' => 'Sabqi',
        ]);
        TeacherAttendanceRecord::query()->forceCreate([
            'teacher_id' => $teacher->id,
            'learning_group_id' => $groupId,
            'student_id' => $student->id,
            'attendance_date' => '2026-11-27',
            'status' => 'present',
        ]);
        $plan = LearningPlan::query()->forceCreate([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'organisation_id' => $organisation->id,
            'title' => 'November hifz',
            'cadence' => 'weekly',
            'status' => 'active',
            'starts_on' => '2026-11-01',
        ]);
        $item = LearningPlanItem::query()->forceCreate([
            'learning_plan_id' => $plan->id,
            'sort_order' => 1,
            'origin' => 'assigned',
            'item_status' => 'planned',
            'kind' => 'practice',
            'activity' => 'revision',
            'hifz_category' => 'sabqi',
            'surah_number' => 2,
            'ayah_start' => 1,
            'ayah_end' => 5,
            'due_on' => '2026-11-30',
            'priority' => 'normal',
        ]);
        $assignments = TeacherAssignment::query()->count();

        $week = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student->id, 'period' => 'week']))
            ->assertOk()
            ->json('monitoring');
        $preparation = $week['upcoming_lessons'][0]['preparation'];
        $planPrep = collect($preparation)->firstWhere('source', 'learning_plan');

        $this->assertSame('week', $week['period']);
        $this->assertSame(1, $week['tasks']['assigned']);
        $this->assertSame(1, $week['tasks']['carried_overdue']);
        $this->assertSame(100, $week['attendance']['rate']);
        $this->assertSame(['2026-11-30', '2026-12-07'], array_column($week['upcoming_lessons'], 'date'));
        $this->assertNotNull($planPrep);
        $this->assertTrue($planPrep['requires_teacher_approval']);
        $this->assertNull($planPrep['recipient_id']);
        $this->assertContains('assignment', array_column($preparation, 'source'));
        $this->assertSame($assignments, TeacherAssignment::query()->count());
        $this->assertSame('active', $plan->fresh()->status->value);
        $this->assertSame('planned', $item->fresh()->item_status->value);
        $this->assertNull($item->fresh()->teacher_assignment_id);

        $month = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student->id, 'period' => 'month']))
            ->assertOk()
            ->json('monitoring');
        $this->assertSame('month', $month['period']);
        $this->assertSame(2, $month['tasks']['assigned']);
    }

    private function task(
        User $teacher,
        Organisation $organisation,
        User $student,
        string $activity,
        ?string $category,
        Carbon $due,
        AssignmentStatus $status,
        ?Carbon $completedAt = null,
        ?Carbon $studentCompletedAt = null,
    ): TeacherAssignmentRecipient {
        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'activity' => $activity,
            'hifz_category' => $category,
            'due_at' => $due,
        ]);

        return TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $student->id,
            'status' => $status->value,
            'completed_at' => $completedAt,
            'student_completed_at' => $studentCompletedAt,
        ]);
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function classroom(): array
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
        ]);
        OrganisationMembership::query()->create([
            'user_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $teacher->id,
            'decided_at' => now(),
        ]);
        $student = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $organisation->id,
            'name' => 'Yusuf Ali',
        ]);
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $teacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $student->id,
            'membership_role' => MembershipRole::Student->value,
            'status' => MembershipStatus::Approved->value,
            'analytics_consent_status' => AnalyticsConsentStatus::Granted->value,
            'analytics_consent_version' => GroupMembership::ANALYTICS_CONSENT_VERSION,
            'analytics_consent_user_id' => $student->id,
        ]);

        return [$teacher, $student];
    }
}
