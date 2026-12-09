<?php

namespace Tests\Feature;

use App\Enums\PlatformRole;
use App\Http\Middleware\EnsureFeatureEntitlement;
use App\Models\FeatureUsageCounter;
use App\Models\User;
use App\Services\Auth\SuperAdminProvisioner;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\SubscriptionEntitlement;
use App\Services\Billing\SubscriptionService;
use App\Support\Billing\EntitlementCache;
use App\Support\Billing\PlanCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class SubscriptionFoundationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mutqin.admin_emails' => ['menacer72@gmail.com']]);
    }

    public function test_catalog_prices_trials_and_inheritance_match_the_plan_matrix(): void
    {
        $plans = app(PlanCatalog::class);

        $this->assertSame(0, config('plans.plans.free.prices.month'));
        $this->assertSame(0, config('plans.plans.free.prices.year'));
        $this->assertSame(299, config('plans.plans.premium.prices.month'));
        $this->assertSame(2691, config('plans.plans.premium.prices.year'));
        $this->assertSame(499, config('plans.plans.premium_plus.prices.month'));
        $this->assertSame(4491, config('plans.plans.premium_plus.prices.year'));
        $this->assertSame(299, config('billing.plans.premium_monthly.expected_unit_amount'));
        $this->assertSame(4491, config('billing.plans.premium_plus_yearly.expected_unit_amount'));

        $this->assertSame(0, $plans->trialDays('free'));
        $this->assertSame(0, $plans->trialDays('premium'));
        $this->assertSame(7, $plans->trialDays('premium_plus'));
        $this->assertSame(7, (int) config('billing.plans.premium_plus_monthly.trial_days'));

        $free = $plans->resolvedFeatures('free');
        $premium = $plans->resolvedFeatures('premium');
        $plus = $plans->resolvedFeatures('premium_plus');

        $this->assertSame(5, $free['ai_checks_per_day']);
        $this->assertSame(5, $free['saved_sessions']);
        $this->assertSame(5, $free['ayah_searches_per_day']);
        $this->assertSame('essential', $free['memorisation']);
        $this->assertTrue($free['translation']);
        $this->assertTrue($free['transliteration']);
        $this->assertFalse($free['word_by_word']);
        $this->assertSame('basic', $free['analytics']);
        $this->assertSame('basic', $free['achievements']);
        $this->assertFalse($free['offline_audio']);

        $this->assertTrue($premium['translation']);
        $this->assertTrue($premium['transliteration']);
        $this->assertSame('advanced', $premium['memorisation']);
        $this->assertSame('basic', $premium['achievements']);
        $this->assertTrue($premium['word_by_word']);
        $this->assertSame(20, $premium['ai_checks_per_day']);
        $this->assertSame(10, $premium['ayah_searches_per_day']);

        $this->assertNull($plus['ai_checks_per_day']);
        $this->assertNull($plus['saved_sessions']);
        $this->assertNull($plus['ayah_searches_per_day']);
        $this->assertSame('advanced', $plus['memorisation']);
        $this->assertSame('advanced', $plus['analytics']);
        $this->assertSame('all', $plus['achievements']);
        $this->assertTrue($plus['offline_audio']);
        $this->assertNull($plans->numericAllowance('pro', 'ai_assessments_per_day'));
    }

    public function test_free_premium_and_plus_feature_access_follows_the_catalog(): void
    {
        $free = User::factory()->create();
        $premium = User::factory()->premium()->create();
        $plus = User::factory()->pro()->create();
        $entitlements = app(EntitlementService::class);

        $this->assertTrue($entitlements->can($free, 'translation'));
        $this->assertTrue($entitlements->can($free, 'memorisation'));
        $this->assertFalse($entitlements->can($free, 'memorisation.advanced'));
        $this->assertFalse($entitlements->can($free, 'word_by_word'));
        $this->assertFalse($entitlements->can($free, 'analytics.advanced'));
        $this->assertTrue($entitlements->can($free, 'achievements.basic'));
        $this->assertFalse($entitlements->can($free, 'achievements.all'));
        $this->assertFalse($entitlements->can($free, 'offline_audio'));
        $this->assertSame(5, $entitlements->decision($free, 'find_ayah')['limit']);

        $this->assertTrue($entitlements->can($premium, 'word_by_word'));
        $this->assertTrue($entitlements->can($premium, 'memorisation.advanced'));
        $this->assertTrue($entitlements->can($premium, 'analytics.advanced'));
        $this->assertFalse($entitlements->can($premium, 'achievements.all'));
        $this->assertFalse($entitlements->can($premium, 'offline_audio'));
        $this->assertSame(10, $entitlements->decision($premium, 'find_ayah')['limit']);

        $this->assertTrue($entitlements->can($plus, 'offline_audio'));
        $this->assertTrue($entitlements->can($plus, 'achievements.all'));
        $this->assertTrue($entitlements->decision($plus, 'ai_assessment')['unlimited']);
        $this->assertNull($entitlements->decision($plus, 'saved_sessions')['limit']);
    }

    public function test_unrecognised_features_are_denied_including_for_super_admin(): void
    {
        $admin = $this->superAdmin();
        $decision = app(EntitlementService::class)->decision($admin, 'drop_database');

        $this->assertFalse($decision['allowed']);
        $this->assertFalse($decision['recognised']);
        $this->assertFalse($decision['upgrade_prompt']);
        $this->assertSame(EntitlementService::SOURCE_DENIED, $decision['source']);
        $this->assertFalse($admin->can('use-feature', 'drop_database'));
    }

    public function test_super_admin_override_is_unlimited_and_does_not_consume_allowances(): void
    {
        $admin = $this->superAdmin([
            'subscription_tier' => 'premium',
            'subscription_status' => 'canceled',
            'subscription_current_period_ends_at' => now()->subDay(),
        ]);

        $this->assertSame(PlatformRole::SuperAdmin, $admin->platformRole());
        $this->assertSame('free', $admin->billingSubscriptionTier());
        $this->assertSame('pro', $admin->effectiveSubscriptionTier());
        $this->assertTrue($admin->hasProAccess());

        $entitlements = app(EntitlementService::class);
        $decision = $entitlements->decision($admin, 'offline_audio');
        $this->assertTrue($decision['allowed']);
        $this->assertSame(EntitlementService::SOURCE_SUPER_ADMIN, $decision['source']);
        $this->assertFalse($decision['consumes_allowance']);
        $this->assertFalse($decision['upgrade_prompt']);

        $snapshot = $entitlements->snapshot($admin);
        $this->assertFalse($snapshot['upgrade_prompt']);
        $this->assertFalse($snapshot['expired']);
        $this->assertFalse($snapshot['on_trial']);
        $this->assertNull($snapshot['allowances']['ai_checks_per_day']);
        $this->assertNull($snapshot['allowances']['saved_sessions']);
        $this->assertNull($snapshot['allowances']['ayah_searches_per_day']);
        $this->assertSame('free', $snapshot['billing_tier']);

        $usage = app(SubscriptionEntitlement::class);
        $this->assertTrue($usage->consumeFindAyah($admin));
        $this->assertSame(0, FeatureUsageCounter::query()->where('user_id', $admin->id)->where('feature', 'find_ayah')->count());
        $this->assertSame(1, (int) FeatureUsageCounter::query()->where('user_id', $admin->id)->where('feature', 'provider_find_ayah')->value('consumed'));

        $profile = $this->actingAs($admin)->get(route('profile.show', ['legacy' => 1]));
        $profile->assertOk();
        $this->assertStringNotContainsString('href="'.route('pricing').'">Upgrade to Pro', $profile->getContent());
    }

    public function test_email_alone_or_an_unverified_flag_does_not_grant_the_override(): void
    {
        $mailbox = User::factory()->create([
            'email' => 'menacer72@gmail.com',
            'is_admin' => false,
        ]);

        $this->assertSame(PlatformRole::Member, $mailbox->platformRole());
        $this->assertFalse($mailbox->hasProAccess());
        $this->assertFalse(app(EntitlementService::class)->overridesSubscription($mailbox));

        $mailbox->forceFill([
            'is_admin' => true,
            'email_verified_at' => null,
        ])->save();

        $unverified = $mailbox->fresh();
        $this->assertTrue($unverified->hasPersistedAdminRole());
        $this->assertSame(PlatformRole::Member, $unverified->platformRole());
        $this->assertFalse($unverified->hasProAccess());
    }

    public function test_profile_and_create_cannot_escalate_into_super_admin(): void
    {
        $user = User::factory()->create([
            'email' => 'learner@example.com',
            'is_admin' => false,
        ]);

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => $user->name,
                'email' => $user->email,
                'is_admin' => true,
                'platform_role' => 'super_admin',
                'role' => 'super_admin',
                'account_role' => 'teacher',
            ])
            ->assertRedirect();

        $fresh = $user->fresh();
        $this->assertFalse($fresh->hasPersistedAdminRole());
        $this->assertSame(PlatformRole::Member, $fresh->platformRole());
        $this->assertNotSame('teacher', $fresh->account_role?->value ?? $fresh->account_role);

        $created = User::query()->create([
            'name' => 'Escalation',
            'email' => 'escalation@example.com',
            'password' => 'password',
            'is_admin' => true,
        ]);

        $this->assertFalse($created->fresh()->hasPersistedAdminRole());
    }

    public function test_existing_operator_is_provisioned_without_changing_subscription_rows(): void
    {
        $user = User::factory()->create([
            'email' => 'Menacer72@gmail.com',
            'email_verified_at' => null,
            'is_admin' => false,
            'subscription_tier' => 'premium',
            'subscription_status' => 'active',
            'subscription_plan' => 'premium_monthly',
        ]);

        $updated = app(SuperAdminProvisioner::class)->provisionExisting();

        $fresh = $user->fresh();
        $this->assertSame(1, $updated);
        $this->assertTrue($fresh->hasPersistedAdminRole());
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertSame('premium', $fresh->subscription_tier);
        $this->assertSame('active', $fresh->subscription_status);
        $this->assertSame('premium_monthly', $fresh->subscription_plan);
        $this->assertSame(PlatformRole::SuperAdmin, $fresh->platformRole());
        $this->assertSame(0, app(SuperAdminProvisioner::class)->provisionExisting());
    }

    public function test_teacher_and_institution_audiences_stay_separate_from_the_individual_plan(): void
    {
        $teacher = User::factory()->create(['account_role' => 'teacher']);
        $individual = User::factory()->create();
        $entitlements = app(EntitlementService::class);

        $this->assertSame('teacher', $entitlements->snapshot($teacher)['audience']);
        $this->assertSame('individual', $entitlements->snapshot($individual)['audience']);
        $this->assertFalse($entitlements->can($teacher, 'offline_audio'));
        $this->assertFalse($entitlements->can($individual, 'offline_audio', 'institution'));

        config(['plans.audiences.teacher.plan' => 'premium_plus']);

        $this->assertTrue($entitlements->can($teacher->fresh(), 'offline_audio'));
        $this->assertFalse($entitlements->can($individual->fresh(), 'offline_audio'));
        $this->assertSame('premium_plus', $entitlements->snapshot($teacher->fresh())['plan']);
        $this->assertSame('free', $teacher->fresh()->billingSubscriptionTier());
    }

    public function test_subscription_changes_invalidate_entitlement_versions(): void
    {
        $user = User::factory()->create();
        $before = app(EntitlementCache::class)->version($user);

        $user->forceFill([
            'subscription_tier' => 'premium',
            'subscription_status' => 'active',
            'subscription_plan' => 'premium_monthly',
            'subscription_current_period_ends_at' => now()->addMonth(),
        ])->save();

        $this->assertGreaterThan($before, app(EntitlementCache::class)->version($user->fresh()));
        $this->assertSame('premium', app(SubscriptionService::class)->billingTier($user->fresh()));
        $this->assertFalse(app(SubscriptionService::class)->expired($user->fresh()));
    }

    public function test_feature_middleware_denies_missing_plan_features_and_unknown_names(): void
    {
        $free = User::factory()->create();
        $plus = User::factory()->pro()->create();

        $this->assertSame(403, $this->featureResponse($free, 'offline_audio')->getStatusCode());
        $this->assertSame('plan_required', $this->featureResponse($free, 'offline_audio')->getData(true)['reason']);
        $this->assertSame(200, $this->featureResponse($plus, 'offline_audio')->getStatusCode());
        $this->assertSame(403, $this->featureResponse($plus, 'not_a_feature')->getStatusCode());
        $this->assertSame('denied', $this->featureResponse($plus, 'not_a_feature')->getData(true)['reason']);
        $this->assertSame(200, $this->featureResponse($this->superAdmin(), 'offline_audio')->getStatusCode());
    }

    private function superAdmin(array $overrides = []): User
    {
        return User::factory()->admin()->create(array_merge([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
        ], $overrides));
    }

    private function featureResponse(User $user, string $feature): Response
    {
        $request = Request::create('/feature-check', 'GET');
        $request->headers->set('Accept', 'application/json');
        $request->setUserResolver(fn () => $user);

        return app(EnsureFeatureEntitlement::class)->handle(
            $request,
            fn () => response('ok', 200),
            $feature
        );
    }
}
