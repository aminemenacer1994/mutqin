<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Http\Middleware\EnsureFirstPartySpaRequestsAreStateful;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\User;
use App\Services\Organisations\GroupMembershipService;
use App\Services\Auth\TeacherBetaAccountService;
use App\Support\TeacherBeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesBetaTeachers;
use Tests\TestCase;

class TeacherBetaAccessTest extends TestCase
{
    use CreatesBetaTeachers;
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

    public function test_deployed_beta_host_only_exposes_register_login_and_teacher_navigation(): void
    {
        $this->app['env'] = 'production';
        $this->useHost('https://beta.mutqin.ai', enabled: true);
        $this->withServerVariables(['HTTP_HOST' => 'beta.mutqin.ai', 'HTTPS' => 'on']);
        $betaRequest = Request::create('https://beta.mutqin.ai/', 'GET');

        $this->assertTrue(TeacherBeta::enabled());
        $this->assertTrue(TeacherBeta::enforced($betaRequest));

        $this->get('/')->assertRedirect(route('register'));
        $this->get('/pricing')->assertRedirect(route('login'));
        $this->get('/login')
            ->assertOk()
            ->assertDontSee('data-public-register="1"', false)
            ->assertSee(__('ui.teacher_beta_login_notice'), false);
        $this->get('/register')
            ->assertOk()
            ->assertSee(__('ui.teacher_beta_register_subtitle'), false)
            ->assertSee('name="account_role" value="teacher"', false);

        $this->get('/robots.txt')
            ->assertOk()
            ->assertSee("Disallow: /\n", false)
            ->assertDontSee("Allow: /\n", false);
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

        $this->followingRedirects()
            ->post('/register', [
                'name' => 'Self Serve Teacher',
                'email' => 'self.teacher@school.test',
                'password' => 'secret-pass-1',
                'password_confirmation' => 'secret-pass-1',
            ])
            ->assertOk()
            ->assertSee('teacher-dashboard', false);

        $teacher = User::query()->where('email', 'self.teacher@school.test')->firstOrFail();
        $this->assertNotNull($teacher->last_login_at);
        $this->assertNull($teacher->last_active_at);
        $this->assertTrue($teacher->isTeacher());
        $this->assertTrue(TeacherBeta::allows($teacher));
        $this->assertNotNull($teacher->organisation_id);
        $onboarding = \App\Support\BetaTeacherOnboarding::state($teacher->fresh());
        $this->assertTrue($onboarding['completed']);
        $this->assertSame('pending', $onboarding['tour']['status']);
        $this->assertGreaterThan(0, User::query()->where('email', 'like', '%@students.beta.mutqin.test')->count());
    }

    public function test_login_lands_on_the_teacher_dashboard(): void
    {
        $this->useBeta();
        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher');

        $this->post('/login', [
            'email' => 'teacher@school.test',
            'password' => $teacher['password'],
        ])->assertRedirect(route('teacher.dashboard'));

        $this->actingAs($teacher['user']->fresh())
            ->get('/teacher')
            ->assertOk()
            ->assertSee('teacher-dashboard', false)
            ->assertDontSee('<a class="nav-link nav-link-home', false)
            ->assertDontSee('<a class="nav-link nav-link-memorisation', false);

        $this->actingAs($teacher['user']->fresh())
            ->get('/preview')
            ->assertOk()
            ->assertSee('mutqin20-landing', false);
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
            ->assertNotFound();
    }

    public function test_invited_teacher_is_blocked_from_student_parent_institution_and_admin_surfaces(): void
    {
        $this->useBeta();
        $this->enableParentFeatures();

        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher', withClassroom: false)['user']->fresh();
        $teacher->forceFill(['is_admin' => true])->save();

        $this->actingAs($teacher)->get('/memorisation')->assertNotFound();
        $this->actingAs($teacher)->get('/dashboard')->assertNotFound();
        $this->actingAs($teacher)->get('/hifz-examination')->assertNotFound();
        $this->actingAs($teacher)->get('/parent')->assertNotFound();
        $this->actingAs($teacher)->get('/onboarding/connections')->assertNotFound();
        $this->actingAs($teacher)->get('/preview')
            ->assertOk()
            ->assertSee('mutqin20-landing', false)
            ->assertSee(route('teacher.dashboard'), false)
            ->assertDontSee('<a class="nav-link nav-link-memorisation', false);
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

    public function test_beta_administrator_gets_isolated_teacher_workspace_without_changing_primary_role(): void
    {
        $this->useBeta();
        config(['mutqin.admin_emails' => ['menacer72@gmail.com']]);

        $admin = User::factory()->admin()->create([
            'email' => 'menacer72@gmail.com',
            'name' => 'Amine Menacer',
            'account_role' => AccountRole::Individual->value,
            'email_verified_at' => now(),
        ]);

        $this->assertTrue(TeacherBeta::isBetaAdministrator($admin));
        $this->assertFalse($admin->isTeacher());

        $synced = app(TeacherBetaAccountService::class)->syncBetaAdministrator($admin);

        $this->assertSame(AccountRole::Individual->value, $synced->account_role->value);
        $this->assertTrue($synced->isTeacher());
        $this->assertNotNull($synced->organisation_id);
        $this->assertTrue(TeacherBeta::countsAsProgramTeacher($synced));

        $this->actingAs($synced)->get('/teacher')->assertOk();
    }

    public function test_beta_teachers_cannot_issue_class_invite_codes(): void
    {
        $this->useBeta();
        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher')['user']->fresh();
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

    public function test_beta_teachers_land_on_workspace_without_setup_gate(): void
    {
        $this->useBeta();
        $teacher = $this->betaTeacher('teacher@school.test', 'Amina')['user']->fresh();
        $this->actingAs($teacher)->get('/teacher')->assertOk()->assertSee('teacher-dashboard', false);
        $this->get('/teacher/onboarding')->assertRedirect(route('teacher.dashboard'));
        $this->assertNotNull($teacher->fresh()->organisation_id);
    }

    public function test_teacher_invite_links_are_gone(): void
    {
        $this->useBeta();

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
        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher')['user']->fresh();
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

    public function test_self_registered_teacher_can_open_the_workspace_overview(): void
    {
        $this->useBeta();

        $this->post('/register', [
            'name' => 'Workspace Teacher',
            'email' => 'workspace.teacher@school.test',
            'password' => 'secret-pass-1',
            'password_confirmation' => 'secret-pass-1',
        ])->assertRedirect(route('teacher.dashboard'));

        $this->get('/teacher')->assertOk()->assertSee('teacher-dashboard', false);

        $this->getJson(route('api.teacher.overview'))->assertOk();
    }

    public function test_teachers_cannot_read_each_others_students(): void
    {
        $this->useBeta();
        $memberships = app(GroupMembershipService::class);

        $first = $this->betaTeacher('teacher.a@school.test', 'Teacher A');
        $second = $this->betaTeacher('teacher.b@school.test', 'Teacher B');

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
        $invited = $this->betaTeacher('teacher@school.test', 'Amina');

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

    public function test_untrusted_sibling_and_cookie_alone_do_not_enable_session_auth(): void
    {
        config(['sanctum.stateful' => ['beta.mutqin.ai']]);
        foreach (['same-site', '', 'none', 'cross-site'] as $site) {
            $request = Request::create('https://beta.mutqin.ai/api/teacher/overview', 'GET', [], [config('session.cookie') => 'untrusted']);
            $request->headers->set('Sec-Fetch-Site', $site);
            $request->headers->set('Referer', 'https://untrusted.mutqin.ai/');
            $this->assertFalse(EnsureFirstPartySpaRequestsAreStateful::fromFrontend($request));
        }
    }

    public function test_beta_blocks_real_student_file_import_until_enabled(): void
    {
        $this->useBeta();
        $teacher = $this->betaTeacher('teacher@school.test', 'Amina')['user']->fresh();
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
