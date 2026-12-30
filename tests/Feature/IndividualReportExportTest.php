<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Billing\EntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndividualReportExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_user_is_denied_advanced_export(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('api.learning.individual-reports.export', [
                'type' => 'advanced_analytics',
                'format' => 'pdf',
                'range' => 'month',
            ]))
            ->assertForbidden();
    }

    public function test_free_user_can_download_basic_analytics_pdf(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('api.learning.individual-reports.export', [
                'type' => 'basic_analytics',
                'format' => 'pdf',
                'range' => 'month',
            ]));

        $response->assertOk();
        $response->assertDownload();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('mutqin-basic-analytics', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_free_user_can_download_basic_analytics_pdf_for_all_time(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)
            ->get(route('api.learning.individual-reports.export', [
                'type' => 'basic_analytics',
                'format' => 'pdf',
                'range' => 'all',
            ]));

        $response->assertOk();
        $response->assertDownload();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
    }

    public function test_premium_user_can_download_advanced_analytics_pdf_for_all_time(): void
    {
        $user = User::factory()->premium()->create();

        $response = $this->actingAs($user)
            ->get(route('api.learning.individual-reports.export', [
                'type' => 'advanced_analytics',
                'format' => 'pdf',
                'range' => 'all',
            ]));

        $response->assertOk();
        $response->assertDownload();
    }

    public function test_snapshot_exposes_report_entitlements(): void
    {
        $free = User::factory()->create();
        $premium = User::factory()->premium()->create();
        $plus = User::factory()->pro()->create();
        $entitlements = app(EntitlementService::class);

        $this->assertTrue($entitlements->snapshot($free)['features']['reports']['basic_pdf']);
        $this->assertFalse($entitlements->snapshot($free)['features']['reports']['advanced_pdf']);

        $this->assertTrue($entitlements->snapshot($premium)['features']['reports']['advanced_pdf']);
        $this->assertTrue($entitlements->snapshot($premium)['features']['reports']['csv']);
        $this->assertFalse($entitlements->snapshot($premium)['features']['reports']['achievements_all']);

        $this->assertTrue($entitlements->snapshot($plus)['features']['reports']['achievements_all']);
    }

    public function test_super_admin_union_includes_all_report_features(): void
    {
        config(['mutqin.admin_emails' => ['menacer72@gmail.com']]);

        $admin = User::factory()->admin()->create([
            'email' => 'menacer72@gmail.com',
            'subscription_tier' => 'free',
        ]);

        $reports = app(EntitlementService::class)->snapshot($admin)['features']['reports'];
        $this->assertTrue($reports['basic_pdf']);
        $this->assertTrue($reports['advanced_pdf']);
        $this->assertTrue($reports['csv']);
        $this->assertTrue($reports['complete_progress']);
        $this->assertTrue($reports['achievements_all']);
    }
}