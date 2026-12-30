<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\AccessGrant;
use App\Models\AiReciteAttempt;
use App\Models\BillingRecord;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationSyncState;
use App\Models\User;
use App\Services\Billing\AccessResolver;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\LegacyBillingBackfill;
use App\Services\Billing\UsageService;
use App\Support\Billing\Catalogue;
use App\Support\Billing\EntitlementCache;
use App\Support\Billing\TrialEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BillingMigrationRegressionPhase6Test extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function expected(): array
    {
        return require base_path('tests/Fixtures/Billing/Phase6ExpectedAccess.php');
    }

    public function test_independent_fixture_matches_catalogue_prices_and_allowances(): void
    {
        $expected = $this->expected();
        $catalogue = app(Catalogue::class);

        $this->assertSame(2, $catalogue->version());
        $this->assertSame($expected['prices']['premium_monthly_pence'], config('catalogue.access_matrix.premium.prices.month'));
        $this->assertSame($expected['prices']['premium_yearly_pence'], config('catalogue.access_matrix.premium.prices.year'));
        $this->assertSame($expected['prices']['premium_plus_monthly_pence'], config('catalogue.access_matrix.premium_plus.prices.month'));
        $this->assertSame($expected['prices']['premium_plus_yearly_pence'], config('catalogue.access_matrix.premium_plus.prices.year'));

        foreach ($expected['prices']['live'] as $id) {
            $this->assertNotNull($catalogue->price($id), $id);
        }
        foreach ($expected['prices']['sandbox'] as $id) {
            $this->assertSame('test', $catalogue->price($id)['mode'] ?? null, $id);
            $this->assertArrayNotHasKey($id, config('catalogue.prices.live'));
        }
        foreach ($expected['prices']['live'] as $id) {
            $this->assertArrayNotHasKey($id, config('catalogue.prices.test'));
        }
    }

    /**
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public static function planCadenceRows(): array
    {
        $rows = [];
        foreach (['free', 'premium', 'premium_plus'] as $plan) {
            foreach (['month', 'year'] as $cadence) {
                if ($plan === 'free' && $cadence === 'year') {
                    continue;
                }
                $rows[] = [$plan, $cadence, 'fixture'];
            }
        }

        return $rows;
    }

    #[DataProvider('planCadenceRows')]
    public function test_every_granular_capability_matches_independent_fixture(string $plan, string $cadence, string $_fixture): void
    {
        $expected = $this->expected();
        $user = $this->userForPlan($plan, $cadence);
        $entitlements = app(EntitlementService::class);

        foreach ($expected['allowances'][$plan] as $feature => $limit) {
            $decision = $entitlements->decision($user, $feature === 'ai_checks_per_day' ? 'ai_assessment' : ($feature === 'ayah_searches_per_day' ? 'find_ayah' : $feature));
            $this->assertSame($limit, $decision['limit'], $plan.' '.$cadence.' '.$feature);
            $this->assertSame($limit === null, $decision['unlimited'], $plan.' '.$feature);
        }

        foreach ($expected['booleans'] as $feature => $plans) {
            $this->assertSame(
                $plans[$plan],
                $entitlements->can($user, $feature),
                $plan.' '.$cadence.' '.$feature
            );
        }

        foreach ($expected['not_implemented'] as $feature) {
            $this->assertFalse($entitlements->decision($user, $feature)['recognised'], $feature);
        }
    }

    public function test_monthly_and_yearly_paid_access_are_identical(): void
    {
        $expected = $this->expected();
        foreach (['premium', 'premium_plus'] as $plan) {
            $monthly = $this->userForPlan($plan, 'month');
            $yearly = $this->userForPlan($plan, 'year');
            foreach (array_keys($expected['booleans']) as $feature) {
                $this->assertSame(
                    app(EntitlementService::class)->can($monthly, $feature),
                    app(EntitlementService::class)->can($yearly, $feature),
                    $plan.' '.$feature
                );
            }
        }
    }

    public function test_complete_hide_is_not_progressive_hiding_and_corrections_are_not_recall_cues(): void
    {
        $free = User::factory()->create();
        $entitlements = app(EntitlementService::class);

        $this->assertTrue($entitlements->can($free, 'complete_hide_reveal'));
        $this->assertFalse($entitlements->can($free, 'blur_progressive_hiding'));
        $this->assertTrue($entitlements->can($free, 'correction_highlights'));
        $this->assertFalse($entitlements->can($free, 'memory_word_cues'));
        $this->assertTrue($entitlements->can($free, 'ordinary_playback'));
        $this->assertFalse($entitlements->can($free, 'join_ayahs'));
        $this->assertTrue($entitlements->can($free, 'assessment_history'));
        $this->assertSame(5, $entitlements->decision($free, 'saved_sessions')['limit']);
        $this->assertTrue($entitlements->can($free, 'own_recording_playback'));
        $this->assertFalse($entitlements->can($free, 'offline_audio'));
        $this->assertTrue($entitlements->can($free, 'reports.basic_pdf'));
        $this->assertFalse($entitlements->can($free, 'analytics_exports'));
    }

    public function test_premium_and_plus_share_advanced_practice_and_analytics(): void
    {
        $premium = User::factory()->premium()->create();
        $plus = User::factory()->pro()->create();
        $entitlements = app(EntitlementService::class);

        foreach (['blur_progressive_hiding', 'word_reveal_masking', 'memory_word_cues', 'join_ayahs', 'analytics.advanced', 'attempt_comparisons', 'weak_ayahs', 'analytics_exports'] as $feature) {
            $this->assertTrue($entitlements->can($premium, $feature), $feature);
            $this->assertTrue($entitlements->can($plus, $feature), $feature);
        }

        $this->assertFalse($entitlements->can($premium, 'offline_audio'));
        $this->assertTrue($entitlements->can($plus, 'offline_audio'));
    }

    public function test_api_allows_basic_history_beyond_saved_session_capacity_and_denies_advanced_paths(): void
    {
        $free = User::factory()->create();
        for ($i = 1; $i <= 6; $i++) {
            MemorisationAssessment::query()->create([
                'user_id' => $free->id,
                'surah_number' => 1,
                'start_ayah' => 1,
                'end_ayah' => 1,
                'status' => MemorisationAssessment::STATUS_COMPLETED,
                'overall_accuracy' => 80 + $i,
            ]);
        }

        $history = $this->actingAs($free)->getJson('/api/memorisation/assessments?per_page=20')->assertOk()->json();
        $this->assertGreaterThanOrEqual(6, (int) ($history['total'] ?? count($history['data'] ?? [])));

        $this->actingAs($free)->getJson('/api/analytics')->assertOk();
        $this->actingAs($free)->getJson('/api/analytics/advanced')->assertForbidden();
        $this->actingAs($free)->getJson('/api/memorisation/weak-spots')->assertForbidden();
        $this->actingAs($free)->getJson('/api/memorisation/comparisons/lookup?previous_assessment_id=1&follow_up_assessment_id=2')->assertForbidden();
        $this->actingAs($free)
            ->get(route('api.learning.individual-reports.export', ['type' => 'advanced_analytics', 'format' => 'pdf', 'range' => 'month']))
            ->assertForbidden();
        $this->actingAs($free)
            ->get(route('api.learning.individual-reports.export', ['type' => 'basic_analytics', 'format' => 'pdf', 'range' => 'month']))
            ->assertOk();

        $premium = User::factory()->premium()->create();
        $this->actingAs($premium)->getJson('/api/analytics/advanced')->assertOk();
        $this->actingAs($premium)->getJson('/api/memorisation/weak-spots')->assertOk();
        $this->actingAs($premium)->getJson('/api/memorisation/comparisons/lookup?previous_assessment_id=1&follow_up_assessment_id=2')->assertNotFound();
        $this->actingAs($premium)
            ->get('/memorisation/audio-download?url=https://cdn.islamic.network/quran/audio/128/ar.alafasy/1.mp3')
            ->assertForbidden();

        $plus = User::factory()->pro()->create();
        $this->actingAs($plus)->getJson('/api/analytics/advanced')->assertOk();
    }

    public function test_ordinary_playback_and_own_recording_are_not_plus_offline_downloads(): void
    {
        Http::fake([
            'https://cdn.islamic.network/quran/audio/128/ar.alafasy/1.mp3' => Http::response('ayah-bytes', 200, [
                'Content-Type' => 'audio/mpeg',
            ]),
        ]);

        $free = User::factory()->create();
        $this->get('/audio/ayah/ar.alafasy/1.mp3')->assertOk();
        $this->actingAs($free)
            ->get('/memorisation/audio-download?url=https://cdn.islamic.network/quran/audio/128/ar.alafasy/1.mp3')
            ->assertForbidden();

        Storage::fake('local');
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

        $other = User::factory()->create();
        $this->actingAs($other)->get('/api/ai-recite-attempts/'.$attempt->id.'/audio')->assertNotFound();
    }

    public function test_privacy_export_is_not_implemented_and_is_not_a_paid_analytics_export(): void
    {
        $free = User::factory()->create();
        $this->actingAs($free)->getJson('/api/account/export')->assertNotFound();
        $this->actingAs($free)->get('/privacy')->assertOk();
        $this->assertFalse(app(EntitlementService::class)->decision($free, 'privacy_export')['recognised']);
    }

    public function test_quota_boundaries_concurrency_reset_and_upgrade_preserve_usage(): void
    {
        $expected = $this->expected();
        $free = User::factory()->create();
        $premium = User::factory()->premium()->create();
        $usage = app(UsageService::class);

        $this->seedConsumed($free, 'ai_assessment', 4);
        $this->assertTrue(app(EntitlementService::class)->decision($free->fresh(), 'ai_assessment')['allowed']);
        $this->seedConsumed($free, 'ai_assessment', 5);
        $this->assertFalse(app(EntitlementService::class)->decision($free->fresh(), 'ai_assessment')['allowed']);
        $this->seedConsumed($free, 'ai_assessment', 6);
        $this->assertFalse(app(EntitlementService::class)->decision($free->fresh(), 'ai_assessment')['allowed']);

        $this->seedConsumed($premium, 'ai_assessment', 19);
        $this->assertTrue(app(EntitlementService::class)->decision($premium->fresh(), 'ai_assessment')['allowed']);
        $this->seedConsumed($premium, 'ai_assessment', 20);
        $this->assertFalse(app(EntitlementService::class)->decision($premium->fresh(), 'ai_assessment')['allowed']);
        $this->seedConsumed($premium, 'ai_assessment', 21);
        $this->assertFalse(app(EntitlementService::class)->decision($premium->fresh(), 'ai_assessment')['allowed']);

        $this->assertTrue($usage->tryConsume($free, 'find_ayah', $expected['allowances']['free']['ayah_searches_per_day']));
        $this->seedConsumed($free, 'find_ayah', 4);
        $this->assertTrue($usage->tryConsume($free->fresh(), 'find_ayah', 5));
        $this->assertFalse($usage->tryConsume($free->fresh(), 'find_ayah', 5));

        $this->seedConsumed($premium, 'find_ayah', 9);
        $this->assertTrue($usage->tryConsume($premium->fresh(), 'find_ayah', 10));
        $this->assertFalse($usage->tryConsume($premium->fresh(), 'find_ayah', 10));
        $this->seedConsumed($premium, 'find_ayah', 11);
        $this->assertFalse(app(EntitlementService::class)->decision($premium->fresh(), 'find_ayah')['allowed']);

        $plus = User::factory()->pro()->create();
        $this->assertTrue(app(EntitlementService::class)->decision($plus, 'ai_assessment')['unlimited']);
        $this->assertTrue($usage->tryConsume($plus, 'find_ayah', null));

        $this->syncSessions($free, 4)->assertOk();
        $this->syncSessions($free, 5)->assertOk();
        $this->syncSessions($free, 6)->assertForbidden();
        $this->syncSessions($premium, 9)->assertOk();
        $this->syncSessions($premium, 10)->assertOk();
        $this->syncSessions($premium, 11)->assertForbidden();
        $this->syncSessions($plus, 12)->assertOk();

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

    public function test_downgrade_keeps_history_and_excess_saved_sessions(): void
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
        $this->assertSame(1, MemorisationAssessment::query()->where('user_id', $plus->id)->count());
        $this->syncSessions($plus->fresh(), 12)->assertOk();
        $this->syncSessions($plus->fresh(), 13)->assertForbidden();
        $this->actingAs($plus->fresh())->getJson('/api/analytics/advanced')->assertForbidden();
        $this->assertTrue(app(EntitlementService::class)->can($plus->fresh(), 'assessment_history'));
    }

    public function test_seven_day_plus_trial_eligibility_and_expiry_use_verified_clocks_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-30 12:00:00', 'UTC'));
        $fresh = User::factory()->create();
        $this->assertTrue(TrialEligibility::eligible($fresh));
        $this->assertSame(0, (int) config('catalogue.access_matrix.premium.trial_days'));
        $this->assertSame(7, (int) config('catalogue.access_matrix.premium_plus.trial_days'));

        $ends = now()->addDays(7);
        $trial = User::factory()->pro()->create([
            'subscription_status' => 'trialing',
            'subscription_trial_started_at' => now(),
            'subscription_trial_ends_at' => $ends,
            'subscription_current_period_ends_at' => $ends,
            'premium_plus_trial_used_at' => now(),
        ]);

        $access = app(AccessResolver::class)->resolve($trial);
        $this->assertTrue($access['trial']['active']);
        $this->assertSame('premium_plus', $access['effective_plan']);
        $this->assertTrue(app(EntitlementService::class)->can($trial, 'offline_audio'));
        $this->assertFalse(TrialEligibility::eligible($trial));

        Carbon::setTestNow($ends->copy()->addMinute());
        $expired = app(AccessResolver::class)->resolve($trial->fresh());
        $this->assertFalse($expired['trial']['active']);
        Carbon::setTestNow();
    }

    public function test_stale_entitlement_version_changes_after_plan_write(): void
    {
        $user = User::factory()->create();
        $cache = app(EntitlementCache::class);
        $before = $cache->version($user);
        $user->forceFill([
            'subscription_tier' => 'premium',
            'subscription_status' => 'active',
            'subscription_plan' => 'premium_monthly',
            'subscription_current_period_ends_at' => now()->addMonth(),
        ])->save();
        $cache->invalidate($user);
        $this->assertGreaterThan($before, $cache->version($user->fresh()));
        $this->assertTrue(app(EntitlementService::class)->can($user->fresh(), 'analytics.advanced'));
    }

    public function test_legacy_backfill_dry_run_and_apply_preserve_history_usage_and_lifetime(): void
    {
        $lifetime = User::factory()->lifetime()->create();
        $legacy = User::factory()->create([
            'subscription_tier' => 'premium',
            'subscription_status' => 'active',
            'subscription_plan' => 'premium_monthly',
            'stripe_price_id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql',
            'stripe_subscription_id' => 'sub_legacy_premium',
            'subscription_current_period_ends_at' => now()->addMonth(),
        ]);
        $unmapped = User::factory()->create([
            'subscription_tier' => 'premium',
            'subscription_status' => 'active',
            'stripe_price_id' => 'price_unknown_conflict',
            'stripe_subscription_id' => 'sub_unknown',
            'subscription_current_period_ends_at' => now()->addMonth(),
        ]);
        MemorisationAssessment::query()->create([
            'user_id' => $legacy->id,
            'surah_number' => 1,
            'start_ayah' => 1,
            'end_ayah' => 1,
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'overall_accuracy' => 88,
        ]);
        MemorisationSyncState::query()->create([
            'user_id' => $legacy->id,
            'state' => json_encode(['savedSessions' => [['id' => 'keep-1'], ['id' => 'keep-2']]]),
        ]);
        DB::table('feature_usage_counters')->insert([
            'user_id' => $legacy->id,
            'feature' => 'find_ayah',
            'period_on' => now('UTC')->toDateString(),
            'consumed' => 3,
            'reserved' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        AccessGrant::query()->create([
            'owner_user_id' => $legacy->id,
            'scope' => 'classroom',
            'source' => AccessGrant::SOURCE_COMPLIMENTARY,
            'plan' => 'premium_plus',
            'clock' => 'classroom',
        ]);

        $backfill = app(LegacyBillingBackfill::class);
        $dry = $backfill->run(true);
        $this->assertTrue($dry['dry_run']);
        $this->assertSame(0, BillingRecord::query()->count());
        $this->assertNotEmpty($dry['unmapped']);
        $this->assertSame('price_unknown_conflict', $dry['unmapped'][0]['price_id']);

        $applied = $backfill->run(false);
        $this->assertFalse($applied['dry_run']);
        $this->assertTrue($applied['preserved']['assessments_unchanged']);
        $this->assertTrue($applied['preserved']['saved_session_rows_unchanged']);
        $this->assertTrue($applied['preserved']['usage_counters_unchanged']);
        $this->assertTrue($applied['preserved']['lifetime_users_unchanged']);
        $this->assertTrue($applied['preserved']['classroom_grants_unchanged']);
        $this->assertSame(1, MemorisationAssessment::query()->where('user_id', $legacy->id)->count());
        $this->assertSame(3, (int) DB::table('feature_usage_counters')->where('user_id', $legacy->id)->value('consumed'));
        $this->assertSame('lifetime', $lifetime->fresh()->subscription_status);
        $this->assertNull($lifetime->fresh()->stripe_subscription_id);
        $this->assertSame(
            AccessGrant::SOURCE_LIFETIME,
            AccessGrant::query()->where('owner_user_id', $lifetime->id)->where('scope', 'personal')->value('source')
        );
        $this->assertSame(1, AccessGrant::query()->where('scope', 'classroom')->count());
        $this->assertSame('premium', app(AccessResolver::class)->resolve($legacy->fresh())['purchased_plan']);
        $this->assertSame('needs_reconcile', BillingRecord::query()->where('owner_user_id', $unmapped->id)->value('sync_state'));
        $this->assertSame(2, app(AccessResolver::class)->resolve($legacy->fresh())['usage']['saved_sessions']['used']);
    }

    public function test_grant_exceptions_and_classroom_isolation(): void
    {
        $lifetime = User::factory()->lifetime()->create();
        $this->assertTrue(app(EntitlementService::class)->can($lifetime, 'offline_audio'));
        $this->assertSame('lifetime', app(AccessResolver::class)->resolve($lifetime)['billing_status']);

        $legacyPlus = User::factory()->legacyPremium()->create([
            'stripe_price_id' => 'price_1UY4m2GnjnR8GCMXwdZmzBoU',
        ]);
        $this->assertSame('premium_plus', app(AccessResolver::class)->resolve($legacyPlus)['effective_plan']);

        $this->enableTeacherFeatures();
        $teacher = User::factory()->create(['account_role' => AccountRole::Teacher->value]);
        $teacher->accountRoles()->create([
            'role' => AccountRole::Teacher->value,
            'granted_at' => now(),
        ]);
        $personal = app(AccessResolver::class)->resolve($teacher, AccessResolver::SCOPE_PERSONAL);
        $classroom = app(AccessResolver::class)->resolve($teacher, AccessResolver::SCOPE_CLASSROOM);
        $this->assertSame('free', $personal['effective_plan']);
        $this->assertSame('classroom', $classroom['scope']);
        $this->assertFalse(app(EntitlementService::class)->can($teacher, 'offline_audio'));
    }

    public function test_direct_route_and_guest_cannot_bypass_paid_payloads(): void
    {
        $this->getJson('/api/analytics/advanced')->assertUnauthorized();
        $this->get('/memorisation/audio-download?url=https://cdn.islamic.network/quran/audio/128/ar.alafasy/1.mp3')->assertRedirect();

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
        $this->actingAs($premium)->getJson('/api/entitlements')->assertOk()->assertJsonPath('access.effective_plan', 'premium');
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
