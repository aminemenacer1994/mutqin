<?php

namespace Tests\Feature;

use App\Models\MemorisationWeakSpot;
use App\Models\User;
use App\Services\Billing\EntitlementService;
use App\Services\SpeechmaticsUsageCap;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class PlanFeatureGateAlignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_plan_hides_premium_weak_ayah_history_and_comparisons(): void
    {
        $user = User::factory()->create();
        MemorisationWeakSpot::query()->create([
            'user_id' => $user->id,
            'spot_type' => MemorisationWeakSpot::TYPE_AYAH,
            'surah_number' => 112,
            'ayah_number' => 1,
            'verse_key' => '112:1',
            'spot_key' => MemorisationWeakSpot::buildSpotKey(MemorisationWeakSpot::TYPE_AYAH, 112, 1),
            'status' => MemorisationWeakSpot::STATUS_ACTIVE,
            'severity' => 'high',
            'affected_attempt_count' => 2,
            'last_identified_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.weaknesses.mode', 'locked')
            ->assertJsonPath('data.weaknesses.items', [])
            ->assertJsonPath('data.ai_recite_stats.weakest_ayahs', [])
            ->assertJsonPath('data.ai_recite_stats.weak_areas_locked', true)
            ->assertJsonPath('data.daily_revision.weak_locked', true)
            ->assertJsonPath('data.daily_revision.weak_items', [])
            ->assertJsonPath('data.learning.comparable', null);

        $this->actingAs($user)
            ->getJson('/api/memorisation/history/dashboard')
            ->assertOk()
            ->assertJsonPath('weak_spots.mode', 'locked')
            ->assertJsonPath('weak_spots.active', 0)
            ->assertJsonPath('weak_spots.top', [])
            ->assertJsonPath('recent_comparisons', []);

        $this->actingAs($user)
            ->getJson('/api/ai-recite-attempts/stats')
            ->assertOk()
            ->assertJsonPath('stats.weakest_ayahs', [])
            ->assertJsonPath('stats.missed_words', [])
            ->assertJsonPath('stats.weak_areas_locked', true);
    }

    public function test_premium_unlocks_weak_ayahs_and_advanced_analytics_without_offline_audio(): void
    {
        $user = User::factory()->premium()->create();
        $entitlements = app(EntitlementService::class);

        $this->assertTrue($entitlements->can($user, 'weak_ayahs'));
        $this->assertTrue($entitlements->can($user, 'analytics.advanced'));
        $this->assertTrue($entitlements->can($user, 'word_by_word'));
        $this->assertTrue($entitlements->can($user, 'adaptive_assessment'));
        $this->assertFalse($entitlements->can($user, 'offline_audio'));
        $this->assertFalse($entitlements->can($user, 'practice_plan_retest'));
        $this->assertFalse($entitlements->can($user, 'achievements.all'));

        $this->actingAs($user)
            ->getJson('/api/entitlements')
            ->assertOk()
            ->assertJsonPath('entitlements.features.analytics', 'advanced')
            ->assertJsonPath('entitlements.features.weak_ayahs', true)
            ->assertJsonPath('entitlements.features.offline_audio', false)
            ->assertJsonPath('entitlements.features.adaptive_assessment', true)
            ->assertJsonPath('entitlements.features.practice_plan_retest', false);
    }

    public function test_premium_plus_unlocks_offline_audio_retest_and_all_achievements(): void
    {
        $user = User::factory()->pro()->create();
        $entitlements = app(EntitlementService::class);

        $this->assertTrue($entitlements->can($user, 'offline_audio'));
        $this->assertTrue($entitlements->can($user, 'practice_plan_retest'));
        $this->assertTrue($entitlements->can($user, 'achievements.all'));
        $this->assertNull($entitlements->decision($user, 'ai_assessment')['limit']);

        $this->actingAs($user)
            ->getJson('/api/entitlements')
            ->assertOk()
            ->assertJsonPath('entitlements.features.offline_audio', true)
            ->assertJsonPath('entitlements.features.practice_plan_retest', true)
            ->assertJsonPath('entitlements.features.achievements', 'all')
            ->assertJsonPath('entitlements.allowances.ai_checks_per_day', null);
    }

    public function test_super_admin_keeps_every_feature_open_with_unlimited_allowances(): void
    {
        config(['mutqin.admin_emails' => ['menacer72@gmail.com']]);
        $admin = User::factory()->admin()->create([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
            'subscription_tier' => 'free',
            'subscription_status' => 'free',
        ]);

        $entitlements = app(EntitlementService::class);
        foreach (['weak_ayahs', 'analytics.advanced', 'word_by_word', 'offline_audio', 'adaptive_assessment', 'practice_plan_retest', 'achievements.all', 'hifz_plan_write'] as $feature) {
            $decision = $entitlements->decision($admin, $feature);
            $this->assertTrue($decision['allowed'], $feature);
            $this->assertSame(EntitlementService::SOURCE_SUPER_ADMIN, $decision['source'], $feature);
        }

        $this->assertNull($entitlements->decision($admin, 'ai_assessment')['limit']);
        $this->assertTrue($entitlements->decision($admin, 'ai_assessment')['unlimited']);

        $this->actingAs($admin)
            ->getJson('/api/entitlements')
            ->assertOk()
            ->assertJsonPath('entitlements.override', 'super_admin')
            ->assertJsonPath('entitlements.upgrade_prompt', false)
            ->assertJsonPath('entitlements.features.offline_audio', true)
            ->assertJsonPath('entitlements.features.analytics', 'advanced')
            ->assertJsonPath('entitlements.allowances.ai_checks_per_day', null)
            ->assertJsonPath('entitlements.allowances.saved_sessions', null)
            ->assertJsonPath('entitlements.allowances.ayah_searches_per_day', null);

        $this->actingAs($admin)
            ->getJson('/api/dashboard')
            ->assertOk()
            ->assertJsonPath('data.weaknesses.mode', 'open')
            ->assertJsonPath('data.daily_revision.weak_locked', false);

        Cache::flush();
        config([
            'services.speechmatics.usage_cap.enabled' => true,
            'services.speechmatics.usage_cap.daily_user_token_mints' => 1,
            'services.speechmatics.usage_cap.daily_global_token_mints' => 50,
        ]);
        $cap = app(SpeechmaticsUsageCap::class);
        $cap->recordSuccessfulMint($admin->id);
        $cap->recordSuccessfulMint($admin->id);
        $this->assertTrue($cap->inspect($admin->id)['allowed']);
    }
}
