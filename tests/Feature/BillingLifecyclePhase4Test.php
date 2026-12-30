<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\MemorisationProgress;
use App\Models\User;
use App\Services\Billing\SubscriptionService;
use App\Support\Billing\SubscriptionAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingLifecyclePhase4Test extends TestCase
{
    use RefreshDatabase;

    public function test_lifetime_checkout_stays_closed_until_the_flag_allows_it(): void
    {
        config([
            'billing.lifetime_billing_enabled' => false,
            'billing.plans.premium_lifetime.purchasable' => false,
            'billing.plans.premium_plus_lifetime.purchasable' => false,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('pricing'))
            ->post(route('checkout'), ['plan' => 'premium_plus_lifetime'])
            ->assertRedirect(route('pricing'))
            ->assertSessionHasErrors('plan');
    }

    public function test_checkout_return_without_confirmed_payment_does_not_grant_access(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        $user = User::factory()->create();

        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_open' => Http::response([
                'id' => 'cs_open',
                'status' => 'open',
                'payment_status' => 'unpaid',
                'client_reference_id' => (string) $user->id,
                'subscription' => 'sub_unconfirmed',
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('billing.success', ['session_id' => 'cs_open']))
            ->assertOk()
            ->assertSee(__('billing.confirmation_processing_headline'), false);

        $this->assertSame('free', $user->fresh()->subscription_tier);
        $this->assertFalse($user->fresh()->hasPaidAccess());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/subscriptions/'));
    }

    public function test_premium_plus_trial_is_seven_days_once_and_then_returns_to_free(): void
    {
        config(['billing.plans.premium_plus_monthly.price_id' => 'price_plus']);
        $user = User::factory()->create(['stripe_customer_id' => 'cus_trial']);
        $progress = MemorisationProgress::query()->create([
            'user_id' => $user->id,
            'surah_number' => 1,
            'ayah_number' => 1,
            'status' => 'memorised',
        ]);
        $start = now()->subDay()->timestamp;
        $end = now()->addDays(6)->timestamp;

        $this->postJson(route('stripe.webhook'), $this->subscriptionPayload('evt_trial_start', $user, [
            'status' => 'trialing',
            'plan' => 'premium_plus_monthly',
            'trial_start' => $start,
            'trial_end' => $end,
            'current_period_start' => $start,
            'current_period_end' => $end,
            'price_id' => 'price_plus',
        ], $start))->assertOk();

        $user->refresh();
        $this->assertTrue($user->hasProAccess());
        $this->assertSame($start, $user->subscription_trial_started_at?->timestamp);
        $this->assertSame($end, $user->subscription_trial_ends_at?->timestamp);
        $this->assertNotNull($user->premium_plus_trial_used_at);
        $this->assertGreaterThan(1, Cache::get('entitlements:version:'.$user->id));

        $this->postJson(route('stripe.webhook'), $this->subscriptionPayload('evt_trial_paid', $user, [
            'status' => 'active',
            'plan' => 'premium_plus_monthly',
            'trial_start' => null,
            'trial_end' => null,
            'current_period_end' => now()->addMonth()->timestamp,
            'price_id' => 'price_plus',
        ], $end + 10))->assertOk();

        $user->refresh();
        $this->assertSame($start, $user->subscription_trial_started_at?->timestamp);
        $this->assertSame($end, $user->subscription_trial_ends_at?->timestamp);
        $this->assertTrue($user->hasProAccess());

        $this->postJson(route('stripe.webhook'), $this->subscriptionPayload('evt_trial_expired', $user, [
            'status' => 'canceled',
            'plan' => 'premium_plus_monthly',
            'cancel_at_period_end' => false,
            'current_period_end' => now()->subMinute()->timestamp,
            'price_id' => 'price_plus',
        ], $end + 20))->assertOk();

        $user->refresh();
        $this->assertSame('free', $user->subscription_tier);
        $this->assertFalse($user->hasPaidAccess());
        $this->assertDatabaseHas('memorisation_progress', [
            'id' => $progress->id,
            'user_id' => $user->id,
            'status' => 'memorised',
        ]);
    }

    public function test_a_used_trial_is_not_offered_again(): void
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

        $user = User::factory()->create([
            'premium_plus_trial_used_at' => now()->subDays(8),
        ]);

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_once');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'checkout/sessions')
                && ! array_key_exists('subscription_data[trial_period_days]', $request->data());
        });
    }

    public function test_super_admin_is_unrestricted_without_a_trial_or_payment(): void
    {
        config([
            'mutqin.admin_emails' => ['menacer72@gmail.com'],
            'services.stripe.secret_key' => 'sk_test',
            'billing.verify_price_on_checkout' => false,
            'billing.plans.premium_plus_monthly.price_id' => 'price_plus',
            'billing.plans.premium_plus_monthly.trial_days' => 7,
        ]);

        Http::fake([
            'https://api.stripe.com/v1/customers' => Http::response(['id' => 'cus_admin'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_admin',
                'url' => 'https://checkout.stripe.com/c/pay/cs_admin',
            ], 200),
        ]);

        $admin = User::factory()->admin()->create([
            'email' => 'menacer72@gmail.com',
        ]);

        $this->assertTrue($admin->hasProAccess());
        $this->assertSame('free', $admin->billingSubscriptionTier());
        $this->assertFalse(app(SubscriptionService::class)->onTrial($admin));
        $this->assertFalse(app(SubscriptionService::class)->expired($admin));

        $this->actingAs($admin)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_admin');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'checkout/sessions')
                && ! array_key_exists('subscription_data[trial_period_days]', $request->data());
        });
        $this->assertNull($admin->fresh()->premium_plus_trial_used_at);
    }

    public function test_past_due_access_follows_the_configured_grace_period(): void
    {
        $user = User::factory()->pro()->create([
            'subscription_status' => 'past_due',
            'subscription_current_period_ends_at' => now()->subDay(),
        ]);

        config(['billing.payment_grace_days' => 0]);
        $this->assertFalse(SubscriptionAccess::grantsPaidAccess($user));

        config(['billing.payment_grace_days' => 3]);
        $this->assertTrue(SubscriptionAccess::grantsPaidAccess($user->fresh()));

        Carbon::setTestNow(now()->addDays(5));
        $this->assertFalse(SubscriptionAccess::grantsPaidAccess($user->fresh()));
        Carbon::setTestNow();
    }

    public function test_unpaid_upgrade_does_not_raise_the_tier(): void
    {
        config(['billing.plans.premium_monthly.price_id' => 'price_premium']);
        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_up',
            'stripe_subscription_id' => 'sub_up',
        ]);

        $this->postJson(route('stripe.webhook'), $this->subscriptionPayload('evt_pending_upgrade', $user, [
            'status' => 'active',
            'plan' => 'premium_plus_monthly',
            'price_id' => 'price_premium',
            'pending_update' => ['billing_cycle_anchor' => time()],
        ]))->assertOk();

        $user->refresh();
        $this->assertSame('premium', $user->subscription_tier);
        $this->assertFalse($user->hasProAccess());
    }

    public function test_upgrade_uses_stripe_proration_and_applies_after_payment(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'services.stripe.livemode' => false,
            'billing.verify_price_on_checkout' => true,
            'billing.plans.premium_plus_monthly.price_id' => 'price_plus',
            'billing.plans.premium_monthly.price_id' => 'price_premium',
        ]);

        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_change',
            'stripe_subscription_id' => 'sub_change',
        ]);

        Http::fake(function ($request) use ($user) {
            $url = $request->url();
            if (str_contains($url, '/prices/price_plus')) {
                return Http::response($this->price('price_plus', 499), 200);
            }
            if ($request->method() === 'GET' && str_contains($url, '/subscriptions/sub_change')) {
                return Http::response([
                    'id' => 'sub_change',
                    'customer' => 'cus_change',
                    'status' => 'active',
                    'metadata' => ['user_id' => (string) $user->id, 'plan' => 'premium_monthly'],
                    'items' => ['data' => [['id' => 'si_change', 'price' => ['id' => 'price_premium']]]],
                ], 200);
            }
            if ($request->method() === 'POST' && str_contains($url, '/subscriptions/sub_change')) {
                return Http::response([
                    'id' => 'sub_change',
                    'customer' => 'cus_change',
                    'status' => 'active',
                    'metadata' => ['user_id' => (string) $user->id, 'plan' => 'premium_plus_monthly'],
                    'items' => ['data' => [['id' => 'si_change', 'price' => ['id' => 'price_plus']]]],
                    'current_period_end' => now()->addMonth()->timestamp,
                ], 200);
            }

            return Http::response(['error' => ['message' => 'unexpected '.$url]], 500);
        });

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect(route('billing.plan-change', ['plan' => 'premium_plus_monthly']));

        $this->actingAs($user)
            ->post(route('billing.plan-change.confirm'), ['plan' => 'premium_plus_monthly', 'confirm' => '1'])
            ->assertRedirect(route('profile.show').'#subscription')
            ->assertSessionHas('billing_status', __('billing.upgrade_applied'));

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && str_contains($request->url(), '/subscriptions/sub_change')
                && $request['proration_behavior'] === 'always_invoice'
                && $request['payment_behavior'] === 'pending_if_incomplete'
                && $request['items[0][price]'] === 'price_plus';
        });

        $this->assertSame('pro', $user->fresh()->subscription_tier);
        $this->assertTrue($user->fresh()->hasProAccess());
    }

    public function test_downgrade_waits_until_the_billing_period_ends(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'services.stripe.livemode' => false,
            'billing.verify_price_on_checkout' => true,
            'billing.plans.premium_plus_monthly.price_id' => 'price_plus',
            'billing.plans.premium_monthly.price_id' => 'price_premium',
        ]);

        $end = now()->addDays(12)->timestamp;
        $user = User::factory()->pro()->create([
            'stripe_customer_id' => 'cus_down',
            'stripe_subscription_id' => 'sub_down',
            'subscription_plan' => 'premium_plus_monthly',
        ]);

        Http::fake(function ($request) use ($end) {
            $url = $request->url();
            if (str_contains($url, '/prices/price_premium')) {
                return Http::response($this->price('price_premium', 299), 200);
            }
            if ($request->method() === 'GET' && str_contains($url, '/subscriptions/sub_down')) {
                return Http::response([
                    'id' => 'sub_down',
                    'status' => 'active',
                    'schedule' => null,
                    'current_period_start' => now()->subDays(18)->timestamp,
                    'current_period_end' => $end,
                    'items' => ['data' => [['id' => 'si_down', 'price' => ['id' => 'price_plus']]]],
                ], 200);
            }
            if ($request->method() === 'POST' && str_ends_with(rtrim(parse_url($url, PHP_URL_PATH) ?: '', '/'), '/subscription_schedules')) {
                return Http::response([
                    'id' => 'sched_down',
                    'phases' => [[
                        'start_date' => now()->subDays(18)->timestamp,
                        'end_date' => $end,
                        'items' => [['price' => 'price_plus']],
                    ]],
                ], 200);
            }
            if ($request->method() === 'POST' && str_contains($url, '/subscription_schedules/sched_down')) {
                return Http::response(['id' => 'sched_down'], 200);
            }

            return Http::response(['error' => ['message' => 'unexpected '.$url]], 500);
        });

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_monthly'])
            ->assertRedirect(route('billing.plan-change', ['plan' => 'premium_monthly']));

        $this->actingAs($user)
            ->post(route('billing.plan-change.confirm'), ['plan' => 'premium_monthly', 'confirm' => '1'])
            ->assertRedirect(route('profile.show').'#subscription')
            ->assertSessionHas('billing_status', __('billing.downgrade_scheduled'));

        Http::assertSent(function ($request) {
            return $request->method() === 'POST'
                && str_contains($request->url(), '/subscription_schedules/sched_down')
                && $request['phases[0][proration_behavior]'] === 'none'
                && $request['phases[1][proration_behavior]'] === 'none'
                && $request['phases[1][items][0][price]'] === 'price_premium';
        });

        $user->refresh();
        $this->assertSame('pro', $user->subscription_tier);
        $this->assertTrue($user->hasProAccess());
        $this->assertSame('premium_monthly', $user->subscription_scheduled_plan);
        $this->assertSame($end, $user->subscription_scheduled_at?->timestamp);
    }

    public function test_profile_lists_stripe_receipts(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        $user = User::factory()->pro()->create([
            'stripe_customer_id' => 'cus_receipts',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/invoices*' => Http::response([
                'data' => [[
                    'created' => now()->timestamp,
                    'amount_paid' => 499,
                    'currency' => 'gbp',
                    'status' => 'paid',
                    'hosted_invoice_url' => 'https://pay.stripe.com/invoice/acct_test',
                    'invoice_pdf' => 'https://pay.stripe.com/invoice/acct_test/pdf',
                ]],
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('profile.show', ['legacy' => 1]))
            ->assertOk()
            ->assertSee('£4.99', false)
            ->assertSee(__('profile.view_receipt'), false)
            ->assertSee('https://pay.stripe.com/invoice/acct_test', false);
    }

    public function test_private_beta_blocks_public_checkout_without_changing_allowances(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.teacher_beta.billing_disabled' => true,
            'mutqin.teacher_beta.ai_recite_daily_limit' => 5,
        ]);

        $outsider = User::factory()->create();

        $this->actingAs($outsider)
            ->post('https://beta.mutqin.ai/checkout', ['plan' => 'premium_plus_monthly'])
            ->assertRedirect()
            ->assertSessionHasErrors('email');

        $teacher = User::factory()->create([
            'email' => 'invited-teacher@example.com',
            'account_role' => AccountRole::Teacher,
        ]);

        $this->actingAs($teacher)
            ->post('https://beta.mutqin.ai/checkout', ['plan' => 'premium_plus_monthly'])
            ->assertNotFound();

        $this->assertSame(5, (int) config('mutqin.teacher_beta.ai_recite_daily_limit'));
        $this->assertFalse($teacher->fresh()->hasPaidAccess());
    }

    public function test_subscription_webhook_does_not_revoke_premium_lifetime(): void
    {
        $user = User::factory()->create([
            'stripe_customer_id' => 'cus_life_plus',
            'subscription_tier' => 'premium',
            'subscription_status' => 'lifetime',
            'subscription_plan' => 'premium_lifetime',
            'subscription_current_period_ends_at' => null,
        ]);

        $this->postJson(route('stripe.webhook'), $this->subscriptionPayload('evt_life_ignore', $user, [
            'status' => 'canceled',
            'plan' => 'premium_monthly',
        ]))->assertOk();

        $user->refresh();
        $this->assertSame('lifetime', $user->subscription_status);
        $this->assertSame('premium_lifetime', $user->subscription_plan);
        $this->assertTrue($user->hasPremiumAccess());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function subscriptionPayload(string $id, User $user, array $overrides = [], ?int $created = null): array
    {
        return [
            'id' => $id,
            'type' => 'customer.subscription.updated',
            'created' => $created ?? time(),
            'data' => [
                'object' => [
                    'id' => 'sub_phase4',
                    'customer' => $user->stripe_customer_id ?: 'cus_phase4',
                    'status' => $overrides['status'] ?? 'active',
                    'cancel_at_period_end' => $overrides['cancel_at_period_end'] ?? false,
                    'current_period_start' => $overrides['current_period_start'] ?? now()->subDay()->timestamp,
                    'current_period_end' => $overrides['current_period_end'] ?? now()->addMonth()->timestamp,
                    'trial_start' => $overrides['trial_start'] ?? null,
                    'trial_end' => $overrides['trial_end'] ?? null,
                    'pending_update' => $overrides['pending_update'] ?? null,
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

    /**
     * @return array<string, mixed>
     */
    private function price(string $id, int $amount): array
    {
        return [
            'id' => $id,
            'active' => true,
            'currency' => 'gbp',
            'unit_amount' => $amount,
            'type' => 'recurring',
            'livemode' => false,
            'recurring' => ['interval' => 'month'],
        ];
    }
}
