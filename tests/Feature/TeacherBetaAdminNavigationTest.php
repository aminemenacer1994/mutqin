<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Jobs\EnsureBetaDemoClassroomJob;
use App\Models\User;
use App\Support\TeacherBeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TeacherBetaAdminNavigationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake([EnsureBetaDemoClassroomJob::class]);
        $this->enableTeacherFeatures();
        config([
            'app.url' => 'https://beta.mutqin.ai',
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.admin_emails' => ['menacer72@gmail.com'],
            'mutqin.teacher_beta.admin_emails' => [],
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'beta.mutqin.ai', 'HTTPS' => 'on']);
    }

    public function test_existing_verified_owner_session_recovers_admin_navigation_and_beta_analytics(): void
    {
        $owner = User::factory()->create([
            'email' => 'Menacer72@gmail.com',
            'email_verified_at' => now(),
            'account_role' => AccountRole::Teacher->value,
            'is_admin' => false,
        ]);
        $password = $owner->password;

        $this->actingAs($owner)->get('/teacher')
            ->assertOk()
            ->assertSee('data-tour="nav-admin-dashboard"', false)
            ->assertSee('data-tour="nav-admin-bar"', false);

        $this->assertTrue(TeacherBeta::isBetaAdministrator($owner->fresh()));
        $this->assertSame($password, $owner->fresh()->password);
        $this->get('/admin/dashboard')->assertOk();
        $this->get('/admin/teacher-beta')->assertOk()->assertSee('admin-teacher-beta', false);
        $this->getJson('/api/admin/teacher-beta')->assertOk()->assertJsonStructure(['metrics', 'teachers']);
    }

    public function test_direct_admin_visit_recovers_the_existing_verified_owner_before_the_beta_gate(): void
    {
        $owner = User::factory()->create([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
            'account_role' => AccountRole::Individual->value,
            'is_admin' => false,
        ]);

        $this->actingAs($owner)->get('/admin/teacher-beta')->assertOk();
        $this->assertTrue(TeacherBeta::isBetaAdministrator($owner->fresh()));
        $this->assertSame(AccountRole::Individual, $owner->fresh()->account_role);
    }

    #[DataProvider('misconfiguredBetaAllowlists')]
    public function test_primary_operator_recovers_beta_admin_when_allowlists_drift(array $admins, array $betaAdmins): void
    {
        config(['mutqin.admin_emails' => $admins, 'mutqin.teacher_beta.admin_emails' => $betaAdmins]);
        $owner = User::factory()->create([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
            'account_role' => AccountRole::Teacher->value,
            'is_admin' => false,
        ]);

        $this->actingAs($owner)->get('/admin/teacher-beta')
            ->assertOk()
            ->assertSee('admin-teacher-beta', false);
        $this->assertTrue($owner->fresh()->hasPersistedAdminRole());
        $this->assertTrue(TeacherBeta::isBetaAdministrator($owner->fresh()));
    }

    public static function misconfiguredBetaAllowlists(): array
    {
        return [
            'owner removed from admin list' => [['other@example.com'], []],
            'owner removed from beta list' => [['menacer72@gmail.com'], ['other@example.com']],
            'empty admin list' => [[], []],
        ];
    }

    public function test_production_teacher_refresh_does_not_restore_the_owner_role(): void
    {
        config(['app.url' => 'https://mutqin.ai']);
        URL::forceRootUrl('https://mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'mutqin.ai', 'HTTPS' => 'on']);
        $owner = User::factory()->create([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
            'account_role' => AccountRole::Teacher->value,
            'is_admin' => false,
        ]);

        $this->actingAs($owner)->get('/teacher')->assertOk();
        $this->assertFalse($owner->fresh()->hasPersistedAdminRole());
        $this->get('/admin/dashboard')->assertForbidden();
    }

    #[DataProvider('ineligibleAccounts')]
    public function test_refresh_does_not_promote_ineligible_accounts(string $email, bool $verified, array $admins, array $betaAdmins): void
    {
        config(['mutqin.admin_emails' => $admins, 'mutqin.teacher_beta.admin_emails' => $betaAdmins]);
        $teacher = User::factory()->create([
            'email' => $email,
            'email_verified_at' => $verified ? now() : null,
            'account_role' => AccountRole::Teacher->value,
            'is_admin' => false,
        ]);

        $this->actingAs($teacher)->get('/teacher')->assertOk()
            ->assertDontSee('data-tour="nav-admin-dashboard"', false)
            ->assertDontSee('data-tour="nav-admin-bar"', false);
        $this->assertFalse($teacher->fresh()->hasPersistedAdminRole());
        $this->get('/admin/teacher-beta')->assertNotFound();
        $this->getJson('/api/admin/teacher-beta')->assertNotFound();
    }

    public function test_production_owner_sees_admin_and_is_sent_to_beta_analytics_until_the_proxy_is_configured(): void
    {
        $this->app['env'] = 'production';
        config([
            'app.url' => 'https://mutqin.ai',
            'mutqin.teacher_beta.enabled' => false,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.teacher_beta.analytics_token' => '',
            'mutqin.admin_emails' => ['menacer72@gmail.com'],
            'mutqin.admin_navigation_emails' => ['menacer72@gmail.com'],
        ]);
        URL::forceRootUrl('https://mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'mutqin.ai', 'HTTPS' => 'on']);

        $owner = User::factory()->admin()->create([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get('/')
            ->assertOk()
            ->assertSee('data-tour="nav-admin-bar"', false)
            ->assertSee('>Admin</strong>', false);

        $this->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('beta.mutqin.ai\\/admin\\/teacher-beta', false);

        $this->get('/admin/teacher-beta')
            ->assertRedirect('https://beta.mutqin.ai/admin/teacher-beta');
    }

    public function test_production_owner_loads_beta_analytics_on_mutqin_when_the_proxy_token_is_set(): void
    {
        $this->app['env'] = 'production';
        Http::fake([
            'https://beta.mutqin.ai/api/internal/teacher-beta' => Http::response([
                'metrics' => ['teachers' => 4],
                'teachers' => [],
            ]),
        ]);
        config([
            'app.url' => 'https://mutqin.ai',
            'mutqin.teacher_beta.enabled' => false,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.teacher_beta.analytics_token' => 'beta-analytics-secret',
            'mutqin.admin_emails' => ['menacer72@gmail.com'],
            'mutqin.admin_navigation_emails' => ['menacer72@gmail.com'],
        ]);
        URL::forceRootUrl('https://mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'mutqin.ai', 'HTTPS' => 'on']);

        $owner = User::factory()->admin()->create([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get('/admin/teacher-beta')
            ->assertOk()
            ->assertSee('admin-teacher-beta', false);

        $this->getJson('/api/admin/teacher-beta')
            ->assertOk()
            ->assertJsonPath('metrics.teachers', 4);

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://beta.mutqin.ai/api/internal/teacher-beta'
                && $request->hasHeader('X-Mutqin-Teacher-Beta-Analytics', 'beta-analytics-secret');
        });
    }

    public function test_internal_beta_analytics_requires_the_shared_token_on_the_beta_host(): void
    {
        config(['mutqin.teacher_beta.analytics_token' => 'beta-analytics-secret']);

        $this->getJson('/api/internal/teacher-beta')->assertNotFound();
        $this->withHeader('X-Mutqin-Teacher-Beta-Analytics', 'wrong')
            ->getJson('/api/internal/teacher-beta')
            ->assertNotFound();

        $this->withHeader('X-Mutqin-Teacher-Beta-Analytics', 'beta-analytics-secret')
            ->getJson('/api/internal/teacher-beta')
            ->assertOk()
            ->assertJsonStructure(['metrics', 'teachers']);
    }

    public static function ineligibleAccounts(): array
    {
        return [
            'ordinary teacher' => ['teacher@example.com', true, ['menacer72@gmail.com'], []],
            'unverified owner' => ['menacer72@gmail.com', false, ['menacer72@gmail.com'], []],
            'another allowlisted teacher' => ['other@example.com', true, ['other@example.com'], []],
        ];
    }
}
