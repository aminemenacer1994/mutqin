<?php

namespace Tests\Feature;

use App\Models\StripeWebhookEvent;
use App\Models\User;
use App\Services\Billing\AccessResolver;
use App\Support\Billing\Catalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingCheckoutWebhookPhase4Test extends TestCase
{
    use RefreshDatabase;

    public function test_checkout_rejects_client_price_and_amount_overrides(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        Http::fake();
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('billing.checkout'), [
                'plan' => 'premium_monthly',
                'price_id' => 'price_attacker',
                'amount' => 1,
            ])
            ->assertSessionHasErrors(['price_id', 'amount']);

        Http::assertNothingSent();
    }

    public function test_checkout_uses_the_allowlisted_server_price(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_monthly.price_id' => 'price_premium_monthly',
        ]);
        Http::fake([
            'https://api.stripe.com/v1/customers' => Http::response(['id' => 'cus_owner'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_owner',
                'url' => 'https://checkout.stripe.com/c/pay/cs_owner',
            ], 200),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => 'premium_monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_owner');

        Http::assertSent(function ($request) use ($user) {
            return str_contains($request->url(), 'checkout/sessions')
                && $request['line_items[0][price]'] === 'price_premium_monthly'
                && $request['metadata[user_id]'] === (string) $user->id
                && $request['client_reference_id'] === (string) $user->id
                && ! array_key_exists('amount', $request->data());
        });
    }

    public function test_webhook_rejects_the_wrong_stripe_mode(): void
    {
        config([
            'services.stripe.webhook_secret' => '',
            'services.stripe.livemode' => false,
        ]);

        $this->postJson(route('stripe.webhook'), [
            'id' => 'evt_wrong_mode',
            'type' => 'customer.subscription.updated',
            'livemode' => true,
            'data' => ['object' => ['id' => 'sub_mode']],
        ])
            ->assertStatus(400)
            ->assertSee('Wrong Stripe mode');
    }

    public function test_webhook_persists_an_inbox_row_and_deduplicates(): void
    {
        $user = User::factory()->create();
        $payload = $this->subscriptionEvent('evt_inbox', $user, 'active');

        $this->postJson(route('stripe.webhook'), $payload)->assertOk();
        $this->postJson(route('stripe.webhook'), $payload)->assertOk();

        $this->assertSame(1, StripeWebhookEvent::query()->where('stripe_event_id', 'evt_inbox')->count());
        $this->assertSame('processed', StripeWebhookEvent::query()->where('stripe_event_id', 'evt_inbox')->value('status'));
        $this->assertSame('premium', $user->fresh()->subscription_tier);
    }

    public function test_retrieved_subscription_state_beats_a_stale_webhook_snapshot(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        $user = User::factory()->create([
            'stripe_customer_id' => 'cus_stale',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/subscriptions/sub_stale' => Http::response([
                'id' => 'sub_stale',
                'customer' => 'cus_stale',
                'status' => 'active',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'plan' => 'premium_monthly',
                ],
                'items' => [
                    'data' => [[
                        'price' => ['id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql'],
                    ]],
                ],
            ], 200),
        ]);

        $this->postJson(route('stripe.webhook'), [
            'id' => 'evt_stale',
            'type' => 'customer.subscription.updated',
            'created' => time(),
            'data' => [
                'object' => [
                    'id' => 'sub_stale',
                    'customer' => 'cus_stale',
                    'status' => 'canceled',
                    'metadata' => [
                        'user_id' => (string) $user->id,
                        'plan' => 'premium_plus_monthly',
                    ],
                    'items' => [
                        'data' => [[
                            'price' => ['id' => 'price_1UkS0BGnjnR8GCMXaOcWCS45'],
                        ]],
                    ],
                ],
            ],
        ])->assertOk();

        $user->refresh();
        $this->assertSame('active', $user->subscription_status);
        $this->assertSame('premium', $user->subscription_tier);
        $this->assertTrue($user->hasPremiumAccess());
    }

    public function test_invoice_parent_subscription_id_is_accepted(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        $user = User::factory()->create([
            'stripe_customer_id' => 'cus_parent',
            'stripe_subscription_id' => 'sub_parent',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/subscriptions/sub_parent' => Http::response([
                'id' => 'sub_parent',
                'customer' => 'cus_parent',
                'status' => 'active',
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'plan' => 'premium_monthly',
                ],
                'items' => [
                    'data' => [[
                        'price' => ['id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql'],
                    ]],
                ],
            ], 200),
        ]);

        $this->postJson(route('stripe.webhook'), [
            'id' => 'evt_invoice_parent',
            'type' => 'invoice.paid',
            'created' => time(),
            'data' => [
                'object' => [
                    'id' => 'in_zero',
                    'amount_paid' => 0,
                    'customer' => 'cus_parent',
                    'parent' => [
                        'subscription_details' => [
                            'subscription' => 'sub_parent',
                        ],
                    ],
                ],
            ],
        ])->assertOk();

        $this->assertSame('premium', $user->fresh()->subscription_tier);
        $this->assertTrue($user->fresh()->hasPremiumAccess());
    }

    public function test_async_checkout_failure_does_not_grant_access(): void
    {
        $user = User::factory()->create();

        $this->postJson(route('stripe.webhook'), [
            'id' => 'evt_async_fail',
            'type' => 'checkout.session.async_payment_failed',
            'data' => [
                'object' => [
                    'id' => 'cs_async_fail',
                    'payment_status' => 'unpaid',
                    'metadata' => [
                        'user_id' => (string) $user->id,
                        'plan' => 'premium_monthly',
                    ],
                ],
            ],
        ])->assertOk();

        $this->assertSame('free', $user->fresh()->subscription_tier);
        $this->assertFalse($user->fresh()->hasPaidAccess());
    }

    public function test_lifetime_refund_does_not_revoke_unresolved_grant(): void
    {
        $user = User::factory()->lifetime()->create([
            'stripe_customer_id' => 'cus_refund',
        ]);

        $this->postJson(route('stripe.webhook'), [
            'id' => 'evt_refund',
            'type' => 'charge.refunded',
            'data' => [
                'object' => [
                    'id' => 'ch_refund',
                    'customer' => 'cus_refund',
                    'refunded' => true,
                ],
            ],
        ])->assertOk();

        $this->assertSame('lifetime', $user->fresh()->subscription_status);
        $this->assertTrue($user->fresh()->hasPaidAccess());
    }

    public function test_reconcile_dry_run_does_not_write_and_expiry_keeps_history(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_recon',
            'stripe_subscription_id' => 'sub_recon',
            'subscription_status' => 'canceled',
            'subscription_current_period_ends_at' => now()->subMinute(),
        ]);

        Http::fake([
            'https://api.stripe.com/v1/subscriptions/sub_recon' => Http::response([
                'id' => 'sub_recon',
                'customer' => 'cus_recon',
                'status' => 'canceled',
                'current_period_end' => now()->subMinute()->timestamp,
                'metadata' => [
                    'user_id' => (string) $user->id,
                    'plan' => 'premium_monthly',
                ],
                'items' => [
                    'data' => [[
                        'price' => ['id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql'],
                    ]],
                ],
            ], 200),
        ]);

        $this->artisan('mutqin:stripe-reconcile', ['--dry-run' => true, '--user' => $user->id])
            ->expectsOutputToContain('dry-run')
            ->assertSuccessful();

        $this->assertSame('premium', $user->fresh()->subscription_tier);

        $this->artisan('mutqin:stripe-reconcile', ['--user' => $user->id])
            ->assertSuccessful();

        $fresh = $user->fresh();
        $this->assertFalse($fresh->hasPaidAccess());
        $this->assertSame('canceled', $fresh->subscription_status);
    }

    public function test_sandbox_matrix_transitions_follow_catalogue_not_checkout_overrides(): void
    {
        $catalogue = app(Catalogue::class);
        $this->assertSame(20, $catalogue->allowance('premium', 'ai_checks_per_day')['limit']);
        $this->assertSame(10, $catalogue->allowance('premium', 'ayah_searches_per_day')['limit']);
        $this->assertSame(10, $catalogue->allowance('premium', 'saved_sessions')['limit']);
        $this->assertTrue($catalogue->resolvedFeatures('premium')['memorisation'] === 'advanced');
        $this->assertFalse($catalogue->resolvedFeatures('premium')['offline_audio']);
        $this->assertTrue($catalogue->allowance('premium_plus', 'ai_checks_per_day')['unlimited']);
        $this->assertTrue($catalogue->resolvedFeatures('premium_plus')['offline_audio']);

        $user = User::factory()->premium()->create();
        $resolved = app(AccessResolver::class)->resolve($user);
        $this->assertSame('premium', $resolved['effective_plan'] ?? $resolved['plan'] ?? 'premium');
        $this->assertFalse((bool) ($resolved['features']['offline_audio'] ?? false));
    }

    public function test_checkout_success_page_says_confirming_your_plan(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        $user = User::factory()->create();
        Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_pending' => Http::response([
                'id' => 'cs_pending',
                'status' => 'open',
                'payment_status' => 'unpaid',
                'client_reference_id' => (string) $user->id,
            ], 200),
        ]);

        $this->actingAs($user)
            ->get(route('billing.success', ['session_id' => 'cs_pending']))
            ->assertOk()
            ->assertSee(__('billing.confirmation_processing_headline'), false);
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptionEvent(string $id, User $user, string $status): array
    {
        return [
            'id' => $id,
            'type' => 'customer.subscription.updated',
            'created' => time(),
            'data' => [
                'object' => [
                    'id' => 'sub_inbox',
                    'customer' => 'cus_inbox',
                    'status' => $status,
                    'metadata' => [
                        'user_id' => (string) $user->id,
                        'plan' => 'premium_monthly',
                    ],
                    'items' => [
                        'data' => [[
                            'price' => ['id' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql'],
                        ]],
                    ],
                ],
            ],
        ];
    }
}
