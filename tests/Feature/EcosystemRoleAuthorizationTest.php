<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\ParentGuardianPermission;
use App\Enums\ParentLinkStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\ParentStudentLink;
use App\Models\User;
use App\Services\Auth\UserRoleService;
use App\Services\Parent\ParentStudentLinkService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cross-role authorization matrix for the teacher / student / parent ecosystem.
 * Complements feature-specific suites; every assertion is server-side (API / platform switch).
 */
class EcosystemRoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        $this->enableParentFeatures();
    }

    public function test_platform_switch_cannot_select_roles_the_account_does_not_hold(): void
    {
        $learner = User::factory()->create([
            'account_role' => AccountRole::Individual->value,
        ]);

        $this->actingAs($learner)
            ->post(route('platform.switch'), ['platform' => 'teacher'])
            ->assertForbidden();

        $this->actingAs($learner)
            ->post(route('platform.switch'), ['platform' => 'parent'])
            ->assertForbidden();
    }

    public function test_supplemental_teacher_without_class_network_cannot_idor_student_records(): void
    {
        [$authorisedTeacher, $student] = $this->classroomPair();

        $loneTeacher = User::factory()->create([
            'account_role' => AccountRole::Individual->value,
            'organisation_id' => Organisation::factory()->create()->id,
        ]);
        app(UserRoleService::class)->grant($loneTeacher, AccountRole::Teacher);

        $this->actingAs($loneTeacher)
            ->getJson(route('api.teacher.students.show', $student))
            ->assertNotFound();

        $this->actingAs($loneTeacher)
            ->getJson(route('api.teacher.students', ['student_id' => $student->id]))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($authorisedTeacher)
            ->getJson(route('api.teacher.students.show', $student))
            ->assertOk();
    }

    public function test_dual_role_teacher_parent_scopes_teacher_and_parent_apis_independently(): void
    {
        [$teacherA, $childA] = $this->classroomPair();
        [$teacherB, $childB] = $this->classroomPair();

        app(UserRoleService::class)->grant($teacherB, AccountRole::Parent);

        $links = app(ParentStudentLinkService::class);
        $link = $links->request($teacherB, $childA, $teacherB, 'father');
        $links->approve($link, $childA, [
            ParentGuardianPermission::ViewProgress->value,
            ParentGuardianPermission::ViewAssignments->value,
        ]);

        $this->actingAs($teacherB)
            ->post(route('platform.switch'), ['platform' => 'parent'])
            ->assertRedirect(route('parent.dashboard'));

        $this->actingAs($teacherB)
            ->getJson(route('api.parent.children.show', $childA))
            ->assertOk();

        $this->actingAs($teacherB)
            ->getJson(route('api.parent.children.show', $childB))
            ->assertNotFound();

        $this->actingAs($teacherB)
            ->getJson(route('api.teacher.students.show', $childB))
            ->assertOk();

        $this->actingAs($teacherB)
            ->getJson(route('api.teacher.students.show', $childA))
            ->assertNotFound();
    }

    public function test_revoked_guardian_loses_child_apis_and_cannot_download_shared_reports(): void
    {
        [$teacher, $student, $parent] = $this->linkedFamily();

        $draft = $this->actingAs($teacher)
            ->postJson(route('api.teacher.students.progress-reports.store', $student), [
                'period_type' => 'week',
            ])
            ->assertCreated()
            ->json('report');

        $approved = $this->actingAs($teacher)
            ->postJson(route('api.teacher.progress-reports.approve', $draft['id']), [
                'share_with_parents' => true,
            ])
            ->assertOk()
            ->json('report');

        $this->actingAs($parent)
            ->get(route('api.parent.progress-reports.download', $approved['id']))
            ->assertOk();

        $link = ParentStudentLink::query()
            ->where('parent_user_id', $parent->id)
            ->where('student_user_id', $student->id)
            ->firstOrFail();

        app(ParentStudentLinkService::class)->revoke($link, $student, 'student_withdrew');

        $this->actingAs($parent->fresh())
            ->getJson(route('api.parent.children.show', $student))
            ->assertNotFound();

        $this->actingAs($parent->fresh())
            ->getJson(route('api.parent.children.assignments', $student))
            ->assertNotFound();

        $this->actingAs($parent->fresh())
            ->getJson(route('api.parent.progress-reports.show', $approved['id']))
            ->assertNotFound();

        $this->actingAs($parent->fresh())
            ->get(route('api.parent.progress-reports.download', $approved['id']))
            ->assertNotFound();
    }

    public function test_attendance_student_filter_returns_not_found_for_unauthorised_student(): void
    {
        [$teacher, $student] = $this->classroomPair();
        $foreignStudent = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => Organisation::factory()->create()->id,
        ]);

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.attendance', ['student_id' => $student->id]))
            ->assertOk();

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.attendance', ['student_id' => $foreignStudent->id]))
            ->assertNotFound();
    }

    public function test_disabled_ecosystem_flags_block_direct_teacher_and_parent_urls(): void
    {
        config([
            'mutqin.teacher_features_enabled' => false,
            'mutqin.parent_features_enabled' => false,
            'mutqin.learner_teacher_section_enabled' => false,
        ]);

        $teacher = User::factory()->create(['account_role' => AccountRole::Teacher->value]);
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);

        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))->assertNotFound();
        $this->actingAs($parent)->getJson(route('api.parent.shell'))->assertNotFound();
        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertNotFound();
        $this->actingAs($parent)->get(route('parent.dashboard'))->assertNotFound();
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function classroomPair(): array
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

    /**
     * @return array{0: User, 1: User, 2: User}
     */
    private function linkedFamily(): array
    {
        [$teacher, $student] = $this->classroomPair();
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        ParentStudentLink::factory()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $student->id,
            'status' => ParentLinkStatus::Approved->value,
            'permissions' => [
                ParentGuardianPermission::ViewProgress->value,
                ParentGuardianPermission::ViewAssignments->value,
            ],
        ]);

        return [$teacher, $student, $parent];
    }
}