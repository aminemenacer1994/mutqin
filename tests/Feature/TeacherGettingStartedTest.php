<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use App\Support\TeacherGettingStarted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherGettingStartedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_dashboard_includes_getting_started_and_dismiss_persists(): void
    {
        [$teacher] = $this->managedClassroom();

        $this->actingAs($teacher)
            ->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('teacher-dashboard', false);

        $overview = $this->actingAs($teacher)->getJson(route('api.teacher.overview'))->assertOk();
        $overview->assertJsonPath('getting_started.progress', 0)
            ->assertJsonPath('getting_started.total', 3)
            ->assertJsonPath('getting_started.checklist_hidden', false)
            ->assertJsonPath('getting_started.next', 'students');

        $this->actingAs($teacher)
            ->patchJson('/api/teacher/onboarding', ['action' => 'hide_checklist'])
            ->assertOk()
            ->assertJsonPath('state.checklist_hidden', true);

        $this->assertTrue(TeacherGettingStarted::hidden($teacher->fresh()));

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('getting_started.checklist_hidden', true);
    }

    public function test_students_cannot_update_getting_started(): void
    {
        $student = User::factory()->create(['account_role' => AccountRole::Student->value]);

        $this->actingAs($student)
            ->patchJson('/api/teacher/onboarding', ['action' => 'hide_checklist'])
            ->assertForbidden();
    }

    /**
     * @return array{0: User, 1: LearningGroup}
     */
    private function managedClassroom(): array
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
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $teacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        return [$teacher, $group];
    }
}
