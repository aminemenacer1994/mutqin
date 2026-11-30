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
use App\Models\User;
use App\Services\Performance\StudentLearnerPerformanceService;
use App\Services\Performance\StudentPerformancePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StudentLearnerPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        Carbon::setTestNow('2026-11-20 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_progress_payload_includes_personal_performance_block(): void
    {
        [$teacher, $student] = $this->classroom();

        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $teacher->organisation_id,
            'activity' => 'hifz',
            'hifz_category' => 'sabaq',
            'due_at' => '2026-11-18 10:00:00',
        ]);
        TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $student->id,
            'status' => AssignmentStatus::Completed->value,
        ]);

        $payload = $this->actingAs($student)
            ->getJson(route('api.dashboard.progress', ['window' => 'week']))
            ->assertOk()
            ->json();

        $this->assertArrayHasKey('performance', $payload);
        $this->assertArrayHasKey('metric_definitions', $payload['performance']);
        $this->assertArrayHasKey('tracks', $payload['performance']);
        $this->assertArrayHasKey('sabaq', $payload['performance']['tracks']);
        $this->assertSame('automated', $payload['performance']['assessments']['ai_wording']['provenance']);
        $this->assertSame('teacher_verified', $payload['performance']['assessments']['teacher_verified']['provenance']);
        $this->assertArrayHasKey('actionable', $payload['performance']);
        $this->assertGreaterThanOrEqual(1, count($payload['performance']['actionable']));
        $this->assertSame(1, (int) ($payload['performance']['teacher_scope_count'] ?? 0));
        $this->assertArrayHasKey('improve', $payload);
        $this->assertArrayHasKey('corrected_mistakes', $payload['improve']);
    }

    public function test_custom_window_is_scoped_to_authenticated_student(): void
    {
        [$teacher, $student] = $this->classroom();
        $other = User::factory()->create(['account_role' => AccountRole::Student->value]);

        $service = app(StudentLearnerPerformanceService::class);
        $period = StudentPerformancePeriod::inclusive(
            Carbon::parse('2026-11-01')->startOfDay(),
            Carbon::parse('2026-11-19')->endOfDay(),
            'custom',
        );
        $self = $service->build($student, $period->from, $period->to, 'custom');
        $foreign = $service->build($other, $period->from, $period->to, 'custom');

        $this->assertSame(1, (int) ($self['teacher_scope_count'] ?? 0));
        $this->assertSame(0, (int) ($foreign['teacher_scope_count'] ?? 0));
        $this->assertStringNotContainsString('"student_id":'.(int) $other->id, json_encode($self));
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