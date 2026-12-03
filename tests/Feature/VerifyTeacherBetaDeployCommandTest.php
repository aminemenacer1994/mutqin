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
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');

        $this->assertTrue(TeacherBeta::provisioningEnabled());

        $this->artisan('mutqin:verify-teacher-beta-deploy')
            ->assertSuccessful();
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