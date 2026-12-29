<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAssignmentSchedule;
use App\Models\TeacherAssignmentScheduleOccurrence;
use App\Models\User;
use App\Services\Teacher\TeacherAssignmentScheduleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class RecurringAssignmentScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        Carbon::setTestNow(Carbon::parse('2026-12-28 12:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_manual_assignment_create_is_unchanged_when_repeat_is_never(): void
    {
        [$teacher, $student] = $this->classroom();

        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'never',
        ]))->assertCreated()
            ->assertJsonPath('assignment.schedule', null);

        $this->assertSame(1, TeacherAssignment::query()->count());
        $this->assertSame(0, TeacherAssignmentSchedule::query()->count());
    }

    public function test_daily_schedule_creates_first_occurrence_and_scheduler_creates_the_next(): void
    {
        [$teacher, $student] = $this->classroom('Pacific/Auckland');
        Carbon::setTestNow(Carbon::parse('2026-12-28 10:00:00', 'Pacific/Auckland')->utc());

        $response = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'daily',
            'due_at' => '2026-12-28',
        ]))->assertCreated();

        $scheduleId = (int) $response->json('schedule.id');
        $this->assertSame('daily', $response->json('schedule.frequency'));
        $this->assertSame('2026-12-29', $response->json('schedule.next_due_on'));
        $this->assertSame(1, TeacherAssignment::query()->count());

        Carbon::setTestNow(Carbon::parse('2026-12-28 23:00:00', 'Pacific/Auckland')->utc());
        Artisan::call('mutqin:generate-recurring-assignments');
        $this->assertSame(1, TeacherAssignment::query()->count());

        Carbon::setTestNow(Carbon::parse('2026-12-29 00:30:00', 'Pacific/Auckland')->utc());
        Artisan::call('mutqin:generate-recurring-assignments');
        Artisan::call('mutqin:generate-recurring-assignments');

        $this->assertSame(2, TeacherAssignment::query()->count());
        $this->assertSame(2, TeacherAssignmentScheduleOccurrence::query()->where('teacher_assignment_schedule_id', $scheduleId)->count());
        $this->assertSame(
            ['2026-12-28', '2026-12-29'],
            TeacherAssignment::query()->orderBy('occurrence_on')->pluck('occurrence_on')->map(fn ($date) => Carbon::parse($date)->toDateString())->all(),
        );
    }

    public function test_weekly_schedule_supports_multiple_students_and_selected_days(): void
    {
        [$teacher, $student, $group] = $this->classroom();
        $second = $this->addStudent($teacher, $group, 'Second Student');

        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'weekly',
            'repeat_weekdays' => [1, 3],
            'due_at' => '2026-12-28',
            'student_ids' => [$student->id, $second->id],
            'activity' => 'revision',
            'hifz_category' => 'sabqi',
        ]))->assertCreated();

        $this->assertSame(2, TeacherAssignment::query()->count());

        Carbon::setTestNow(Carbon::parse('2026-12-30 12:00:00', 'UTC'));
        app(TeacherAssignmentScheduleService::class)->generateDue();

        $this->assertSame(4, TeacherAssignment::query()->count());
        $this->assertSame(2, TeacherAssignmentRecipient::query()->where('student_id', $second->id)->count());
    }

    public function test_duplicate_job_execution_does_not_create_duplicate_tasks(): void
    {
        [$teacher, $student] = $this->classroom();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'daily',
        ]))->assertCreated();

        Carbon::setTestNow(Carbon::parse('2026-12-30 08:00:00', 'UTC'));
        app(TeacherAssignmentScheduleService::class)->generateDue();
        app(TeacherAssignmentScheduleService::class)->generateDue();
        Artisan::call('mutqin:generate-recurring-assignments');

        $this->assertSame(3, TeacherAssignment::query()->count());
        $this->assertSame(3, TeacherAssignmentScheduleOccurrence::query()->count());
    }

    public function test_same_day_resume_and_edit_do_not_rewind_an_already_generated_occurrence(): void
    {
        [$teacher, $student] = $this->classroom();
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'weekly',
            'repeat_weekdays' => [1],
            'due_at' => '2026-12-28',
        ]))->assertCreated();
        $scheduleId = (int) $created->json('schedule.id');
        $this->assertSame('2027-01-04', $created->json('schedule.next_due_on'));

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-schedules.pause', $scheduleId))->assertOk();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-schedules.resume', $scheduleId))->assertOk()
            ->assertJsonPath('schedule.next_due_on', '2027-01-04');
        $this->assertSame(1, TeacherAssignment::query()->count());

        $this->actingAs($teacher)->putJson(route('api.teacher.assignment-schedules.update', $scheduleId), [
            'repeat' => 'weekly',
            'repeat_weekdays' => [1, 4],
            'repeat_ends_on' => '2027-01-31',
        ])->assertOk()
            ->assertJsonPath('schedule.next_due_on', '2026-12-31');
        $this->assertSame(1, TeacherAssignment::query()->count());
        $this->assertSame(1, TeacherAssignmentScheduleOccurrence::query()->count());
    }

    public function test_pause_resume_does_not_backfill_and_ended_schedule_leaves_history(): void
    {
        [$teacher, $student] = $this->classroom();
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'daily',
        ]))->assertCreated();
        $scheduleId = (int) $created->json('schedule.id');
        $firstRecipient = TeacherAssignmentRecipient::query()->firstOrFail();
        $firstRecipient->forceFill([
            'status' => AssignmentStatus::Completed->value,
            'completed_at' => now(),
        ])->save();

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-schedules.pause', $scheduleId))->assertOk()
            ->assertJsonPath('schedule.status', 'paused');

        Carbon::setTestNow(Carbon::parse('2026-12-31 08:00:00', 'UTC'));
        app(TeacherAssignmentScheduleService::class)->generateDue();
        $this->assertSame(1, TeacherAssignment::query()->count());

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-schedules.resume', $scheduleId))->assertOk()
            ->assertJsonPath('schedule.status', 'active');
        $this->assertSame(2, TeacherAssignment::query()->count());
        $this->assertSame(
            ['2026-12-28', '2026-12-31'],
            TeacherAssignment::query()->orderBy('occurrence_on')->get()->map(fn ($row) => $row->occurrence_on?->toDateString())->all(),
        );
        $this->assertSame(AssignmentStatus::Completed, $firstRecipient->fresh()->status);

        $this->actingAs($teacher)->putJson(route('api.teacher.assignment-schedules.update', $scheduleId), [
            'repeat' => 'weekly',
            'repeat_weekdays' => [5],
            'repeat_ends_on' => '2027-01-01',
        ])->assertOk()
            ->assertJsonPath('schedule.status', 'active')
            ->assertJsonPath('schedule.next_due_on', '2027-01-01');

        Carbon::setTestNow(Carbon::parse('2027-01-01 08:00:00', 'UTC'));
        app(TeacherAssignmentScheduleService::class)->generateDue();
        $this->assertSame(3, TeacherAssignment::query()->count());
        $this->assertSame('active', TeacherAssignmentSchedule::query()->findOrFail($scheduleId)->status);
        $this->assertNull(TeacherAssignmentSchedule::query()->findOrFail($scheduleId)->next_due_on);

        Carbon::setTestNow(Carbon::parse('2027-01-08 08:00:00', 'UTC'));
        app(TeacherAssignmentScheduleService::class)->generateDue();
        $this->assertSame(3, TeacherAssignment::query()->count());
        $this->assertSame(AssignmentStatus::Completed, $firstRecipient->fresh()->status);
    }

    public function test_archived_or_revoked_students_are_skipped_without_changing_existing_tasks(): void
    {
        [$teacher, $student, $group] = $this->classroom();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'daily',
        ]))->assertCreated();
        $first = TeacherAssignment::query()->firstOrFail();

        $this->actingAs($teacher)->postJson(route('api.teacher.students.archive', $student))->assertOk();

        Carbon::setTestNow(Carbon::parse('2026-12-29 08:00:00', 'UTC'));
        app(TeacherAssignmentScheduleService::class)->generateDue();

        $this->assertSame(1, TeacherAssignment::query()->count());
        $this->assertSame($first->id, TeacherAssignment::query()->firstOrFail()->id);
        $this->assertSame('skipped', TeacherAssignmentScheduleOccurrence::query()->whereDate('occurrence_on', '2026-12-29')->value('status'));

        Carbon::setTestNow(Carbon::parse('2026-12-28 12:00:00', 'UTC'));
        [$otherTeacher, $otherStudent] = $this->classroom();
        $this->actingAs($otherTeacher)->postJson(route('api.teacher.assignments.store'), $this->payload($otherStudent, [
            'repeat' => 'daily',
        ]))->assertCreated();
        GroupMembership::query()
            ->where('user_id', $otherStudent->id)
            ->where('membership_role', MembershipRole::Student->value)
            ->update(['analytics_consent_status' => AnalyticsConsentStatus::Revoked->value]);

        Carbon::setTestNow(Carbon::parse('2026-12-30 08:00:00', 'UTC'));
        app(TeacherAssignmentScheduleService::class)->generateDue();
        $this->assertSame(1, TeacherAssignment::query()->where('teacher_id', $otherTeacher->id)->count());
    }

    public function test_generation_failure_can_retry_without_duplicating_successful_students(): void
    {
        [$teacher, $student, $group] = $this->classroom();
        $second = $this->addStudent($teacher, $group, 'Retry Student');
        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'daily',
            'student_ids' => [$student->id, $second->id],
        ]))->assertCreated();

        GroupMembership::query()
            ->where('user_id', $second->id)
            ->update(['analytics_consent_status' => AnalyticsConsentStatus::Revoked->value]);

        Carbon::setTestNow(Carbon::parse('2026-12-29 08:00:00', 'UTC'));
        app(TeacherAssignmentScheduleService::class)->generateDue();
        $this->assertSame(3, TeacherAssignment::query()->count());

        GroupMembership::query()
            ->where('user_id', $second->id)
            ->update(['analytics_consent_status' => AnalyticsConsentStatus::Granted->value]);
        TeacherAssignmentScheduleOccurrence::query()
            ->where('student_id', $second->id)
            ->whereDate('occurrence_on', '2026-12-29')
            ->update(['status' => 'failed', 'teacher_assignment_id' => null]);

        app(TeacherAssignmentScheduleService::class)->generateDue();
        $this->assertSame(4, TeacherAssignment::query()->count());
        $this->assertSame(2, TeacherAssignment::query()->whereDate('occurrence_on', '2026-12-29')->count());
    }

    public function test_dst_boundary_uses_teacher_calendar_day(): void
    {
        [$teacher, $student] = $this->classroom('America/New_York');
        Carbon::setTestNow(Carbon::parse('2026-03-07 15:00:00', 'America/New_York')->utc());

        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'daily',
            'due_at' => '2026-03-07',
        ]))->assertCreated();

        Carbon::setTestNow(Carbon::parse('2026-03-08 03:30:00', 'America/New_York')->utc());
        app(TeacherAssignmentScheduleService::class)->generateDue();

        $this->assertSame(
            ['2026-03-07', '2026-03-08'],
            TeacherAssignment::query()->orderBy('occurrence_on')->get()->map(fn ($row) => $row->occurrence_on?->toDateString())->all(),
        );
    }

    public function test_generated_occurrence_keeps_existing_review_lifecycle(): void
    {
        [$teacher, $student] = $this->classroom();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'daily',
            'recording_required' => false,
            'activity' => 'nazra',
        ]))->assertCreated();

        $recipient = TeacherAssignmentRecipient::query()->firstOrFail();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.submission', $recipient))->assertOk();
        $this->assertNotSame(AssignmentStatus::Completed, $recipient->fresh()->status);

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $recipient))->assertOk();
        $this->assertSame(AssignmentStatus::Completed, $recipient->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2026-12-29 08:00:00', 'UTC'));
        app(TeacherAssignmentScheduleService::class)->generateDue();
        $this->assertSame(AssignmentStatus::Completed, $recipient->fresh()->status);
        $this->assertSame(2, TeacherAssignment::query()->count());
        $this->assertSame(AssignmentStatus::Pending, TeacherAssignmentRecipient::query()->latest('id')->firstOrFail()->status);
    }

    public function test_scheduler_registers_recurring_assignment_generation(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->command);
        $this->assertTrue($commands->contains(fn (string $command) => str_contains($command, 'mutqin:generate-recurring-assignments')));
    }

    public function test_invalid_weekly_payload_is_rejected(): void
    {
        [$teacher, $student] = $this->classroom();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $this->payload($student, [
            'repeat' => 'weekly',
            'repeat_weekdays' => [],
        ]))->assertStatus(422);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(User $student, array $overrides = []): array
    {
        return array_merge([
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'activity' => 'hifz',
            'recording_required' => true,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
            'repetition_target' => 3,
            'due_at' => '2026-12-28',
            'student_id' => $student->id,
        ], $overrides);
    }

    /**
     * @return array{0: User, 1: User, 2: LearningGroup}
     */
    private function classroom(?string $timezone = 'UTC'): array
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
            'practice_preferences' => ['timezone' => $timezone],
        ]);
        OrganisationMembership::query()->create([
            'user_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $teacher->id,
            'decided_at' => now(),
            'is_institution_admin' => true,
        ]);
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $teacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);
        $student = $this->addStudent($teacher, $group, 'Student One');

        return [$teacher, $student, $group];
    }

    private function addStudent(User $teacher, LearningGroup $group, string $name): User
    {
        $student = User::factory()->create([
            'name' => $name,
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $teacher->organisation_id,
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

        return $student;
    }
}
