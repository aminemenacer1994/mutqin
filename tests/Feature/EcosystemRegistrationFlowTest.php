<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\ParentLinkStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\ParentStudentLink;
use App\Models\User;
use App\Services\Organisations\LearningGroupInvitationService;
use App\Support\AuthRedirect;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EcosystemRegistrationFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        $this->enableParentFeatures();
    }

    public function test_register_page_offers_ecosystem_role_picker_when_features_enabled(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('data-show-purpose="1"', false)
            ->assertSee('id="account-role-student"', false)
            ->assertSee('id="account-role-teacher"', false)
            ->assertSee('id="account-role-parent"', false)
            ->assertSee('data-register-step="purpose"', false);
    }

    public function test_new_student_is_steered_into_connect_then_can_join_class_and_link_parent(): void
    {
        [$classCode, $student] = $this->prepareClassInvite();

        $this->assertSame(
            route('onboarding.connections', absolute: false),
            AuthRedirect::path($student, justRegistered: true),
        );

        $this->actingAs($student)
            ->patchJson(route('api.onboarding.connections.update'), [
                'step' => 'class',
                'invite_code' => $classCode,
            ])
            ->assertOk();

        $student = $student->fresh();
        $this->assertTrue($student->isStudent());
        $this->assertGreaterThan(0, GroupMembership::query()->where('user_id', $student->id)->count());

        $parent = User::factory()->create([
            'account_role' => AccountRole::Parent->value,
        ]);

        $codeResponse = $this->actingAs($parent)
            ->postJson(route('api.parent.link-codes.store'))
            ->assertCreated();

        $plain = $codeResponse->json('code');
        $this->assertIsString($plain);

        $this->actingAs($student)
            ->patchJson(route('api.onboarding.connections.update'), [
                'step' => 'parent',
                'parent_link_code' => $plain,
            ])
            ->assertOk();

        $this->assertTrue(
            ParentStudentLink::query()
                ->where('parent_user_id', $parent->id)
                ->where('student_user_id', $student->id)
                ->where('status', ParentLinkStatus::Approved->value)
                ->exists(),
        );
    }

    public function test_new_parent_is_steered_into_connect_after_signup(): void
    {
        $this->post(route('register'), [
            'name' => 'Parent New',
            'email' => 'parent-new-flow@example.com',
            'password' => 'secret12',
            'password_confirmation' => 'secret12',
            'account_role' => 'parent',
        ])->assertRedirect(route('onboarding.connections'));

        $parent = User::where('email', 'parent-new-flow@example.com')->firstOrFail();
        $this->assertTrue($parent->isParent());
        $this->assertSame('parent', $parent->connectionOnboardingState()['role']);
    }

    /**
     * @return array{0: string, 1: User}
     */
    private function prepareClassInvite(): array
    {
        $organisation = Organisation::factory()->create();
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
        ]);

        GroupMembership::factory()->create([
            'user_id' => $teacher->id,
            'learning_group_id' => $group->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        $issued = app(LearningGroupInvitationService::class)->issue($teacher, $group);

        $this->post(route('register'), [
            'name' => 'Student New',
            'email' => 'student-new-flow@example.com',
            'password' => 'secret12',
            'password_confirmation' => 'secret12',
            'account_role' => 'student',
        ])->assertRedirect(route('onboarding.connections'));

        $student = User::where('email', 'student-new-flow@example.com')->firstOrFail();
        $this->assertTrue($student->isStudent());
        $this->assertSame('student', $student->connectionOnboardingState()['role']);

        return [$issued['code'], $student];
    }
}