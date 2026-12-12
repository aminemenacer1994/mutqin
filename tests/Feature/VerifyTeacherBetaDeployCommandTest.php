<?php

namespace Tests\Feature;

use App\Support\TeacherBeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class VerifyTeacherBetaDeployCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_verify_passes_when_beta_hosts_are_aligned(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.teacher_beta.billing_disabled' => true,
            'mutqin.teacher_features_enabled' => true,
            'mutqin.parent_features_enabled' => false,
            'mutqin.domains.marketing_host' => 'beta.mutqin.ai',
            'mutqin.domains.app_host' => 'beta.mutqin.ai',
            'app.url' => 'https://beta.mutqin.ai',
            'session.driver' => 'database',
            'session.secure' => true,
            'session.domain' => null,
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');

        $this->assertTrue(TeacherBeta::provisioningEnabled());

        $this->artisan('mutqin:verify-teacher-beta-deploy')
            ->assertSuccessful();
    }

    public function test_verify_rejects_ephemeral_sessions_and_wrong_cookie_scope(): void
    {
        config([
            'session.driver' => 'file',
            'session.path' => '/teacher',
            'session.domain' => '.mutqin.ai',
        ]);
        $this->artisan('mutqin:verify-teacher-beta-deploy')
            ->expectsOutput('Use shared database or Redis sessions on Laravel Cloud.')
            ->expectsOutput('SESSION_DOMAIN must be unset (host-only) or beta.mutqin.ai.')
            ->expectsOutput('SESSION_PATH must be / so API calls receive the login cookie.')
            ->assertFailed();
    }

    public function test_verify_fails_when_demo_login_is_enabled(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.teacher_beta.billing_disabled' => true,
            'mutqin.teacher_features_enabled' => true,
            'mutqin.parent_features_enabled' => false,
            'mutqin.domains.marketing_host' => 'beta.mutqin.ai',
            'mutqin.domains.app_host' => 'beta.mutqin.ai',
            'app.url' => 'https://beta.mutqin.ai',
            'session.driver' => 'database',
            'session.secure' => true,
            'session.domain' => null,
            'app.show_demo_accounts' => true,
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');

        $this->artisan('mutqin:verify-teacher-beta-deploy')
            ->assertFailed();
    }

    public function test_verify_fails_when_app_url_does_not_match_beta_host(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'app.url' => 'https://betamutqinai-production-wwdqne.laravel.cloud',
        ]);
        URL::forceRootUrl('https://betamutqinai-production-wwdqne.laravel.cloud');

        $this->artisan('mutqin:verify-teacher-beta-deploy')
            ->assertFailed();
    }
}
