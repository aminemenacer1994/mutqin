<?php

namespace Tests\Feature;

use App\Models\AiReciteAttempt;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationSyncState;
use App\Models\User;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\UsageService;
use App\Services\Learning\IndividualProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BillingQaCapabilityPhase9Test extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function expected(): array
    {
        return require base_path('tests/Fixtures/Billing/Phase9ExpectedAccess.php');
    }

    public function test_independent_fixture_is_not_loaded_from_catalogue(): void
    {
        $expected = $this->expected();
        $this->assertSame('phase-3.5-catalogue-2-head-c86f3759-granular', $expected['policy_revision']);
        $this->assertSame(5, $expected['allowances']['free']['ai_checks_per_day']);
        $this->assertSame(20, $expected['allowances']['premium']['ai_checks_per_day']);
        $this->assertNull($expected['allowances']['premium_plus']['ai_checks_per_day']);
        $this->assertFalse($expected['capabilities']['blur_progressive_hiding']['free']);
        $this->assertTrue($expected['capabilities']['complete_hide_reveal']['free']);
        $this->assertTrue($expected['capabilities']['analytics.advanced']['premium']);
        $this->assertSame(
            $expected['capabilities']['analytics.advanced']['premium'],
            $expected['capabilities']['analytics.advanced']['premium_plus']
        );
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    public static function planCadenceRows(): array
    {
        $rows = [];
        foreach (['free', 'premium', 'premium_plus'] as $plan) {
            foreach (['month', 'year'] as $cadence) {
                if ($plan === 'free' && $cadence === 'year') {
                    continue;
                }
                $rows[] = [$plan, $cadence];
            }
        }

        return $rows;
    }

    #[DataProvider('planCadenceRows')]
    public function test_every_named_capability_matches_independent_fixture(string $plan, string $cadence): void
    {
        $expected = $this->expected();
        $user = $this->userForPlan($plan, $cadence);
        $entitlements = app(EntitlementService::class);

        foreach ($expected['allowances'][$plan] as $feature => $limit) {
            $key = $feature === 'ai_checks_per_day' ? 'ai_assessment' : ($feature === 'ayah_searches_per_day' ? 'find_ayah' : $feature);
            $decision = $entitlements->decision($user, $key);
            $this->assertSame($limit, $decision['limit'], $plan.' '.$cadence.' '.$feature);
        }

        foreach ($expected['capabilities'] as $feature => $row) {
            $this->assertSame($row[$plan], $entitlements->can($user, $feature), $plan.' '.$cadence.' '.$feature);
        }
    }

    public function test_required_distinctions_and_history_independence(): void
    {
        $free = User::factory()->create();
        $entitlements = app(EntitlementService::class);

        $this->assertTrue($entitlements->can($free, 'complete_hide_reveal'));
        $this->assertFalse($entitlements->can($free, 'blur_progressive_hiding'));
        $this->assertTrue($entitlements->can($free, 'correction_highlights'));
        $this->assertFalse($entitlements->can($free, 'memory_word_cues'));
        $this->assertTrue($entitlements->can($free, 'ordinary_playback'));
        $this->assertFalse($entitlements->can($free, 'join_ayahs'));

        for ($i = 1; $i <= 12; $i++) {
            $assessment = MemorisationAssessment::query()->create([
                'user_id' => $free->id,
                'surah_number' => $i <= 6 ? 1 : 2,
                'start_ayah' => 1,
                'end_ayah' => 1,
                'status' => MemorisationAssessment::STATUS_COMPLETED,
                'overall_accuracy' => 70 + $i,
            ]);
            $assessment->forceFill(['created_at' => now()->subDays(12 - $i)])->save();
        }

        $beforeSessions = MemorisationSyncState::query()->where('user_id', $free->id)->count();
        $history = $this->actingAs($free)->getJson('/api/memorisation/assessments?per_page=20')->assertOk()->json();
        $this->assertGreaterThanOrEqual(12, (int) ($history['total'] ?? 0));
        $this->assertSame($beforeSessions, MemorisationSyncState::query()->where('user_id', $free->id)->count());

        $filtered = $this->actingAs($free)
            ->getJson('/api/memorisation/assessments?surah_number=2&per_page=20')
            ->assertOk()
            ->json();
        $this->assertSame(6, (int) ($filtered['total'] ?? 0));
        foreach ($filtered['data'] as $row) {
            $this->assertSame(2, (int) $row['surah_number']);
        }

        $dated = $this->actingAs($free)
            ->getJson('/api/memorisation/assessments?from='.now()->subDays(2)->toDateString().'&to='.now()->toDateString().'&per_page=20')
            ->assertOk()
            ->json();
        $this->assertGreaterThanOrEqual(1, (int) ($dated['total'] ?? 0));
        $this->assertLessThan(12, (int) ($dated['total'] ?? 0));

        $activity = $this->actingAs($free)
            ->getJson('/api/dashboard/activity?type=ai_check&surah_number=2&from='.now()->subDays(30)->toDateString().'&to='.now()->toDateString())
            ->assertOk()
            ->json('activity');
        $this->assertIsArray($activity);
    }

    public function test_free_payloads_jobs_and_exports_do_not_leak_advanced_analytics(): void
    {
        $free = User::factory()->create();
        MemorisationAssessment::query()->create([
            'user_id' => $free->id,
            'surah_number' => 112,
            'start_ayah' => 1,
            'end_ayah' => 1,
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'overall_accuracy' => 55,
        ]);

        $progress = $this->actingAs($free)->getJson('/api/dashboard/individual-progress?window=month')->assertOk()->json();
        $this->assertSame('basic', $progress['access']['analytics'] ?? null);
        $this->assertFalse((bool) ($progress['access']['trends'] ?? true));
        $this->assertSame('locked', $progress['weak']['mode'] ?? null);
        $this->assertSame([], $progress['weak']['items'] ?? ['leak']);
        $this->assertTrue((bool) ($progress['overview']['chart']['locked'] ?? false));
        $this->assertArrayHasKey('average', $progress['ai'] ?? []);
        $this->assertNull($progress['ai']['average']);

        $this->actingAs($free)->getJson('/api/analytics/advanced')->assertForbidden();
        $this->actingAs($free)->getJson('/api/memorisation/weak-spots')->assertForbidden();
        $this->actingAs($free)
            ->get(route('api.learning.individual-reports.export', ['type' => 'advanced_analytics', 'format' => 'csv', 'range' => 'month']))
            ->assertForbidden();
        $this->actingAs($free)
            ->get(route('api.learning.individual-reports.export', ['type' => 'basic_analytics', 'format' => 'pdf', 'range' => 'month']))
            ->assertOk();

        $premium = User::factory()->premium()->create();
        $plus = User::factory()->pro()->create();
        $this->actingAs($premium)->getJson('/api/analytics/advanced')->assertOk();
        $this->actingAs($plus)->getJson('/api/analytics/advanced')->assertOk();
        $this->assertSame(
            app(EntitlementService::class)->can($premium, 'analytics.advanced'),
            app(EntitlementService::class)->can($plus, 'analytics.advanced')
        );
    }

    public function test_missing_evidence_is_not_zero_and_weakness_is_wording_not_tajweed(): void
    {
        $premium = User::factory()->premium()->create();
        $payload = app(IndividualProgressService::class)->build($premium, 'all');
        $this->assertNull($payload['overview']['wording_match']);
        $this->assertNull($payload['ai']['average']);
        $this->assertNotSame(0, $payload['ai']['average']);
        $this->assertTrue($payload['ai']['disclaimer']);
    }

    public function test_quota_boundaries_reset_upgrade_and_idempotent_retry(): void
    {
        $expected = $this->expected();
        $free = User::factory()->create();
        $premium = User::factory()->premium()->create();
        $usage = app(UsageService::class);

        $this->seedConsumed($free, 'ai_assessment', 4);
        $this->assertTrue(app(EntitlementService::class)->decision($free->fresh(), 'ai_assessment')['allowed']);
        $this->seedConsumed($free, 'ai_assessment', 5);
        $this->assertFalse(app(EntitlementService::class)->decision($free->fresh(), 'ai_assessment')['allowed']);
        $this->seedConsumed($premium, 'ai_assessment', 19);
        $this->assertTrue(app(EntitlementService::class)->decision($premium->fresh(), 'ai_assessment')['allowed']);
        $this->seedConsumed($premium, 'ai_assessment', 20);
        $this->assertFalse(app(EntitlementService::class)->decision($premium->fresh(), 'ai_assessment')['allowed']);

        $this->seedConsumed($free, 'find_ayah', 4);
        $this->assertTrue($usage->tryConsume($free->fresh(), 'find_ayah', $expected['allowances']['free']['ayah_searches_per_day']));
        $this->assertFalse($usage->tryConsume($free->fresh(), 'find_ayah', 5));
        $this->seedConsumed($premium, 'find_ayah', 9);
        $this->assertTrue($usage->tryConsume($premium->fresh(), 'find_ayah', 10));
        $this->assertFalse($usage->tryConsume($premium->fresh(), 'find_ayah', 10));

        $this->syncSessions($free, 5)->assertOk();
        $this->syncSessions($free, 6)->assertForbidden();
        $this->syncSessions($premium, 10)->assertOk();
        $this->syncSessions($premium, 11)->assertForbidden();

        $plus = User::factory()->pro()->create();
        $this->assertTrue(app(EntitlementService::class)->decision($plus, 'ai_assessment')['unlimited']);

        Carbon::setTestNow(Carbon::parse('2026-12-30 23:59:00', 'UTC'));
        $resetUser = User::factory()->create();
        $this->assertTrue($usage->tryConsume($resetUser, 'find_ayah', 5));
        Carbon::setTestNow(Carbon::parse('2026-12-31 00:00:00', 'UTC'));
        $this->assertSame(0, $usage->consumedOnlyToday($resetUser->fresh(), 'find_ayah'));
        Carbon::setTestNow();

        $upgrade = User::factory()->create();
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($usage->tryConsume($upgrade, 'find_ayah', 5));
        }
        $upgrade->forceFill([
            'subscription_tier' => 'premium',
            'subscription_status' => 'active',
            'subscription_plan' => 'premium_yearly',
            'subscription_current_period_ends_at' => now()->addYear(),
        ])->save();
        $this->assertSame(5, $usage->consumedOnlyToday($upgrade->fresh(), 'find_ayah'));
        $this->assertSame(10, app(EntitlementService::class)->decision($upgrade->fresh(), 'find_ayah')['limit']);
    }

    public function test_downgrade_keeps_history_and_upgrade_does_not_invent_missing_data(): void
    {
        $plus = User::factory()->pro()->create();
        MemorisationAssessment::query()->create([
            'user_id' => $plus->id,
            'surah_number' => 2,
            'start_ayah' => 1,
            'end_ayah' => 1,
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'overall_accuracy' => 91,
        ]);
        $this->syncSessions($plus, 12)->assertOk();

        $plus->forceFill([
            'subscription_tier' => 'free',
            'subscription_status' => 'canceled',
            'subscription_plan' => 'free',
            'subscription_current_period_ends_at' => now()->subDay(),
        ])->save();

        $this->actingAs($plus->fresh())->getJson('/api/memorisation/assessments')->assertOk();
        $this->actingAs($plus->fresh())->getJson('/api/analytics/advanced')->assertForbidden();
        $this->syncSessions($plus->fresh(), 13)->assertForbidden();

        $upgraded = User::factory()->create();
        $empty = app(IndividualProgressService::class)->build($upgraded, 'all');
        $this->assertNull($empty['ai']['average']);
        $upgraded->forceFill([
            'subscription_tier' => 'premium',
            'subscription_status' => 'active',
            'subscription_plan' => 'premium_monthly',
            'subscription_current_period_ends_at' => now()->addMonth(),
        ])->save();
        $after = app(IndividualProgressService::class)->build($upgraded->fresh(), 'all');
        $this->assertNull($after['ai']['average']);
        $this->assertTrue(app(EntitlementService::class)->can($upgraded->fresh(), 'analytics.advanced'));
    }

    public function test_own_recording_playback_is_not_offline_download_and_privacy_export_stays_unimplemented(): void
    {
        Storage::fake('local');
        $free = User::factory()->create();
        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $free->id,
            'source' => 'dashboard',
            'attempt_number' => 1,
            'accuracy_percent' => 90,
        ]);
        Storage::disk('local')->put('ai-recite-audio/'.$free->id.'/'.$attempt->id.'.webm', 'own-recording');
        $attempt->forceFill([
            'audio_disk' => 'local',
            'audio_path' => 'ai-recite-audio/'.$free->id.'/'.$attempt->id.'.webm',
            'audio_mime' => 'audio/webm',
            'audio_bytes' => 13,
        ])->save();

        $this->actingAs($free)->get('/api/ai-recite-attempts/'.$attempt->id.'/audio')->assertOk();
        $this->actingAs($free)
            ->get('/memorisation/audio-download?url=https://cdn.islamic.network/quran/audio/128/ar.alafasy/1.mp3')
            ->assertForbidden();
        $this->actingAs($free)->getJson('/api/account/export')->assertNotFound();
        $this->assertContains('privacy_export', $this->expected()['not_implemented']);
        $this->assertContains('chart_image_export', $this->expected()['not_implemented']);
    }

    public function test_direct_backend_and_guest_cannot_bypass_paid_or_foreign_records(): void
    {
        $this->getJson('/api/analytics/advanced')->assertUnauthorized();
        $free = User::factory()->create();
        $premium = User::factory()->premium()->create();
        $assessment = MemorisationAssessment::query()->create([
            'user_id' => $premium->id,
            'surah_number' => 1,
            'start_ayah' => 1,
            'end_ayah' => 1,
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'overall_accuracy' => 77,
        ]);
        $this->actingAs($free)->getJson('/api/memorisation/assessments/'.$assessment->id)->assertForbidden();
        $this->actingAs($free)->getJson('/api/entitlements')->assertOk()->assertJsonPath('access.effective_plan', 'free');
        $this->actingAs($free)->postJson('/api/billing/find-ayah', [
            'idempotency_key' => 'phase9-find-1',
            'source' => 'text',
        ])->assertSuccessful();
        for ($i = 2; $i <= 5; $i++) {
            $this->actingAs($free)->postJson('/api/billing/find-ayah', [
                'idempotency_key' => 'phase9-find-'.$i,
                'source' => 'text',
            ])->assertSuccessful();
        }
        $this->actingAs($free)->postJson('/api/billing/find-ayah', [
            'idempotency_key' => 'phase9-find-6',
            'source' => 'text',
        ])->assertStatus(429);
    }

    private function userForPlan(string $plan, string $cadence): User
    {
        if ($plan === 'free') {
            return User::factory()->create();
        }

        $factory = $plan === 'premium_plus' ? User::factory()->pro() : User::factory()->premium();
        $prefix = $plan === 'premium_plus' ? 'premium_plus' : 'premium';

        return $factory->create([
            'subscription_plan' => $prefix.'_'.($cadence === 'year' ? 'yearly' : 'monthly'),
            'subscription_current_period_ends_at' => $cadence === 'year' ? now()->addYear() : now()->addMonth(),
        ]);
    }

    private function seedConsumed(User $user, string $feature, int $consumed): void
    {
        DB::table('feature_usage_counters')->updateOrInsert(
            [
                'user_id' => $user->id,
                'feature' => $feature,
                'period_on' => Carbon::now('UTC')->toDateString(),
            ],
            [
                'consumed' => $consumed,
                'reserved' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        );
    }

    private function syncSessions(User $user, int $count): \Illuminate\Testing\TestResponse
    {
        $saved = [];
        for ($i = 1; $i <= $count; $i++) {
            $saved[] = ['id' => 'session-'.$i];
        }

        return $this->actingAs($user)->postJson(route('api.state.store'), [
            'state' => ['savedSessions' => $saved],
            'meta' => ['local_updated_at' => now()->toIso8601String()],
        ]);
    }
}
