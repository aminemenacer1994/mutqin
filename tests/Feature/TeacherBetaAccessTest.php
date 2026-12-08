<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Http\Middleware\EnsureFirstPartySpaRequestsAreStateful;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\User;
use App\Services\Auth\TeacherBetaInvitationService;
use App\Services\Auth\UserRoleService;
use App\Services\Organisations\GroupMembershipService;
use App\Support\TeacherBeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TeacherBetaAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_host_keeps_public_registration_and_the_student_platform(): void
    {
        $this->useHost('https://mutqin.ai', enabled: true);

        $this->get('/register')
            ->assertOk()
            ->assertSee(__('ui.create_account'), false);

        $this->get('/login')
            ->assertOk()
            ->assertSee('data-public-register="1"', false);

        $student = User::factory()->create([
            'account_role' => AccountRole::Student->value,
        ]);

        $this->actingAs($student)
            ->get('/memorisation')
            ->assertOk();

        $this->actingAs($student)
            ->post('/platform/switch', ['platform' => 'learner'])
            ->assertRedirect(route('memorisation'));
    }

    public function test_beta_host_stays_open_until_the_feature_flag_is_enabled(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => false,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'app.url' => 'https://beta.mutqin.ai',
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');

        $this->assertFalse(TeacherBeta::enforced());

        $this->get('/register')->assertOk();
    }

    public function test_beta_allows_teacher_registration_and_limits_guest_browsing(): void
    {
        $this->useBeta();
        config([
            'services.google.client_id' => '',
            'services.google.client_secret' => '',
        ]);

        $this->get('/')->assertRedirect(route('register'));

        $this->get('/login')
            ->assertOk()
            ->assertDontSee('data-public-register="1"', false)
            ->assertDontSee('id="account-role-teacher"', false)
            ->assertDontSee('id="account-role-student"', false)
            ->assertDontSee('id="account-role-parent"', false)
            ->assertDontSee('class="app-navbar-beta-badge"', false)
            ->assertDontSee('class="auth-google"', false)
            ->assertDontSee('data-ios-pwa-root', false)
            ->assertSee(__('ui.teacher_beta_login_notice'), false)
            ->assertDontSee('preview—not', false)
            ->assertDontSee('style="margin', false)
            ->assertSee(__('ui.create_account'), false);

        $this->get('/register')
            ->assertOk()
            ->assertSee(__('ui.teacher_beta_register_subtitle'), false)
            ->assertSee('name="account_role" value="teacher"', false);

        $this->post('/login/demo')->assertNotFound();
        $this->post('/auth/google/prepare', ['account_role' => 'student'])->assertNotFound();

        $this->post('/register', [
            'name' => 'Self Serve Teacher',
            'email' => 'self.teacher@school.test',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect(route('teacher.dashboard'));

        $teacher = User::query()->where('email', 'self.teacher@school.test')->firstOrFail();
        $this->assertTrue($teacher->isTeacher());
        $this->assertTrue(TeacherBeta::emailHasActiveInvitation('self.teacher@school.test'));
    }

    public function test_invited_teacher_receives_a_unique_password_and_the_teacher_role(): void
    {
        $this->useBeta();
        $service = app(TeacherBetaInvitationService::class);

        $existing = User::factory()->create([
            'email' => 'amina@school.test',
            'account_role' => AccountRole::Student->value,
        ]);
        app(UserRoleService::class)->grant($existing, AccountRole::Parent);

        $first = $service->invite('amina@school.test', 'Amina');
        $second = $service->invite('yusuf@school.test', 'Yusuf');

        $this->assertNotSame($first['password'], $second['password']);
        $this->assertTrue(Hash::check($first['password'], $first['user']->password));
        $this->assertTrue(Hash::check($second['password'], $second['user']->password));
        $this->assertFalse(Hash::check($first['password'], $second['user']->password));
        $this->assertDatabaseMissing('teacher_beta_invitations', ['email' => $first['password']]);

        $amina = $first['user']->fresh();
        $this->assertTrue($amina->isTeacher());
        $this->assertFalse($amina->isStudent());
        $this->assertFalse($amina->isParent());
        $this->assertSame('teacher', $amina->preferred_platform?->value);

        $rotated = $service->invite('amina@school.test', 'Amina');
        $this->assertNotSame($first['password'], $rotated['password']);
        $this->assertFalse(Hash::check($first['password'], $rotated['user']->password));
        $this->assertTrue($rotated['rotated']);
    }

    public function test_invite_command_runs_only_on_the_beta_environment(): void
    {
        $this->useHost('https://mutqin.ai', enabled: true);

        $this->artisan('mutqin:invite-teacher', ['email' => 'teacher@school.test'])
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);

        $this->useBeta();

        $this->artisan('mutqin:invite-teacher', [
            'email' => 'teacher@school.test',
            '--name' => 'Teacher',
        ])->expectsOutputToContain('Password:')->assertSuccessful();

        $teacher = User::query()->where('email', 'teacher@school.test')->firstOrFail();
        $this->assertTrue($teacher->isTeacher());
    }

    public function test_login_lands_on_the_teacher_dashboard_and_revoked_teachers_cannot_enter(): void
    {
        $this->useBeta();
        $service = app(TeacherBetaInvitationService::class);
        $invited = $service->invite('teacher@school.test', 'Teacher');

        $this->post('/login', [
            'email' => 'teacher@school.test',
            'password' => $invited['password'],
        ])->assertRedirect(route('teacher.dashboard'));

        $this->assertNotNull($invited['invitation']->fresh()->accepted_at);

        $this->actingAs($invited['user']->fresh())
            ->get('/teacher')
            ->assertOk();

        $this->post('/sign-out');

        $service->revoke('teacher@school.test');

        $this->post('/login', [
            'email' => 'teacher@school.test',
            'password' => $invited['password'],
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_uninvited_accounts_cannot_use_other_platforms_or_escalate(): void
    {
        $this->useBeta();
        $student = User::factory()->create([
            'email' => 'student@school.test',
            'account_role' => AccountRole::Student->value,
        ]);

        $this->post('/login', [
            'email' => 'student@school.test',
            'password' => 'password',
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();

        $this->actingAs($student)
            ->get('/memorisation')
            ->assertRedirect(route('login'));

        $this->actingAs($student)
            ->getJson('/api/me/support')
            ->assertForbidden();
    }

    public function test_invited_teacher_is_blocked_from_student_parent_institution_and_admin_surfaces(): void
    {
        $this->useBeta();
        $this->enableParentFeatures();

        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Teacher');
        $teacher = $invited['user']->fresh();
        $teacher->forceFill(['is_admin' => true])->save();

        $this->actingAs($teacher)->get('/memorisation')->assertNotFound();
        $this->actingAs($teacher)->get('/dashboard')->assertNotFound();
        $this->actingAs($teacher)->get('/hifz-examination')->assertNotFound();
        $this->actingAs($teacher)->get('/parent')->assertNotFound();
        $this->actingAs($teacher)->get('/onboarding/connections')->assertNotFound();
        $this->actingAs($teacher)->get('/preview/students')->assertNotFound();
        $this->actingAs($teacher)->get('/admin/dashboard')->assertNotFound();
        $this->actingAs($teacher)->getJson('/api/dashboard')->assertNotFound();
        $this->actingAs($teacher)->getJson('/api/me/assignments')->assertNotFound();
        $this->actingAs($teacher)->getJson('/api/parent/shell')->assertNotFound();
        $this->actingAs($teacher)->getJson('/api/admin/dashboard')->assertNotFound();
        $this->actingAs($teacher)->getJson('/api/organisations/active/institution')->assertNotFound();

        $this->actingAs($teacher)
            ->post('/platform/switch', ['platform' => 'learner'])
            ->assertForbidden();

        $this->actingAs($teacher)
            ->post('/platform/switch', ['platform' => 'parent'])
            ->assertForbidden();

        config(['mutqin.teacher_beta.enabled' => false]);

        $this->actingAs($teacher->fresh())
            ->getJson('/api/organisations/active/institution')
            ->assertOk()
            ->assertJsonPath('organisation', null);
    }

    public function test_authorised_beta_administrator_can_open_admin_but_not_other_platforms(): void
    {
        $this->useBeta();
        config([
            'mutqin.admin_emails' => ['ops@mutqin.ai', 'other-admin@mutqin.ai'],
            'mutqin.teacher_beta.admin_emails' => ['ops@mutqin.ai'],
        ]);
        $this->enableParentFeatures();

        $admin = User::factory()->admin()->create([
            'email' => 'ops@mutqin.ai',
            'email_verified_at' => now(),
        ]);

        $this->assertTrue(TeacherBeta::isBetaAdministrator($admin));

        $this->actingAs($admin)->get('/admin/dashboard')->assertOk();
        $this->actingAs($admin)->getJson('/api/admin/dashboard')->assertOk();
        $this->actingAs($admin)->get('/memorisation')->assertNotFound();
        $this->actingAs($admin)->get('/parent')->assertNotFound();
        $this->actingAs($admin)->getJson('/api/organisations/active/institution')->assertNotFound();

        $otherAdmin = User::factory()->admin()->create([
            'email' => 'other-admin@mutqin.ai',
            'email_verified_at' => now(),
        ]);

        $this->assertTrue($otherAdmin->isAdmin());
        $this->assertFalse(TeacherBeta::isBetaAdministrator($otherAdmin));

        $this->actingAs($otherAdmin)
            ->get('/admin/dashboard')
            ->assertRedirect(route('login'));
    }

    public function test_beta_teachers_cannot_issue_class_invite_codes(): void
    {
        $this->useBeta();
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Teacher');
        $teacher = $invited['user']->fresh();
        $organisation = Organisation::factory()->create();
        $teacher->forceFill(['organisation_id' => $organisation->id])->save();
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
        app(GroupMembershipService::class)->joinAsTeacher($teacher, $group);

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.groups.invitations.store', $group))
            ->assertNotFound();
    }

    public function test_laravel_cloud_host_redirects_to_the_beta_domain(): void
    {
        $this->useBeta();

        $this->get('https://betamutqinai-production-wwdqne.laravel.cloud/')
            ->assertRedirect('https://beta.mutqin.ai/');
    }

    public function test_beta_onboarding_walks_through_spotlight_steps(): void
    {
        $this->useBeta();
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Amina');
        $teacher = $invited['user']->fresh();

        $this->actingAs($teacher);

        $this->get(route('teacher.onboarding'))
            ->assertRedirect(route('teacher.dashboard'));

        $this->post(route('teacher.onboarding.update'), ['action' => 'spotlight_next'])
            ->assertRedirect(route('teacher.onboarding'));

        $this->assertSame('1', $teacher->fresh()->teacher_onboarding['preferences']['beta_spotlight_step']);

        $this->get(route('teacher.onboarding'))
            ->assertRedirect(route('teacher.dashboard'));

        $this->post(route('teacher.onboarding.update'), ['action' => 'spotlight_back'])
            ->assertRedirect(route('teacher.onboarding'));

        $this->assertSame('0', $teacher->fresh()->teacher_onboarding['preferences']['beta_spotlight_step']);

        $this->post(route('teacher.onboarding.update'), ['action' => 'spotlight_finish'])
            ->assertRedirect(route('teacher.dashboard'));

        $this->assertSame('completed', $teacher->fresh()->teacher_onboarding['status']);
        $this->assertSame(5, \App\Models\User::query()->where('account_role', AccountRole::Student->value)->count());
    }

    public function test_beta_invite_no_longer_uses_personal_tokens(): void
    {
        $this->useBeta();
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Ahmed');

        $this->assertNull($invited['invite_token']);
        $this->assertSame(route('register'), $invited['invite_url']);
        $this->get('/invite/teacher/missing-token')->assertNotFound();
    }

    public function test_beta_robots_txt_blocks_all_crawling(): void
    {
        $this->useBeta();

        $body = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringContainsString('Disallow: /', $body);
        $this->assertStringNotContainsString('Sitemap:', $body);
    }

    public function test_beta_teacher_guardian_message_apis_require_parent_features(): void
    {
        $this->useBeta();
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Teacher');
        $teacher = $invited['user']->fresh();
        $organisation = Organisation::factory()->create();
        $teacher->forceFill(['organisation_id' => $organisation->id])->save();
        $student = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $organisation->id,
        ]);

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.guardian-messages', $student))
            ->assertNotFound();

        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.students.guardian-messages.store', $student), [
                'parent_id' => $parent->id,
                'body' => 'Hello parent',
            ])
            ->assertNotFound();
    }

    public function test_beta_sample_students_land_in_the_teacher_class(): void
    {
        $this->useBeta();
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Teacher');

        $this->actingAs($invited['user']->fresh())
            ->post(route('teacher.onboarding.update'), [
                'action' => 'spotlight_finish',
            ])
            ->assertRedirect(route('teacher.dashboard'));

        $teacher = $invited['user']->fresh();
        $this->assertNotNull($teacher->organisation_id);
        $this->assertSame(5, \App\Models\User::query()->where('account_role', AccountRole::Student->value)->count());
        $this->assertSame('1', $teacher->teacher_onboarding['preferences']['beta_demo_seeded']);
        $this->assertGreaterThan(0, \App\Models\TeacherAssignment::query()->where('teacher_id', $teacher->id)->count());

        $this->get('/teacher')
            ->assertOk()
            ->assertSee('beta_checklist', false)
            ->assertSee('"id":"student"', false);

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'spotlight_finish',
        ])->assertRedirect(route('teacher.dashboard'));

        $this->assertSame(5, \App\Models\User::query()->where('account_role', AccountRole::Student->value)->count());
    }

    public function test_self_registered_teacher_can_open_the_workspace_overview(): void
    {
        $this->useBeta();

        $this->post('/register', [
            'name' => 'Workspace Teacher',
            'email' => 'workspace.teacher@school.test',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect(route('teacher.dashboard'));

        $this->post(route('teacher.onboarding.update'), ['action' => 'dismiss'])
            ->assertRedirect(route('teacher.dashboard'));

        $this->get('/teacher')->assertOk();

        $this->getJson(route('api.teacher.overview'))->assertOk();
    }

    public function test_teachers_cannot_read_each_others_students(): void
    {
        $this->useBeta();
        $service = app(TeacherBetaInvitationService::class);
        $memberships = app(GroupMembershipService::class);

        $first = $service->invite('teacher.a@school.test', 'Teacher A');
        $second = $service->invite('teacher.b@school.test', 'Teacher B');

        $organisationA = Organisation::factory()->create();
        $organisationB = Organisation::factory()->create();
        $teacherA = $first['user']->fresh();
        $teacherB = $second['user']->fresh();
        $teacherA->forceFill(['organisation_id' => $organisationA->id])->save();
        $teacherB->forceFill(['organisation_id' => $organisationB->id])->save();

        $student = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $organisationA->id,
        ]);
        $group = LearningGroup::factory()->create(['organisation_id' => $organisationA->id]);
        $memberships->joinAsTeacher($teacherA->fresh(), $group);
        $membership = $memberships->requestJoin($student, $group);
        $memberships->grantAnalyticsConsent($student, $membership->fresh());

        $this->actingAs($teacherA->fresh())
            ->postJson(route('api.teacher.memberships.approve', $membership))
            ->assertOk();

        $this->actingAs($teacherA->fresh())
            ->getJson(route('api.teacher.students.show', $student))
            ->assertOk();

        $this->actingAs($teacherB->fresh())
            ->getJson(route('api.teacher.students.show', $student))
            ->assertNotFound();
    }

    public function test_same_origin_overview_authenticates_without_a_referer(): void
    {
        $sameOrigin = Request::create('https://beta.mutqin.ai/api/teacher/overview', 'GET', ['days' => 30]);
        $sameOrigin->headers->set('Sec-Fetch-Site', 'same-origin');
        $this->assertTrue(EnsureFirstPartySpaRequestsAreStateful::fromFrontend($sameOrigin));

        $crossSite = Request::create('https://beta.mutqin.ai/api/teacher/overview', 'GET');
        $crossSite->headers->set('Sec-Fetch-Site', 'cross-site');
        $crossSite->headers->set('Origin', 'https://evil.example');
        $crossSite->headers->set('Referer', 'https://evil.example/');
        $this->assertFalse(EnsureFirstPartySpaRequestsAreStateful::fromFrontend($crossSite));

        $this->useBeta();
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Amina');

        $this->post('/login', [
            'email' => 'teacher@school.test',
            'password' => $invited['password'],
        ])->assertRedirect(route('teacher.dashboard'));

        // The login request leaves the user on the guard. Forget that cache so
        // the next call is authenticated only if the session cookie is read.
        $this->app['auth']->forgetGuards();

        $this->withHeaders([
            'Sec-Fetch-Site' => 'same-origin',
            'Referer' => '',
            'Origin' => '',
        ])->getJson('/api/teacher/overview?days=30')->assertOk();

        $teacher = $invited['user']->fresh();
        $this->assertNotNull($teacher->organisation_id);
    }

    public function test_beta_setup_saves_preferences_and_resumes(): void
    {
        $this->useBeta();
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Amina');

        $this->actingAs($invited['user']->fresh())
            ->postJson(route('teacher.beta.preferences.update'), [
                'teaching_context' => 'independent',
                'classroom_size' => '1_10',
                'learning_focus' => ['hifz', 'nazra'],
            ])
            ->assertOk()
            ->assertJsonPath('checklist.preferences.teaching_context', 'independent')
            ->assertJsonPath('checklist.setup.step', 'students')
            ->assertJsonPath('checklist.setup.welcome', false);

        $this->actingAs($invited['user']->fresh())
            ->postJson(route('teacher.beta.setup'), ['action' => 'skip_students'])
            ->assertOk()
            ->assertJsonPath('checklist.setup.step', 'explore');

        $this->actingAs($invited['user']->fresh())
            ->postJson(route('teacher.beta.preferences.update'), [
                'teaching_context' => 'tutor',
                'classroom_size' => '11_30',
                'learning_focus' => ['tajweed'],
                'stay' => true,
            ])
            ->assertOk()
            ->assertJsonPath('checklist.preferences.teaching_context', 'tutor')
            ->assertJsonPath('checklist.preferences.classroom_size', '11_30')
            ->assertJsonPath('checklist.setup.step', 'explore');

        $this->actingAs($invited['user']->fresh())
            ->postJson(route('teacher.beta.tour'), [
                'status' => 'paused',
                'step' => 2,
                'version' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('checklist.tour.status', 'paused')
            ->assertJsonPath('checklist.tour.step', 2);
    }

    public function test_beta_blocks_real_student_file_import_until_enabled(): void
    {
        $this->useBeta();
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Amina');
        $teacher = app(TeacherBetaInvitationService::class)->ensurePersonalClassroom($invited['user']->fresh());
        $group = LearningGroup::query()->where('organisation_id', $teacher->organisation_id)->firstOrFail();

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.groups.imports.store', $group), [
                'files' => [
                    UploadedFile::fake()->createWithContent('roster.csv', "email,name\nsara@example.test,Sara Ahmed\n"),
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('files');

        $this->assertDatabaseMissing('users', ['email' => 'sara@example.test']);
    }

    private function useBeta(): void
    {
        $this->useHost('https://beta.mutqin.ai', enabled: true);
    }

    private function useHost(string $appUrl, bool $enabled): void
    {
        config([
            'mutqin.teacher_beta.enabled' => $enabled,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'app.url' => $appUrl,
        ]);
        URL::forceRootUrl($appUrl);
        $this->enableTeacherFeatures();
    }
}
