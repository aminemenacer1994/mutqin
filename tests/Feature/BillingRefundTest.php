<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingRefundTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_cannot_open_refund_preview(): void
    {
        $this->get(route('billing.refund'))->assertRedirect(route('login'));
    }

    public function test_free_account_cannot_refund(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('billing.refund'))
            ->assertOk()
            ->assertSee(__('billing.refund_unavailable'), false);

        $this->actingAs($user)
            ->post(route('billing.refund.confirm'))
            ->assertStatus(422);
    }

    public function test_lifetime_account_is_not_offered_a_self_serve_refund(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        Http::fake();

        $user = User::factory()->lifetime()->create([
            'stripe_customer_id' => 'cus_lifetime',
        ]);

        $this->actingAs($user)
            ->getJson(route('api.billing.invoices'))
            ->assertOk()
            ->assertJsonPath('refund.eligible', false)
            ->assertJsonPath('refund.reason', 'lifetime');
    }

    public function test_recent_paid_subscription_can_be_refunded(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);

        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_refundable',
            'stripe_subscription_id' => 'sub_refundable',
            'email_verified_at' => now(),
        ]);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, '/v1/invoices/in_refundable')) {
                return Http::response([
                    'id' => 'in_refundable',
                    'customer' => 'cus_refundable',
                    'amount_paid' => 299,
                    'currency' => 'gbp',
                    'charge' => 'ch_refundable',
                    'payment_intent' => 'pi_refundable',
                    'subscription' => 'sub_refundable',
                ]);
            }
            if (str_contains($url, '/v1/invoices')) {
                return Http::response([
                    'data' => [[
                        'id' => 'in_refundable',
                        'customer' => 'cus_refundable',
                        'status' => 'paid',
                        'amount_paid' => 299,
                        'currency' => 'gbp',
                        'created' => now()->subDay()->timestamp,
                        'status_transitions' => ['paid_at' => now()->subDay()->timestamp],
                        'charge' => 'ch_refundable',
                        'payment_intent' => 'pi_refundable',
                        'subscription' => 'sub_refundable',
                        'metadata' => [],
                    ]],
                ]);
            }
            if (str_contains($url, '/v1/charges/ch_refundable')) {
                return Http::response([
                    'id' => 'ch_refundable',
                    'amount' => 299,
                    'amount_refunded' => 0,
                    'refunded' => false,
                ]);
            }
            if (str_contains($url, '/v1/refunds')) {
                return Http::response([
                    'id' => 're_refundable',
                    'status' => 'succeeded',
                ]);
            }
            if (str_contains($url, '/v1/subscriptions/sub_refundable')) {
                return Http::response([
                    'id' => 'sub_refundable',
                    'status' => 'canceled',
                ]);
            }

            return Http::response(['error' => ['message' => 'unexpected '.$url]], 500);
        });

        $this->actingAs($user)
            ->get(route('billing.refund'))
            ->assertOk()
            ->assertSee(__('billing.refund_confirm'), false)
            ->assertSee('£2.99', false);

        $this->actingAs($user)
            ->post(route('billing.refund.confirm'))
            ->assertRedirect(route('progress.dashboard', ['tab' => 'profile', 'section' => 'subscription']));

        $fresh = $user->fresh();
        $this->assertSame('free', $fresh->subscription_tier);
        $this->assertFalse($fresh->hasPaidAccess());

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.stripe.com/v1/refunds'
                && $request['payment_intent'] === 'pi_refundable';
        });
    }

    public function test_refund_uses_invoice_payments_when_invoice_omits_charge_fields(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);

        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_refundable',
            'stripe_subscription_id' => 'sub_refundable',
            'email_verified_at' => now(),
        ]);

        Http::fake(function ($request) {
            $url = $request->url();
            if (str_contains($url, '/v1/invoices/in_refundable')) {
                return Http::response([
                    'id' => 'in_refundable',
                    'customer' => 'cus_refundable',
                    'amount_paid' => 299,
                    'currency' => 'gbp',
                    'parent' => [
                        'subscription_details' => [
                            'subscription' => 'sub_refundable',
                        ],
                    ],
                ]);
            }
            if (str_contains($url, '/v1/invoice_payments')) {
                return Http::response([
                    'data' => [[
                        'id' => 'inpay_refundable',
                        'status' => 'paid',
                        'payment' => [
                            'type' => 'payment_intent',
                            'payment_intent' => 'pi_refundable',
                        ],
                    ]],
                ]);
            }
            if (str_contains($url, '/v1/invoices')) {
                return Http::response([
                    'data' => [[
                        'id' => 'in_refundable',
                        'customer' => 'cus_refundable',
                        'status' => 'paid',
                        'amount_paid' => 299,
                        'currency' => 'gbp',
                        'created' => now()->subDay()->timestamp,
                        'status_transitions' => ['paid_at' => now()->subDay()->timestamp],
                        'metadata' => [],
                    ]],
                ]);
            }
            if (str_contains($url, '/v1/payment_intents/pi_refundable')) {
                return Http::response([
                    'id' => 'pi_refundable',
                    'latest_charge' => 'ch_refundable',
                ]);
            }
            if (str_contains($url, '/v1/charges/ch_refundable')) {
                return Http::response([
                    'id' => 'ch_refundable',
                    'amount' => 299,
                    'amount_refunded' => 0,
                    'refunded' => false,
                ]);
            }
            if (str_contains($url, '/v1/refunds')) {
                return Http::response([
                    'id' => 're_refundable',
                    'status' => 'succeeded',
                ]);
            }
            if (str_contains($url, '/v1/subscriptions/sub_refundable')) {
                return Http::response([
                    'id' => 'sub_refundable',
                    'status' => 'canceled',
                ]);
            }

            return Http::response(['error' => ['message' => 'unexpected '.$url]], 500);
        });

        $this->actingAs($user)
            ->post(route('billing.refund.confirm'))
            ->assertRedirect(route('progress.dashboard', ['tab' => 'profile', 'section' => 'subscription']));

        $this->assertSame('free', $user->fresh()->subscription_tier);
        $this->assertFalse($user->fresh()->hasPaidAccess());

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.stripe.com/v1/refunds'
                && $request['payment_intent'] === 'pi_refundable';
        });
    }

    public function test_subscription_refund_webhook_ends_paid_access(): void
    {
        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_hook_refund',
            'stripe_subscription_id' => 'sub_hook_refund',
        ]);

        $this->postJson(route('stripe.webhook'), [
            'id' => 'evt_sub_refund',
            'type' => 'charge.refunded',
            'data' => [
                'object' => [
                    'id' => 'ch_hook_refund',
                    'customer' => 'cus_hook_refund',
                    'amount' => 299,
                    'amount_refunded' => 299,
                    'refunded' => true,
                ],
            ],
        ])->assertOk();

        $this->assertSame('free', $user->fresh()->subscription_tier);
        $this->assertFalse($user->fresh()->hasPaidAccess());
    }
}
