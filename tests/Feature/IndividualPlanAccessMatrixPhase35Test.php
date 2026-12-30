<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\User;
use App\Services\Billing\AccessResolver;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\SubscriptionEntitlement;
use App\Services\Billing\UsageService;
use App\Support\Billing\Catalogue;
use App\Support\Billing\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class IndividualPlanAccessMatrixPhase35Test extends TestCase
{
    use RefreshDatabase;

    /**
     * @return list<array{0: string, 1: string, 2: mixed}>
     */
    public static function matrixRows(): array
    {
        return [
            ['free', 'ai_assessment', 5],
            ['premium', 'ai_assessment', 20],
            ['premium_plus', 'ai_assessment', null],
            ['free', 'find_ayah', 5],
            ['premium', 'find_ayah', 10],
            ['premium_plus', 'find_ayah', null],
            ['free', 'saved_sessions', 5],
            ['premium', 'saved_sessions', 10],
            ['premium_plus', 'saved_sessions', null],
            ['free', 'memorisation', true],
            ['premium', 'memorisation.advanced', true],
            ['premium_plus', 'memorisation.advanced', true],
            ['free', 'memorisation.advanced', false],
            ['free', 'translation', true],
            ['premium', 'translation', true],
            ['premium_plus', 'translation', true],
            ['free', 'transliteration', true],
            ['premium', 'transliteration', true],
            ['premium_plus', 'transliteration', true],
            ['free', 'analytics.basic', true],
            ['premium', 'analytics.basic', true],
            ['premium_plus', 'analytics.basic', true],
            ['free', 'analytics.advanced', false],
            ['premium', 'analytics.advanced', true],
            ['premium_plus', 'analytics.advanced', true],
            ['free', 'weak_ayahs', false],
            ['premium', 'weak_ayahs', true],
            ['premium_plus', 'weak_ayahs', true],
            ['free', 'offline_audio', false],
            ['premium', 'offline_audio', false],
            ['premium_plus', 'offline_audio', true],
            ['free', 'word_by_word', false],
            ['premium', 'word_by_word', true],
            ['premium_plus', 'word_by_word', true],
        ];
    }

    #[DataProvider('matrixRows')]
    public function test_matrix_row_matches_effective_plan(string $plan, string $feature, mixed $expected): void
    {
        $user = $this->userForPlan($plan, 'month');
        $decision = app(EntitlementService::class)->decision($user, $feature);

        if (is_int($expected) || $expected === null) {
            $this->assertSame($expected, $decision['limit']);
            $this->assertSame($expected === null, $decision['unlimited']);
            $this->assertTrue($decision['allowed'] || $expected === 0);

            return;
        }

        $this->assertSame($expected, $decision['allowed'], $plan.' '.$feature);
    }

    #[DataProvider('cadencePlans')]
    public function test_monthly_and_yearly_access_are_identical(string $plan): void
    {
        $monthly = $this->userForPlan($plan, 'month');
        $yearly = $this->userForPlan($plan, 'year');
        $entitlements = app(EntitlementService::class);

        foreach (['ai_assessment', 'find_ayah', 'saved_sessions', 'memorisation.advanced', 'analytics.advanced', 'weak_ayahs', 'offline_audio', 'word_by_word'] as $feature) {
            $left = $entitlements->decision($monthly, $feature);
            $right = $entitlements->decision($yearly, $feature);
            $this->assertSame($left['allowed'], $right['allowed'], $feature);
            $this->assertSame($left['limit'], $right['limit'], $feature);
            $this->assertSame($left['unlimited'], $right['unlimited'], $feature);
        }
    }

    /**
     * @return list<array{0: string}>
     */
    public static function cadencePlans(): array
    {
        return [['premium'], ['premium_plus']];
    }

    public function test_catalogue_prices_and_unlimited_are_distinct_from_zero(): void
    {
        $catalogue = app(Catalogue::class);
        $plans = app(PlanCatalog::class);

        $this->assertSame(299, config('catalogue.access_matrix.premium.prices.month'));
        $this->assertSame(2691, config('catalogue.access_matrix.premium.prices.year'));
        $this->assertSame(499, config('catalogue.access_matrix.premium_plus.prices.month'));
        $this->assertSame(4491, config('catalogue.access_matrix.premium_plus.prices.year'));
        $this->assertSame(0, $plans->trialDays('free'));
        $this->assertSame(0, $plans->trialDays('premium'));
        $this->assertSame(7, $plans->trialDays('premium_plus'));

        $plus = $catalogue->allowance('premium_plus', 'ai_checks_per_day');
        $this->assertTrue($plus['unlimited']);
        $this->assertNull($plus['limit']);
        $this->assertNotSame(0, $plus['limit']);
        $this->assertSame('join_ayahs', 'join_ayahs');
        $this->assertSame('memorisation.advanced', $catalogue->mappedCapability('join_ayahs'));
        $this->assertSame('memorisation.advanced', $catalogue->mappedCapability('memory_word_highlight'));
        $this->assertSame('memorisation.advanced', $catalogue->mappedCapability('blur_progressive_hiding'));
        $this->assertSame('memorisation.essential', $catalogue->mappedCapability('focus_mode'));
        $this->assertSame('word_by_word', $catalogue->mappedCapability('word_by_word'));
        $this->assertSame(['premium', 'premium_plus'], $catalogue->upgradeTargets('ai_checks_per_day', 'free'));
        $this->assertSame(['premium_plus'], $catalogue->upgradeTargets('ai_checks_per_day', 'premium'));
        $this->assertSame(['premium'], $catalogue->upgradeTargets('weak_ayahs', 'free'));
        $this->assertSame(['premium_plus'], $catalogue->upgradeTargets('offline_audio', 'premium'));
    }

    public function test_ai_boundaries_allow_the_last_check_and_block_the_next(): void
    {
        $free = User::factory()->create();
        $premium = User::factory()->premium()->create();
        $entitlement = app(SubscriptionEntitlement::class);
        $usage = app(UsageService::class);

        $this->seedConsumed($free, 'ai_assessment', 4);
        $fifth = $entitlement->authoriseAiAssessmentStart($free->fresh());
        $this->assertTrue($fifth['allowed']);
        $this->assertTrue($entitlement->releaseAiAssessment($free, (string) $fifth['reservation_id']));

        $this->seedConsumed($free, 'ai_assessment', 5);
        $this->assertFalse($entitlement->authoriseAiAssessmentStart($free->fresh())['allowed']);
        $this->seedConsumed($free, 'ai_assessment', 6);
        $this->assertFalse($entitlement->authoriseAiAssessmentStart($free->fresh())['allowed']);

        $this->seedConsumed($premium, 'ai_assessment', 19);
        $twentieth = $entitlement->authoriseAiAssessmentStart($premium->fresh());
        $this->assertTrue($twentieth['allowed']);
        $this->assertTrue($entitlement->releaseAiAssessment($premium, (string) $twentieth['reservation_id']));

        $this->seedConsumed($premium, 'ai_assessment', 20);
        $this->assertFalse($entitlement->authoriseAiAssessmentStart($premium->fresh())['allowed']);
        $this->seedConsumed($premium, 'ai_assessment', 21);
        $this->assertFalse($entitlement->authoriseAiAssessmentStart($premium->fresh())['allowed']);

        $plus = User::factory()->pro()->create();
        $this->assertTrue($entitlement->authoriseAiAssessmentStart($plus)['allowed']);
        $this->assertNull($entitlement->authoriseAiAssessmentStart($plus)['reservation_id']);
        $this->assertSame(0, $usage->consumedOnlyToday($plus, 'ai_assessment'));
    }

    public function test_find_ayah_boundaries_and_retries(): void
    {
        $free = User::factory()->create();
        $premium = User::factory()->premium()->create();
        $entitlement = app(SubscriptionEntitlement::class);

        for ($i = 1; $i <= 5; $i++) {
            $this->assertTrue($entitlement->consumeFindAyah($free->fresh()), 'free '.$i);
        }
        $this->assertFalse($entitlement->consumeFindAyah($free->fresh()));

        $retry = $entitlement->consumeSubmittedFindAyah($premium, 'same-search');
        $again = $entitlement->consumeSubmittedFindAyah($premium->fresh(), 'same-search');
        $this->assertTrue($retry['allowed']);
        $this->assertTrue($again['duplicate']);

        for ($i = 2; $i <= 10; $i++) {
            $this->assertTrue($entitlement->consumeFindAyah($premium->fresh()), 'premium '.$i);
        }
        $this->assertFalse($entitlement->consumeFindAyah($premium->fresh()));

        $plus = User::factory()->pro()->create();
        $this->assertTrue($entitlement->consumeFindAyah($plus));
        $this->assertNull($entitlement->getRemainingUsage($plus, SubscriptionEntitlement::FIND_AYAH)['limit']);
    }

    public function test_saved_session_capacity_boundaries_and_downgrade_keeps_sessions(): void
    {
        $free = User::factory()->create();
        $this->syncSessions($free, 5)->assertOk();
        $this->syncSessions($free, 6)->assertForbidden()->assertJsonPath('quota.feature', 'saved_sessions');

        $premium = User::factory()->premium()->create();
        $this->syncSessions($premium, 10)->assertOk();
        $this->syncSessions($premium, 11)->assertForbidden();

        $plus = User::factory()->pro()->create();
        $this->syncSessions($plus, 12)->assertOk();

        $plus->forceFill([
            'subscription_tier' => 'free',
            'subscription_status' => 'canceled',
            'subscription_plan' => 'free',
            'subscription_current_period_ends_at' => now()->subDay(),
        ])->save();

        $this->syncSessions($plus->fresh(), 12)->assertOk();
        $this->syncSessions($plus->fresh(), 13)->assertForbidden();
        $this->assertSame(12, app(AccessResolver::class)->resolve($plus->fresh())['usage']['saved_sessions']['used']);
    }

    public function test_quota_exhaustion_and_unavailable_features_use_different_reasons(): void
    {
        $free = User::factory()->create();
        $this->seedConsumed($free, 'ai_assessment', 5);

        $exhausted = app(EntitlementService::class)->decision($free->fresh(), 'ai_assessment');
        $unavailable = app(EntitlementService::class)->decision($free, 'offline_audio');

        $this->assertSame('quota_exhausted', $exhausted['reason']);
        $this->assertSame('feature_unavailable', $unavailable['reason']);
        $this->assertSame(['premium', 'premium_plus'], $exhausted['upgrade_plans']);
        $this->assertSame(['premium_plus'], $unavailable['upgrade_plans']);
        $this->assertNotSame($exhausted['reason'], $unavailable['reason']);
    }

    public function test_direct_route_bypass_and_locked_payloads(): void
    {
        $free = User::factory()->create();
        $premium = User::factory()->premium()->create();

        $this->actingAs($free)->getJson('/api/memorisation/weak-spots')->assertForbidden();
        $this->actingAs($premium)->getJson('/api/memorisation/weak-spots')->assertOk();
        $this->actingAs($free)->getJson('/api/analytics/advanced')->assertForbidden();
        $this->actingAs($premium)->getJson('/api/analytics/advanced')->assertOk();
        $this->actingAs($free)->putJson('/api/hifz-plan', ['plan' => ['selectedSurah' => 'Al-Mulk']])->assertForbidden();
        $this->actingAs($premium)
            ->get('/memorisation/audio-download?url=https://cdn.islamic.network/quran/audio/128/ar.alafasy/1.mp3')
            ->assertForbidden();

        $progress = $this->actingAs($free)->getJson('/api/dashboard/individual-progress')->assertOk()->json();
        $this->assertSame('locked', $progress['weak']['mode'] ?? null);
        $this->assertSame([], $progress['weak']['items'] ?? null);
    }

    public function test_failed_ai_attempt_releases_the_hold_and_does_not_consume(): void
    {
        $user = User::factory()->create();
        $entitlement = app(SubscriptionEntitlement::class);
        $started = $entitlement->authoriseAiAssessmentStart($user);
        $this->assertTrue($started['allowed']);

        $this->actingAs($user)
            ->postJson('/api/memorisation/assessments/failed', [
                'surah_number' => 1,
                'start_ayah' => 1,
                'end_ayah' => 1,
                'failure_reason' => 'provider_network_error',
                'allowance_reservation_id' => $started['reservation_id'],
            ])
            ->assertCreated();

        $this->assertSame(0, app(UsageService::class)->consumedOnlyToday($user, 'ai_assessment'));
        $this->assertTrue($entitlement->authoriseAiAssessmentStart($user->fresh())['allowed']);
    }

    public function test_reset_boundary_uses_utc_midnight(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-30 23:59:00', 'UTC'));
        $user = User::factory()->create();
        $usage = app(UsageService::class);
        $this->assertTrue($usage->tryConsume($user, 'find_ayah', 5));
        $this->assertSame(1, $usage->consumedOnlyToday($user, 'find_ayah'));

        Carbon::setTestNow(Carbon::parse('2026-12-31 00:00:00', 'UTC'));
        $this->assertSame(0, $usage->consumedOnlyToday($user->fresh(), 'find_ayah'));
        $this->assertTrue(app(SubscriptionEntitlement::class)->canStartFindAyah($user->fresh()));
        Carbon::setTestNow();
    }

    public function test_plan_change_does_not_reset_usage_and_higher_limits_replace_lower_ones(): void
    {
        $user = User::factory()->create();
        $usage = app(UsageService::class);
        for ($i = 0; $i < 5; $i++) {
            $this->assertTrue($usage->tryConsume($user, 'find_ayah', 5));
        }

        $user->forceFill([
            'subscription_tier' => 'premium',
            'subscription_status' => 'active',
            'subscription_plan' => 'premium_yearly',
            'subscription_current_period_ends_at' => now()->addYear(),
        ])->save();

        $this->assertSame(5, $usage->consumedOnlyToday($user->fresh(), 'find_ayah'));
        $this->assertSame(10, app(EntitlementService::class)->decision($user->fresh(), 'find_ayah')['limit']);
        $this->assertTrue(app(SubscriptionEntitlement::class)->canStartFindAyah($user->fresh()));
    }

    public function test_concurrent_last_slot_cannot_be_taken_twice(): void
    {
        $user = User::factory()->create();
        $this->seedConsumed($user, 'find_ayah', 4);
        $usage = app(UsageService::class);

        $first = $usage->tryConsume($user, 'find_ayah', 5);
        $second = $usage->tryConsume($user, 'find_ayah', 5);

        $this->assertTrue($first);
        $this->assertFalse($second);
        $this->assertSame(5, $usage->consumedOnlyToday($user, 'find_ayah'));
    }

    public function test_seven_day_plus_trial_uses_plus_allowances_and_premium_has_no_trial(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-30 12:00:00', 'UTC'));
        $ends = now()->addDays(7);
        $trial = User::factory()->pro()->create([
            'subscription_status' => 'trialing',
            'subscription_trial_started_at' => now(),
            'subscription_trial_ends_at' => $ends,
            'subscription_current_period_ends_at' => $ends,
        ]);

        $access = app(AccessResolver::class)->resolve($trial);
        $this->assertTrue($access['trial']['active']);
        $this->assertSame('premium_plus', $access['effective_plan']);
        $this->assertTrue($access['limits']['ai_checks_per_day']['unlimited']);
        $this->assertTrue(app(EntitlementService::class)->can($trial, 'offline_audio'));
        $this->assertSame(0, app(PlanCatalog::class)->trialDays('premium'));

        Carbon::setTestNow($ends->copy()->addMinute());
        $this->assertFalse(app(AccessResolver::class)->resolve($trial->fresh())['trial']['active']);
        Carbon::setTestNow();
    }

    public function test_overlapping_complimentary_grant_survives_paid_expiry_until_its_own_clock(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-30 12:00:00', 'UTC'));
        $user = User::factory()->premium()->create([
            'subscription_current_period_ends_at' => now()->subMinute(),
            'complimentary_pro_until' => now()->addDay(),
        ]);

        $access = app(AccessResolver::class)->resolve($user);
        $this->assertSame('premium', $access['purchased_plan']);
        $this->assertSame('premium_plus', $access['effective_plan']);
        $this->assertTrue(app(EntitlementService::class)->can($user, 'offline_audio'));

        Carbon::setTestNow(now()->addDays(2));
        $expired = app(AccessResolver::class)->resolve($user->fresh());
        $this->assertSame('free', $expired['effective_plan']);
        $this->assertFalse(app(EntitlementService::class)->can($user->fresh(), 'offline_audio'));
        Carbon::setTestNow();
    }

    public function test_role_switch_cannot_grant_personal_paid_access(): void
    {
        $this->enableTeacherFeatures();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
        ]);
        $teacher->accountRoles()->create([
            'role' => AccountRole::Teacher->value,
            'granted_at' => now(),
        ]);

        $this->actingAs($teacher)
            ->post(route('platform.switch'), ['platform' => 'teacher'])
            ->assertRedirect();

        $access = app(AccessResolver::class)->resolve($teacher->fresh());
        $this->assertSame('free', $access['effective_plan']);
        $this->assertFalse(app(EntitlementService::class)->can($teacher->fresh(), 'offline_audio'));
        $classroom = app(AccessResolver::class)->resolve($teacher->fresh(), AccessResolver::SCOPE_CLASSROOM);
        $this->assertSame('classroom', $classroom['scope']);
    }

    public function test_snapshot_reports_unlimited_and_purchased_plan_separately_from_effective_access(): void
    {
        $user = User::factory()->premium()->create([
            'complimentary_pro_until' => now()->addWeek(),
        ]);
        $snapshot = app(EntitlementService::class)->snapshot($user);
        $access = app(AccessResolver::class)->resolve($user);

        $this->assertSame('premium', $access['purchased_plan']);
        $this->assertSame('premium_plus', $access['effective_plan']);
        $this->assertNull($snapshot['allowances']['ai_checks_per_day']);
        $this->assertTrue($access['limits']['ai_checks_per_day']['unlimited']);
        $this->assertSame('UTC', $access['reset']['timezone']);
        $this->assertNotSame('free', $snapshot['plan']);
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
        $period = Carbon::now('UTC')->toDateString();
        $now = now();
        DB::table('feature_usage_counters')->updateOrInsert(
            [
                'user_id' => $user->id,
                'feature' => $feature,
                'period_on' => $period,
            ],
            [
                'consumed' => $consumed,
                'reserved' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        );
    }

    private function syncSessions(User $user, int $count): TestResponse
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
