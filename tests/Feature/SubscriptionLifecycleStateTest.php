<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Billing\SubscriptionLifecycle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionLifecycleStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_free_user_is_free_lifecycle(): void
    {
        $user = User::factory()->create();

        $this->assertSame(SubscriptionLifecycle::FREE, SubscriptionLifecycle::resolve($user));
    }

    public function test_trialing_user_is_trial_active(): void
    {
        $user = User::factory()->pro()->create([
            'subscription_status' => 'trialing',
            'subscription_trial_ends_at' => now()->addDays(5),
        ]);

        $this->assertSame(SubscriptionLifecycle::TRIAL_ACTIVE, SubscriptionLifecycle::resolve($user));
    }

    public function test_cancel_at_period_end_is_cancellation_scheduled(): void
    {
        $user = User::factory()->premium()->create([
            'subscription_cancel_at_period_end' => true,
            'subscription_current_period_ends_at' => now()->addWeek(),
        ]);

        $this->assertSame(SubscriptionLifecycle::CANCELLATION_SCHEDULED, SubscriptionLifecycle::resolve($user));
    }

    public function test_billing_success_page_renders_for_authenticated_user(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('billing.success'))
            ->assertOk()
            ->assertSee(__('billing.confirmation_missing_session'), false);
    }

    public function test_checkout_status_requires_session_ownership(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        $user = User::factory()->create();
        $other = User::factory()->create();

        \Illuminate\Support\Facades\Http::fake([
            'https://api.stripe.com/v1/checkout/sessions/cs_other' => \Illuminate\Support\Facades\Http::response([
                'id' => 'cs_other',
                'status' => 'complete',
                'payment_status' => 'paid',
                'client_reference_id' => (string) $other->id,
            ], 200),
        ]);

        $this->actingAs($user)
            ->getJson(route('api.billing.checkout-status', ['session_id' => 'cs_other']))
            ->assertForbidden();
    }
}