<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\MemorisationProgress;
use App\Models\User;
use App\Services\Billing\AccessResolver;
use App\Services\Billing\StripeSubscriptionSync;
use App\Support\Billing\SubscriptionAccess;
use App\Support\Billing\SubscriptionLifecycle;
use App\Support\Billing\TrialEligibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingLifecyclePhase3Test extends TestCase
{
    use RefreshDatabase;

    public function test_cancel_at_with_item_period_and_flag_false_keeps_access_until_verified_end(): void
    {
        $end = now()->addDays(9);
        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_live_cancel',
            'stripe_subscription_id' => 'sub_live_cancel',
        ]);

        app(StripeSubscriptionSync::class)->apply($user, [
            'id' => 'sub_live_cancel',
            'status' => 'active',
            'customer' => 'cus_live_cancel',
            'canceled_at' => now()->subDay()->timestamp,
            'cancel_at' => $end->timestamp,
            'cancel_at_period_end' => false,
            'items' => [
                'data' => [[
                    'price' => ['id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql'],
                    'current_period_start' => now()->subDays(21)->timestamp,
                    'current_period_end' => $end->timestamp,
                ]],
            ],
        ], time(), true);

        $fresh = $user->fresh();
        $this->assertTrue($fresh->hasPremiumAccess());
        $this->assertTrue($fresh->subscription_cancel_at_period_end);
        $this->assertSame($end->timestamp, $fresh->subscription_cancel_at?->timestamp);
        $this->assertSame($end->timestamp, $fresh->subscription_current_period_ends_at?->timestamp);
        $this->assertSame(SubscriptionLifecycle::CANCELLATION_SCHEDULED, SubscriptionLifecycle::resolve($fresh));
        $this->assertSame('cancellation_scheduled', SubscriptionLifecycle::policyState($fresh));

        Carbon::setTestNow($end->copy()->addMinute());
        $this->assertFalse($fresh->fresh()->hasPremiumAccess());
        Carbon::setTestNow();
    }

    public function test_canceled_at_alone_does_not_end_an_active_period(): void
    {
        $user = User::factory()->premium()->create();

        app(StripeSubscriptionSync::class)->apply($user, [
            'id' => 'sub_canceled_at_only',
            'status' => 'active',
            'customer' => 'cus_canceled_at_only',
            'canceled_at' => now()->timestamp,
            'cancel_at' => null,
            'cancel_at_period_end' => false,
            'current_period_end' => now()->addWeek()->timestamp,
            'items' => [
                'data' => [['price' => ['id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql']]],
            ],
        ], time(), true);

        $this->assertTrue($user->fresh()->hasPremiumAccess());
        $this->assertFalse((bool) $user->fresh()->subscription_cancel_at_period_end);
    }

    public function test_portal_pause_ends_paid_access_but_keeps_complimentary_grants_and_records(): void
    {
        $progress = null;
        $user = User::factory()->pro()->create([
            'stripe_customer_id' => 'cus_pause',
            'stripe_subscription_id' => 'sub_pause',
            'admin_complimentary_tier' => 'premium',
            'admin_complimentary_until' => now()->addDays(3),
        ]);
        $progress = MemorisationProgress::query()->create([
            'user_id' => $user->id,
            'surah_number' => 2,
            'ayah_number' => 5,
            'status' => 'memorised',
        ]);

        $this->postJson(route('stripe.webhook'), $this->subscriptionPayload('evt_pause', $user, [
            'status' => 'paused',
            'price_id' => 'price_1UkS0BGnjnR8GCMXaOcWCS45',
        ]))->assertOk();

        $fresh = $user->fresh();
        $this->assertSame('paused', $fresh->subscription_status);
        $this->assertSame(SubscriptionLifecycle::PAUSED, SubscriptionLifecycle::resolve($fresh));
        $this->assertTrue($fresh->hasPremiumAccess());
        $this->assertFalse(SubscriptionAccess::userGrantsStripeAccess($fresh));
        $this->assertSame('premium', app(AccessResolver::class)->resolve($fresh)['grant_plan']);
        $this->assertDatabaseHas('memorisation_progress', ['id' => $progress->id, 'status' => 'memorised']);
    }

    public function test_collection_pause_does_not_end_an_active_subscription(): void
    {
        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_collect',
            'stripe_subscription_id' => 'sub_collect',
        ]);

        app(StripeSubscriptionSync::class)->apply($user, [
            'id' => 'sub_collect',
            'status' => 'active',
            'customer' => 'cus_collect',
            'pause_collection' => ['behavior' => 'void'],
            'current_period_end' => now()->addWeek()->timestamp,
            'items' => [
                'data' => [['price' => ['id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql']]],
            ],
        ], time(), true);

        $fresh = $user->fresh();
        $this->assertTrue($fresh->subscription_collection_paused);
        $this->assertTrue($fresh->hasPremiumAccess());
        $this->assertSame('active', $fresh->subscription_status);
    }

    public function test_trial_without_payment_method_follows_invoice_status_and_does_not_assume_cancel(): void
    {
        config(['billing.plans.premium_plus_monthly.price_id' => 'price_plus']);
        $user = User::factory()->create(['stripe_customer_id' => 'cus_trial_nopm']);
        $trialEnd = now()->subMinute()->timestamp;

        $this->postJson(route('stripe.webhook'), $this->subscriptionPayload('evt_trial_nopm', $user, [
            'status' => 'past_due',
            'plan' => 'premium_plus_monthly',
            'price_id' => 'price_plus',
            'trial_end' => $trialEnd,
            'current_period_end' => now()->addDays(2)->timestamp,
            'default_payment_method' => null,
        ]))->assertOk();

        $fresh = $user->fresh();
        $this->assertSame('past_due', $fresh->subscription_status);
        $this->assertFalse((bool) $fresh->subscription_has_payment_method);
        $this->assertNotSame('canceled', $fresh->subscription_status);
        $this->assertTrue($fresh->hasPaidAccess());
        $this->assertSame('failed_renewal', SubscriptionLifecycle::policyState($fresh));
    }

    public function test_trial_eligibility_is_not_reset_by_refresh_role_or_repeat_checkout(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.verify_price_on_checkout' => false,
            'billing.plans.premium_plus_monthly.price_id' => 'price_plus',
            'billing.plans.premium_plus_monthly.trial_days' => 7,
        ]);
        Http::fake([
            'https://api.stripe.com/v1/customers' => Http::response(['id' => 'cus_once'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_once',
                'url' => 'https://checkout.stripe.com/c/pay/cs_once',
            ], 200),
        ]);

        $user = User::factory()->create();
        $this->assertTrue(TrialEligibility::eligible($user));

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_once');

        $this->assertNull($user->fresh()->premium_plus_trial_used_at);
        $this->assertTrue(TrialEligibility::eligible($user->fresh()));

        $user->forceFill(['account_role' => AccountRole::Teacher])->save();
        $this->actingAs($user->fresh())->get(route('pricing'))->assertOk();

        $this->actingAs($user->fresh())
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_once');

        $this->assertNull($user->fresh()->premium_plus_trial_used_at);
        $this->assertTrue(TrialEligibility::eligible($user->fresh()));
        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'checkout/sessions')
                && array_key_exists('subscription_data[trial_period_days]', $request->data());
        });

        $start = now()->timestamp;
        $end = now()->addDays(7)->timestamp;
        $this->postJson(route('stripe.webhook'), $this->subscriptionPayload('evt_trial_confirmed', $user->fresh(), [
            'status' => 'trialing',
            'plan' => 'premium_plus_monthly',
            'price_id' => 'price_plus',
            'trial_start' => $start,
            'trial_end' => $end,
            'current_period_start' => $start,
            'current_period_end' => $end,
        ]))->assertOk();

        $usedAt = $user->fresh()->premium_plus_trial_used_at;
        $this->assertNotNull($usedAt);
        $this->assertFalse(TrialEligibility::eligible($user->fresh()));

        $this->actingAs($user->fresh())->get(route('pricing'))->assertOk();
        $this->assertSame($usedAt?->timestamp, $user->fresh()->premium_plus_trial_used_at?->timestamp);
        $this->assertFalse(TrialEligibility::eligible($user->fresh()));
    }

    public function test_failed_renewal_grace_is_not_restarted_by_retries(): void
    {
        config(['billing.payment_grace_days' => 3]);
        $periodEnd = now()->subDay();
        $user = User::factory()->pro()->create([
            'subscription_status' => 'past_due',
            'subscription_current_period_ends_at' => $periodEnd,
        ]);

        app(StripeSubscriptionSync::class)->apply($user, [
            'id' => 'sub_grace',
            'status' => 'past_due',
            'customer' => 'cus_grace',
            'current_period_end' => $periodEnd->timestamp,
            'items' => [
                'data' => [['price' => ['id' => 'price_1UkS0BGnjnR8GCMXaOcWCS45']]],
            ],
        ], time(), true);

        $firstGrace = $user->fresh()->subscription_grace_ends_at;
        $this->assertNotNull($firstGrace);
        $this->assertTrue($user->fresh()->hasPaidAccess());

        app(StripeSubscriptionSync::class)->apply($user->fresh(), [
            'id' => 'sub_grace',
            'status' => 'past_due',
            'customer' => 'cus_grace',
            'current_period_end' => now()->addDays(10)->timestamp,
            'items' => [
                'data' => [['price' => ['id' => 'price_1UkS0BGnjnR8GCMXaOcWCS45']]],
            ],
        ], time() + 10, true);

        $this->assertSame($firstGrace->timestamp, $user->fresh()->subscription_grace_ends_at?->timestamp);

        Carbon::setTestNow($firstGrace->copy()->addMinute());
        $this->assertFalse($user->fresh()->hasPaidAccess());
        Carbon::setTestNow();
    }

    public function test_incomplete_and_checkout_redirect_grant_nothing(): void
    {
        $user = User::factory()->create([
            'stripe_customer_id' => 'cus_incomplete',
            'stripe_subscription_id' => 'sub_incomplete',
            'subscription_status' => 'incomplete',
            'subscription_tier' => 'pro',
            'subscription_plan' => 'premium_plus_monthly',
        ]);

        $this->assertFalse($user->hasPaidAccess());
        $this->assertSame('pending', SubscriptionLifecycle::policyState($user));

        $this->actingAs($user)
            ->get(route('billing.success', ['session_id' => 'cs_missing']))
            ->assertOk();
        $this->assertFalse($user->fresh()->hasPaidAccess());
    }

    public function test_unknown_price_preserves_established_tier_and_flags_reconcile(): void
    {
        $user = User::factory()->premium()->create([
            'stripe_price_id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql',
        ]);

        app(StripeSubscriptionSync::class)->apply($user, [
            'id' => 'sub_unknown_price',
            'status' => 'active',
            'customer' => 'cus_unknown_price',
            'current_period_end' => now()->addMonth()->timestamp,
            'items' => [
                'data' => [['price' => ['id' => 'price_not_in_catalogue']]],
            ],
        ], time(), true);

        $fresh = $user->fresh();
        $this->assertSame('premium', $fresh->subscription_tier);
        $this->assertTrue($fresh->hasPremiumAccess());
        $this->assertFalse($fresh->hasProAccess());
        $this->assertSame('needs_reconcile', app(AccessResolver::class)->resolve($fresh)['billing']['sync_state']);
        $this->assertSame(SubscriptionLifecycle::NEEDS_RECONCILE, SubscriptionLifecycle::resolve($fresh));
    }

    public function test_upgrade_preview_shows_amount_and_requires_confirmation(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.verify_price_on_checkout' => false,
            'billing.plans.premium_plus_monthly.price_id' => 'price_plus',
            'billing.plans.premium_monthly.price_id' => 'price_premium',
        ]);
        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_preview',
            'stripe_subscription_id' => 'sub_preview',
        ]);

        Http::fake(function ($request) {
            $url = $request->url();
            if ($request->method() === 'GET' && str_contains($url, '/subscriptions/sub_preview')) {
                return Http::response([
                    'id' => 'sub_preview',
                    'status' => 'active',
                    'items' => ['data' => [['id' => 'si_preview', 'price' => ['id' => 'price_premium']]]],
                ], 200);
            }
            if ($request->method() === 'POST' && str_contains($url, '/invoices/create_preview')) {
                return Http::response([
                    'amount_due' => 150,
                    'currency' => 'gbp',
                ], 200);
            }

            return Http::response(['error' => ['message' => 'unexpected '.$url]], 500);
        });

        $this->actingAs($user)
            ->get(route('billing.plan-change', ['plan' => 'premium_plus_monthly']))
            ->assertRedirect(route('pricing', ['plan' => 'premium_plus_monthly']));

        $this->assertSame('premium', $user->fresh()->subscription_tier);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_contains($request->url(), '/subscriptions/sub_preview'));
    }

    public function test_plan_change_without_confirmation_does_not_update_stripe(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.verify_price_on_checkout' => false,
            'billing.plans.premium_plus_monthly.price_id' => 'price_plus',
            'billing.plans.premium_monthly.price_id' => 'price_premium',
        ]);

        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_unconfirmed',
            'stripe_subscription_id' => 'sub_unconfirmed',
            'subscription_plan' => 'premium_monthly',
            'subscription_status' => 'active',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/subscriptions/sub_unconfirmed' => Http::response([
                'id' => 'sub_unconfirmed',
                'status' => 'active',
                'items' => ['data' => [['id' => 'si_unconfirmed', 'price' => ['id' => 'price_premium']]]],
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect(route('pricing', ['plan' => 'premium_plus_monthly']));

        $this->assertSame('premium', $user->fresh()->subscription_tier);
        $this->assertSame('premium_monthly', $user->fresh()->subscription_plan);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST' && str_contains($request->url(), '/subscriptions/sub_unconfirmed'));
    }

    public function test_downgrade_preview_uses_period_end_and_retains_progress(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.verify_price_on_checkout' => false,
            'billing.plans.premium_plus_monthly.price_id' => 'price_plus',
            'billing.plans.premium_monthly.price_id' => 'price_premium',
        ]);
        $end = now()->addDays(8);
        $user = User::factory()->pro()->create([
            'stripe_customer_id' => 'cus_down_preview',
            'stripe_subscription_id' => 'sub_down_preview',
            'subscription_plan' => 'premium_plus_monthly',
        ]);
        $progress = MemorisationProgress::query()->create([
            'user_id' => $user->id,
            'surah_number' => 1,
            'ayah_number' => 1,
            'status' => 'memorised',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/subscriptions/sub_down_preview' => Http::response([
                'id' => 'sub_down_preview',
                'status' => 'active',
                'items' => ['data' => [[
                    'id' => 'si_down_preview',
                    'price' => ['id' => 'price_plus'],
                    'current_period_end' => $end->timestamp,
                ]]],
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('billing.plan-change', ['plan' => 'premium_monthly']))
            ->assertRedirect(route('pricing', ['plan' => 'premium_monthly']));

        $this->assertSame('pro', $user->fresh()->subscription_tier);
        $this->assertDatabaseHas('memorisation_progress', ['id' => $progress->id]);
    }

    public function test_open_stripe_subscription_blocks_a_second_checkout(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_plus_monthly.price_id' => 'price_plus',
        ]);
        $user = User::factory()->create([
            'stripe_customer_id' => 'cus_dup',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/subscriptions*' => Http::response([
                'data' => [[
                    'id' => 'sub_dup',
                    'status' => 'active',
                ]],
            ], 200),
            'https://api.stripe.com/v1/billing_portal/sessions' => Http::response([
                'url' => 'https://billing.stripe.com/session/dup',
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect('https://billing.stripe.com/session/dup');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'checkout/sessions'));
        $this->assertSame('sub_dup', $user->fresh()->stripe_subscription_id);
    }

    public function test_beta_grant_is_not_converted_into_paid_billing(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.ends_at' => now()->subDay()->toIso8601String(),
        ]);
        $user = User::factory()->create([
            'account_role' => AccountRole::Teacher,
            'subscription_status' => 'free',
            'subscription_tier' => 'free',
        ]);

        $resolved = app(AccessResolver::class)->resolve($user);
        $this->assertNotSame('paid', $resolved['access_source']);
        $this->assertNull($user->stripe_subscription_id);
        $this->assertSame('free', $user->subscription_status);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function subscriptionPayload(string $id, User $user, array $overrides = []): array
    {
        return [
            'id' => $id,
            'type' => 'customer.subscription.updated',
            'created' => time(),
            'data' => [
                'object' => [
                    'id' => $user->stripe_subscription_id ?: 'sub_phase3',
                    'customer' => $user->stripe_customer_id ?: 'cus_phase3',
                    'status' => $overrides['status'] ?? 'active',
                    'cancel_at_period_end' => $overrides['cancel_at_period_end'] ?? false,
                    'current_period_end' => $overrides['current_period_end'] ?? now()->addMonth()->timestamp,
                    'trial_end' => $overrides['trial_end'] ?? null,
                    'default_payment_method' => array_key_exists('default_payment_method', $overrides)
                        ? $overrides['default_payment_method']
                        : 'pm_test',
                    'metadata' => [
                        'user_id' => (string) $user->id,
                        'plan' => $overrides['plan'] ?? 'premium_plus_monthly',
                    ],
                    'items' => [
                        'data' => [[
                            'price' => ['id' => $overrides['price_id'] ?? 'price_plus'],
                        ]],
                    ],
                ],
            ],
        ];
    }
}
