<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Billing\TrialEligibility;
use App\Support\BillingIntent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingCheckoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_from_checkout(): void
    {
        $this->post(route('billing.checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect(route('login', ['plan' => 'premium_plus_monthly']))
            ->assertSessionHas(BillingIntent::SESSION_KEY, 'premium_plus_monthly');
    }

    public function test_guest_is_redirected_to_login_from_checkout_alias_route(): void
    {
        $this->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect(route('login', ['plan' => 'premium_plus_monthly']));
    }

    public function test_checkout_rejects_unknown_plan(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => 'not_a_plan'])
            ->assertSessionHasErrors('plan');
    }

    public function test_free_is_not_a_checkout_or_paid_plan_change_target(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        Http::fake();

        $user = User::factory()->pro()->create([
            'stripe_customer_id' => 'cus_existing',
            'stripe_subscription_id' => 'sub_existing',
        ]);

        $this->actingAs($user)
            ->post(route('billing.checkout'), ['plan' => 'free'])
            ->assertSessionHasErrors('plan');

        Http::assertNothingSent();
        $this->assertSame('pro', $user->fresh()->subscription_tier);
    }

    public function test_checkout_rejects_plan_when_stripe_price_is_not_configured(): void
    {
        config([
            'billing.plans.premium_monthly.price_id' => null,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('pricing'))
            ->post(route('billing.checkout'), ['plan' => 'premium_monthly'])
            ->assertRedirect(route('pricing'))
            ->assertSessionHas('billing_error', __('billing.stripe_unavailable'));
    }

    public function test_authenticated_user_can_start_premium_plus_monthly_checkout(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_plus_monthly.price_id' => 'price_premium_plus_monthly',
            'billing.plans.premium_plus_monthly.trial_days' => 7,
        ]);

        Http::fake([
            'https://api.stripe.com/v1/customers' => Http::response(['id' => 'cus_test'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test',
            ], 200),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test');

        Http::assertSent(function ($request) use ($user) {
            return str_contains($request->url(), 'checkout/sessions')
                && $request['line_items[0][price]'] === 'price_premium_plus_monthly'
                && $request['metadata[plan]'] === 'premium_plus_monthly'
                && $request['metadata[user_id]'] === (string) $user->id
                && (string) $request['subscription_data[trial_period_days]'] === '7'
                && $request['payment_method_collection'] === 'always'
                && $request['custom_text[submit][message]'] === __('billing.trial_checkout_disclosure', [
                    'days' => 7,
                    'amount' => config('billing.currency_symbol', '£').config('billing.plans.premium_plus_monthly.display_amount'),
                    'interval' => __('billing.per_month_word'),
                ])
                && $request['subscription_data[description]'] === __('billing.stripe_subscription_description')
                && str_contains((string) $request['cancel_url'], '/pricing');
        });

        $this->assertNull($user->fresh()->premium_plus_trial_used_at);
        $this->assertTrue(TrialEligibility::eligible($user->fresh()));
    }

    public function test_premium_plus_yearly_checkout_stays_closed_when_annual_billing_is_disabled(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_plus_yearly.price_id' => 'price_premium_plus_yearly',
            'billing.plans.premium_plus_yearly.purchasable' => false,
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_yearly'])
            ->assertSessionHasErrors('plan');
    }

    public function test_authenticated_user_can_start_premium_plus_yearly_checkout(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_plus_yearly.price_id' => 'price_premium_plus_yearly',
            'billing.plans.premium_plus_yearly.purchasable' => true,
            'billing.annual_billing_enabled' => true,
            'billing.plans.premium_plus_yearly.trial_days' => 7,
        ]);

        Http::fake([
            'https://api.stripe.com/v1/customers' => Http::response(['id' => 'cus_test'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test',
            ], 200),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_yearly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'checkout/sessions')
                && $request['line_items[0][price]'] === 'price_premium_plus_yearly'
                && $request['metadata[plan]'] === 'premium_plus_yearly'
                && (string) $request['subscription_data[trial_period_days]'] === '7'
                && $request['payment_method_collection'] === 'always';
        });
    }

    public function test_authenticated_user_can_start_premium_plus_lifetime_checkout(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_plus_lifetime.price_id' => 'price_premium_plus_lifetime',
            'billing.plans.premium_plus_lifetime.purchasable' => true,
        ]);

        Http::fake([
            'https://api.stripe.com/v1/customers' => Http::response(['id' => 'cus_test'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_life',
                'url' => 'https://checkout.stripe.com/c/pay/cs_life',
            ], 200),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_lifetime'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_life');

        Http::assertSent(function ($request) use ($user) {
            return str_contains($request->url(), 'checkout/sessions')
                && $request['mode'] === 'payment'
                && $request['line_items[0][price]'] === 'price_premium_plus_lifetime'
                && $request['metadata[plan]'] === 'premium_plus_lifetime'
                && $request['metadata[type]'] === 'lifetime'
                && $request['metadata[user_id]'] === (string) $user->id
                && ! array_key_exists('subscription_data[metadata][plan]', $request->data())
                && ! array_key_exists('subscription_data[trial_period_days]', $request->data())
                && $request['payment_intent_data[description]'] === __('billing.stripe_lifetime_description');
        });
    }

    public function test_lifetime_user_is_sent_to_the_portal_instead_of_another_checkout(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);

        Http::fake([
            'https://api.stripe.com/v1/billing_portal/sessions' => Http::response([
                'url' => 'https://billing.stripe.com/session/life',
            ], 200),
        ]);

        $user = User::factory()->lifetime()->create([
            'stripe_customer_id' => 'cus_life',
        ]);

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect('https://billing.stripe.com/session/life');

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'checkout/sessions'));
    }

    public function test_returning_subscriber_does_not_get_another_trial(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_plus_monthly.price_id' => 'price_premium_plus_monthly',
            'billing.plans.premium_plus_monthly.trial_days' => 7,
        ]);

        Http::fake([
            'https://api.stripe.com/v1/customers/cus_existing' => Http::response(['id' => 'cus_existing'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test',
            ], 200),
        ]);

        $user = User::factory()->create([
            'stripe_customer_id' => 'cus_existing',
            'stripe_subscription_id' => 'sub_existing',
        ]);

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test');

        Http::assertSent(function ($request) {
            return str_contains($request->url(), 'checkout/sessions')
                && ! array_key_exists('subscription_data[trial_period_days]', $request->data());
        });
    }

    public function test_registering_after_pricing_resumes_stripe_checkout(): void
    {
        $this->get(route('register', ['plan' => 'premium_plus_monthly']))
            ->assertOk()
            ->assertSessionHas(BillingIntent::SESSION_KEY, 'premium_plus_monthly');

        $this->post(route('register'), [
            'name' => 'New Student',
            'email' => 'pro-student@example.com',
            'password' => 'secret12',
            'password_confirmation' => 'secret12',
        ])->assertRedirect(route('pricing', [
            'plan' => 'premium_plus_monthly',
            'checkout' => 1,
        ]));
    }

    public function test_login_after_pricing_resumes_stripe_checkout(): void
    {
        $user = User::factory()->create([
            'email' => 'returning-pro@example.com',
            'password' => bcrypt('secret12'),
        ]);

        $this->get(route('login', ['plan' => 'premium_plus_monthly']))
            ->assertOk()
            ->assertSessionHas(BillingIntent::SESSION_KEY, 'premium_plus_monthly');

        $this->post(route('login'), [
            'email' => 'returning-pro@example.com',
            'password' => 'secret12',
        ])->assertRedirect(route('pricing', [
            'plan' => 'premium_plus_monthly',
            'checkout' => 1,
        ]));
    }

    public function test_checkout_success_flash_is_translated(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('billing.success'))
            ->assertOk()
            ->assertSee(__('billing.confirmation_missing_session'), false);
    }

    public function test_portal_without_stripe_customer_uses_translated_error(): void
    {
        $user = User::factory()->create([
            'stripe_customer_id' => null,
        ]);

        $this->actingAs($user)
            ->post(route('billing.portal'))
            ->assertRedirect(route('profile.show').'#subscription')
            ->assertSessionHas('billing_error', __('billing.no_stripe_customer'));
    }

    public function test_admin_can_start_pro_checkout(): void
    {
        config([
            'mutqin.admin_emails' => ['admin@example.com'],
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_plus_monthly.price_id' => 'price_premium_plus_monthly',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/customers' => Http::response(['id' => 'cus_admin'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_admin',
                'url' => 'https://checkout.stripe.com/c/pay/cs_admin',
            ], 200),
        ]);

        $admin = User::factory()->admin()->create([
            'email' => 'admin@example.com',
        ]);

        $this->actingAs($admin)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_admin');
    }

    public function test_stale_stripe_customer_is_recreated_during_checkout(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_plus_monthly.price_id' => 'price_premium_plus_monthly',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/customers/cus_stale' => Http::response([
                'error' => ['message' => 'No such customer: cus_stale'],
            ], 404),
            'https://api.stripe.com/v1/customers' => Http::response(['id' => 'cus_new'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_new',
                'url' => 'https://checkout.stripe.com/c/pay/cs_new',
            ], 200),
        ]);

        $user = User::factory()->create([
            'stripe_customer_id' => 'cus_stale',
        ]);

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_new');

        $this->assertSame('cus_new', $user->fresh()->stripe_customer_id);
    }

    public function test_checkout_does_not_reuse_a_stripe_customer_with_a_different_email(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_monthly.price_id' => 'price_premium_monthly',
        ]);

        $user = User::factory()->create([
            'email' => 'fresh-checkout@mutqin.test',
        ]);
        $other = User::factory()->create([
            'email' => 'other-checkout@mutqin.test',
            'stripe_customer_id' => 'cus_other',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/customers*' => Http::sequence()
                ->push([
                    'object' => 'list',
                    'data' => [[
                        'id' => 'cus_other',
                        'email' => $other->email,
                        'metadata' => ['user_id' => (string) $other->id],
                    ]],
                ], 200)
                ->push(['id' => 'cus_fresh'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'id' => 'cs_test',
                'url' => 'https://checkout.stripe.com/c/pay/cs_test',
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('checkout'), ['plan' => 'premium_monthly'])
            ->assertRedirect('https://checkout.stripe.com/c/pay/cs_test');

        $this->assertSame('cus_fresh', $user->fresh()->stripe_customer_id);
        $this->assertSame('cus_other', $other->fresh()->stripe_customer_id);

        Http::assertSent(function ($request) use ($user) {
            return $request->method() === 'GET'
                && str_contains($request->url(), 'customers')
                && str_contains($request->url(), 'email='.rawurlencode($user->email));
        });
    }

    public function test_checkout_stripe_failure_redirects_with_flash(): void
    {
        config([
            'services.stripe.secret_key' => 'sk_test',
            'billing.plans.premium_plus_monthly.price_id' => 'price_premium_plus_monthly',
        ]);

        Http::fake([
            'https://api.stripe.com/v1/customers' => Http::response(['id' => 'cus_test'], 200),
            'https://api.stripe.com/v1/checkout/sessions' => Http::response([
                'error' => ['message' => 'Invalid API key'],
            ], 401),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('pricing'))
            ->post(route('checkout'), ['plan' => 'premium_plus_monthly'])
            ->assertRedirect(route('pricing'))
            ->assertSessionHas('billing_error', __('billing.stripe_unavailable'));
    }
}
