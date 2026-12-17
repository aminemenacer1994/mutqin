<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\AiReciteAttempt;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherHomeworkProgressAssessment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class TeacherHomeworkProgressAssessmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_approve_persists_optional_student_progress_assessment(): void
    {
        [$teacher, $student, $recipient] = $this->submittedRecipient();

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $recipient), [
            'student_progress' => 'improving',
        ])->assertOk()
            ->assertJsonPath('recipient.student_progress_assessment.status', 'improving');

        $row = TeacherHomeworkProgressAssessment::query()->first();
        $this->assertNotNull($row);
        $this->assertSame('improving', $row->status->value);
        $this->assertSame((int) $teacher->id, (int) $row->teacher_id);
        $this->assertSame((int) $student->id, (int) $row->student_id);
        $this->assertNull($row->superseded_at);

        app(\App\Services\Teacher\TeacherHomeworkProgressAssessmentService::class)->recordOnReview(
            $teacher,
            $recipient->fresh(),
            'approved',
            now(),
            'improving',
        );
        $this->assertSame(1, TeacherHomeworkProgressAssessment::query()->count());
    }

    public function test_omitted_student_progress_does_not_overwrite_prior_assessment(): void
    {
        [$teacher, , $recipient] = $this->submittedRecipient();

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $recipient), [
            'student_progress' => 'on_track',
        ])->assertOk();

        $recipient->refresh();
        $this->assertSame(AssignmentStatus::Completed, $recipient->status);

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.reopen', $recipient), [
            'review_version' => 1,
            'client_request_id' => (string) Str::uuid(),
        ])->assertOk();

        AiReciteAttempt::query()->create([
            'user_id' => $recipient->student_id,
            'teacher_assignment_recipient_id' => $recipient->id,
            'attempt_number' => 2,
            'accuracy_percent' => 92,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
        $this->actingAs(User::findOrFail($recipient->student_id))
            ->postJson(route('api.me.assignments.complete', $recipient))
            ->assertOk();

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $recipient))
            ->assertOk()
            ->assertJsonPath('recipient.student_progress_assessment', null)
            ->assertJsonPath('recipient.student_progress_previous.status', 'on_track');

        $this->assertSame(0, TeacherHomeworkProgressAssessment::query()->whereNull('superseded_at')->count());
        $superseded = TeacherHomeworkProgressAssessment::query()->whereNotNull('superseded_at')->first();
        $this->assertSame('on_track', $superseded?->status->value);
    }

    public function test_correction_can_store_student_progress(): void
    {
        [$teacher, , $recipient] = $this->submittedRecipient();

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.correction', $recipient), [
            'note' => 'Try again with slower pacing.',
            'student_progress' => 'requires_support',
        ])->assertOk()
            ->assertJsonPath('recipient.student_progress_assessment.status', 'requires_support');

        $this->assertDatabaseHas('teacher_homework_progress_assessments', [
            'teacher_assignment_recipient_id' => $recipient->id,
            'status' => 'requires_support',
            'review_kind' => 'correction',
        ]);
    }

    /**
     * @return array{0: User, 1: User, 2: TeacherAssignmentRecipient}
     */
    private function submittedRecipient(): array
    {
        [$teacher, $student] = $this->classroom();
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'ai_recite',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
            'due_at' => today()->addDays(3)->toDateString(),
            'recording_required' => false,
        ])->assertCreated()->json();
        $recipient = TeacherAssignmentRecipient::findOrFail($created['recipients'][0]['id']);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipient->id,
            'attempt_number' => 1,
            'accuracy_percent' => 90,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $recipient))->assertOk();

        return [$teacher, $student, $recipient->fresh()->load('assignment')];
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
            'is_institution_admin' => true,
        ]);
        $student = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $organisation->id,
        ]);
        OrganisationMembership::query()->create([
            'user_id' => $student->id,
            'organisation_id' => $organisation->id,
            'membership_role' => MembershipRole::Student->value,
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $teacher->id,
            'decided_at' => now(),
        ]);
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id, 'name' => 'Morning Halaqa']);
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