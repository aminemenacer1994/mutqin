<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\AccessGrant;
use App\Models\MemorisationAssessment;
use App\Models\User;
use App\Services\Billing\AccessResolver;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\StripeSubscriptionSync;
use App\Services\Billing\SubscriptionEntitlement;
use App\Services\Billing\UsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessResolverPhase2Test extends TestCase
{
    use RefreshDatabase;

    public function test_resolver_separates_purchased_plan_from_complimentary_grant(): void
    {
        $user = User::factory()->premium()->create([
            'complimentary_pro_until' => now()->addWeek(),
        ]);

        $access = app(AccessResolver::class)->resolve($user);
        $snapshot = app(EntitlementService::class)->snapshot($user);

        $this->assertSame('premium', $access['purchased_plan']);
        $this->assertSame('active', $access['billing_status']);
        $this->assertSame('premium_plus', $access['grant_plan']);
        $this->assertSame('complimentary', $access['access_source']);
        $this->assertSame($access['effective_plan'], $snapshot['access']['effective_plan']);
        $this->assertNull($access['limits']['ai_checks_per_day']['limit']);
        $this->assertTrue($access['limits']['ai_checks_per_day']['unlimited']);
        $this->assertTrue(app(EntitlementService::class)->decision($user, 'ai_assessment')['unlimited']);
        $this->assertTrue(app(EntitlementService::class)->can($user, 'offline_audio'));
    }

    public function test_overlapping_grants_do_not_add_quotas(): void
    {
        $user = User::factory()->premium()->create([
            'admin_complimentary_tier' => 'premium',
            'admin_complimentary_until' => now()->addDays(3),
        ]);

        $decision = app(EntitlementService::class)->decision($user, 'ai_assessment');
        $access = app(AccessResolver::class)->resolve($user);

        $this->assertSame('premium', $access['effective_plan']);
        $this->assertSame(20, $decision['limit']);
        $this->assertFalse($decision['unlimited']);
        $this->assertNotSame(40, $decision['limit']);
    }

    public function test_trial_is_a_state_with_one_clock_and_does_not_relabel_the_purchased_plan(): void
    {
        $ends = now()->addDays(7);
        $user = User::factory()->pro()->create([
            'subscription_status' => 'trialing',
            'subscription_trial_started_at' => now(),
            'subscription_trial_ends_at' => $ends,
            'subscription_current_period_ends_at' => $ends,
        ]);

        $access = app(AccessResolver::class)->resolve($user);

        $this->assertSame('premium_plus', $access['purchased_plan']);
        $this->assertSame('trialing', $access['billing_status']);
        $this->assertTrue($access['trial']['active']);
        $this->assertSame('subscription_trial', $access['trial']['clock']);
        $this->assertSame('trial', $access['access_source']);
        $this->assertSame(
            AccessGrant::SOURCE_TRIAL,
            AccessGrant::query()->where('owner_user_id', $user->id)->where('source', 'trial')->value('source'),
        );
        $this->assertNotSame('trial', $access['purchased_plan']);
    }

    public function test_lifetime_grant_has_no_artificial_expiry_and_keeps_stored_rights(): void
    {
        $user = User::factory()->lifetime()->create();
        $access = app(AccessResolver::class)->resolve($user);

        $this->assertSame('lifetime', $access['billing_status']);
        $this->assertSame('premium_plus', $access['purchased_plan']);
        $this->assertSame('lifetime', $access['access_source']);
        $this->assertNull($access['billing']['period_ends_at']);
        $this->assertNull(
            AccessGrant::query()->where('owner_user_id', $user->id)->where('source', 'lifetime')->value('ends_at'),
        );
        $this->assertTrue($user->fresh()->hasProAccess());
        $this->assertTrue($user->fresh()->hasPaidAccess());
    }

    public function test_sync_maps_current_premium_price_ids_without_using_display_names(): void
    {
        $user = User::factory()->create();
        app(StripeSubscriptionSync::class)->apply($user, [
            'id' => 'sub_premium_month',
            'status' => 'active',
            'customer' => 'cus_premium_month',
            'current_period_start' => now()->subDay()->timestamp,
            'current_period_end' => now()->addMonth()->timestamp,
            'cancel_at_period_end' => false,
            'metadata' => ['plan' => 'Mutqin Pro monthly'],
            'items' => [
                'data' => [[
                    'price' => ['id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql'],
                    'current_period_end' => now()->addMonth()->timestamp,
                ]],
            ],
        ], time(), true);

        $fresh = $user->fresh();
        $this->assertSame('premium_monthly', $fresh->subscription_plan);
        $this->assertSame('premium', $fresh->subscription_tier);
        $this->assertSame('premium', app(AccessResolver::class)->resolve($fresh)['purchased_plan']);
    }

    public function test_unresolved_legacy_price_preserves_stored_tier(): void
    {
        $user = User::factory()->create([
            'subscription_tier' => 'premium',
            'subscription_status' => 'active',
            'subscription_plan' => 'premium_monthly',
            'stripe_price_id' => 'price_1UY4m0GnjnR8GCMXlzedCo7N',
            'subscription_current_period_ends_at' => now()->addMonth(),
        ]);

        app(StripeSubscriptionSync::class)->apply($user, [
            'id' => 'sub_legacy_unresolved',
            'status' => 'active',
            'customer' => 'cus_legacy_unresolved',
            'current_period_end' => now()->addMonth()->timestamp,
            'items' => ['data' => [['price' => ['id' => 'price_1UY4m0GnjnR8GCMXlzedCo7N']]]],
        ], time(), true);

        $this->assertSame('premium', $user->fresh()->subscription_tier);
        $this->assertTrue($user->fresh()->hasPremiumAccess());
        $this->assertFalse($user->fresh()->hasProAccess());
    }

    public function test_cancel_at_matching_period_end_keeps_access_until_that_clock(): void
    {
        $end = now()->addDays(5);
        $user = User::factory()->premium()->create();

        app(StripeSubscriptionSync::class)->apply($user, [
            'id' => 'sub_cancel_at',
            'status' => 'active',
            'customer' => 'cus_cancel_at',
            'cancel_at' => $end->timestamp,
            'cancel_at_period_end' => false,
            'items' => [
                'data' => [[
                    'price' => ['id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql'],
                    'current_period_start' => now()->subDay()->timestamp,
                    'current_period_end' => $end->timestamp,
                ]],
            ],
        ], time(), true);

        $fresh = $user->fresh();
        $this->assertTrue($fresh->subscription_cancel_at_period_end);
        $this->assertTrue($fresh->hasPremiumAccess());
        $this->assertSame('premium', app(AccessResolver::class)->resolve($fresh)['purchased_plan']);
    }

    public function test_free_user_is_denied_plus_apis_and_locked_progress_payloads(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson('/api/memorisation/weak-spots')
            ->assertForbidden()
            ->assertJsonPath('reason', 'plan_required');

        $this->actingAs($user)
            ->getJson('/api/analytics/advanced')
            ->assertForbidden()
            ->assertJsonPath('feature', 'analytics.advanced');

        $this->actingAs($user)
            ->get('/memorisation/audio-download?url=https://cdn.islamic.network/quran/audio/128/ar.alafasy/1.mp3')
            ->assertForbidden();

        $progress = $this->actingAs($user)->getJson('/api/dashboard/individual-progress')->assertOk()->json();
        $this->assertSame('locked', $progress['weak']['mode'] ?? null);
        $this->assertSame([], $progress['weak']['items'] ?? null);
        $this->assertSame([], $progress['weak']['resolved'] ?? null);
        $this->assertFalse($progress['access']['weak_area_analysis'] ?? true);
    }

    public function test_assessment_ownership_is_enforced(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $assessment = MemorisationAssessment::query()->create([
            'user_id' => $owner->id,
            'surah_number' => 1,
            'start_ayah' => 1,
            'end_ayah' => 1,
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'overall_accuracy' => 90,
        ]);

        $this->actingAs($other)
            ->getJson('/api/memorisation/assessments/'.$assessment->id)
            ->assertForbidden();

        $this->actingAs($owner)
            ->getJson('/api/memorisation/assessments/'.$assessment->id)
            ->assertOk();
    }

    public function test_role_switch_does_not_grant_personal_plus_or_drop_classroom_scope(): void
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

        $this->assertFalse($teacher->fresh()->hasProAccess());
        $this->assertSame('free', app(AccessResolver::class)->resolve($teacher->fresh())['grant_plan']);

        $classroom = app(AccessResolver::class)->resolve($teacher->fresh(), AccessResolver::SCOPE_CLASSROOM);
        $this->assertSame('classroom', $classroom['scope']);
        $this->assertArrayHasKey('assigned_ai_assessment', $classroom['usage']);
        $this->assertFalse($classroom['usage']['assigned_ai_assessment']['unlimited']);

        $plus = User::factory()->pro()->create([
            'account_role' => AccountRole::Teacher->value,
        ]);
        $plusClassroom = app(AccessResolver::class)->resolve($plus, AccessResolver::SCOPE_CLASSROOM);
        $this->assertSame('premium_plus', $plusClassroom['grant_plan']);
        $this->assertFalse($plusClassroom['usage']['assigned_ai_assessment']['unlimited']);
        $this->assertSame(
            max(0, (int) config('mutqin.assigned_ai.checks_per_day', 20)),
            $plusClassroom['usage']['assigned_ai_assessment']['limit'],
        );
    }

    public function test_find_ayah_retries_are_idempotent_and_cannot_bypass_the_limit(): void
    {
        config(['billing.limits.free.find_ayah_per_day' => 1]);
        $user = User::factory()->create();
        $entitlement = app(SubscriptionEntitlement::class);

        $first = $entitlement->consumeSubmittedFindAyah($user, 'same-search');
        $retry = $entitlement->consumeSubmittedFindAyah($user, 'same-search');
        $second = $entitlement->consumeSubmittedFindAyah($user, 'other-search');

        $this->assertTrue($first['allowed']);
        $this->assertFalse($first['duplicate']);
        $this->assertTrue($retry['allowed']);
        $this->assertTrue($retry['duplicate']);
        $this->assertFalse($second['allowed']);
        $this->assertSame(1, app(UsageService::class)->consumedOnlyToday($user, SubscriptionEntitlement::FIND_AYAH));
    }

    public function test_usage_is_preserved_when_the_plan_changes_after_activation_day(): void
    {
        $user = User::factory()->create();
        $usage = app(UsageService::class);
        $this->assertTrue($usage->tryConsume($user, 'find_ayah', 5));
        $this->assertSame(1, $usage->consumedOnlyToday($user, 'find_ayah'));

        $user->forceFill([
            'subscription_tier' => 'premium',
            'subscription_status' => 'active',
            'subscription_plan' => 'premium_monthly',
            'subscription_current_period_ends_at' => now()->addMonth(),
        ])->save();

        $this->assertSame(1, $usage->consumedOnlyToday($user->fresh(), 'find_ayah'));
        $this->assertSame(10, app(EntitlementService::class)->decision($user->fresh(), 'find_ayah')['limit']);
    }

    public function test_entitlements_api_returns_the_same_resolver_decision(): void
    {
        $user = User::factory()->premium()->create();

        $this->actingAs($user)
            ->getJson('/api/entitlements')
            ->assertOk()
            ->assertJsonPath('access.purchased_plan', 'premium')
            ->assertJsonPath('access.effective_plan', 'premium')
            ->assertJsonPath('entitlements.plan', 'premium')
            ->assertJsonPath('access.limits.ayah_searches_per_day.limit', 10)
            ->assertJsonPath('access.limits.ai_checks_per_day.unlimited', false);
    }
}
