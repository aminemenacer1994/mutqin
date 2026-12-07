<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Billing\EntitlementService;
use App\Services\DashboardService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class Phase3LearningFeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_offline_audio_grace_allows_playback_without_new_downloads(): void
    {
        config()->set('billing.offline_audio_grace_days', 7);

        $active = User::factory()->pro()->create();
        $withinGrace = User::factory()->create([
            'subscription_tier' => 'pro',
            'subscription_status' => 'canceled',
            'subscription_plan' => 'premium_plus_monthly',
            'subscription_current_period_ends_at' => now()->subDays(2),
        ]);
        $expired = User::factory()->create([
            'subscription_tier' => 'pro',
            'subscription_status' => 'canceled',
            'subscription_plan' => 'premium_plus_monthly',
            'subscription_current_period_ends_at' => now()->subDays(20),
        ]);

        $entitlements = app(EntitlementService::class);

        $activeSnapshot = $entitlements->snapshot($active);
        $this->assertTrue($activeSnapshot['features']['offline_audio']);
        $this->assertTrue($activeSnapshot['offline_audio_playback']);
        $this->assertNull($activeSnapshot['offline_audio_grace_until']);

        $graceSnapshot = $entitlements->snapshot($withinGrace);
        $this->assertFalse($graceSnapshot['features']['offline_audio']);
        $this->assertTrue($graceSnapshot['offline_audio_playback']);
        $this->assertNotNull($graceSnapshot['offline_audio_grace_until']);

        $expiredSnapshot = $entitlements->snapshot($expired);
        $this->assertFalse($expiredSnapshot['features']['offline_audio']);
        $this->assertFalse($expiredSnapshot['offline_audio_playback']);
        $this->assertNull($expiredSnapshot['offline_audio_grace_until']);
    }

    public function test_teacher_progress_reports_are_not_behind_personal_plan_gates(): void
    {
        $route = Route::getRoutes()->getByName('api.teacher.students.progress-reports.index');

        $this->assertNotNull($route);
        $middleware = implode(' ', $route->gatherMiddleware());
        $this->assertStringNotContainsString('plan:', $middleware);
        $this->assertStringNotContainsString('feature:', $middleware);
    }

    public function test_basic_analytics_is_available_on_the_free_plan(): void
    {
        $user = User::factory()->create();

        $payload = app(DashboardService::class)->build($user, 30);

        $this->assertSame('ai_wording', $payload['basic_analytics']['accuracy_basis']);
        $this->assertArrayHasKey('today_sessions', $payload['basic_analytics']);
        $this->assertArrayHasKey('total_sessions', $payload['basic_analytics']);
        $this->assertArrayHasKey('ai_wording_accuracy', $payload['basic_analytics']);
        $this->assertArrayHasKey('weekly_sessions', $payload['basic_analytics']);
        $this->assertArrayHasKey('memorised_ayahs', $payload['basic_analytics']);
        $this->assertFalse(app(EntitlementService::class)->can($user, 'analytics.advanced'));
        $this->assertTrue(app(EntitlementService::class)->can($user, 'analytics.basic'));
    }
}
