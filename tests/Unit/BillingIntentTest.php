<?php

namespace Tests\Unit;

use App\Support\AuthRedirect;
use App\Support\BillingIntent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingIntentTest extends TestCase
{
    use RefreshDatabase;

    public function test_normalize_accepts_paid_plans_only(): void
    {
        $this->assertSame('premium_monthly', BillingIntent::normalize('premium_monthly'));
        $this->assertSame('premium_yearly', BillingIntent::normalize('PREMIUM_YEARLY'));
        $this->assertSame('premium_plus_monthly', BillingIntent::normalize('premium_plus_monthly'));
        $this->assertSame('premium_plus_yearly', BillingIntent::normalize('premium_plus_yearly'));
        $this->assertNull(BillingIntent::normalize('pro_monthly'));
        $this->assertNull(BillingIntent::normalize('pro_yearly'));
        $this->assertNull(BillingIntent::normalize('pro_lifetime'));
        $this->assertNull(BillingIntent::normalize('free'));
        $this->assertNull(BillingIntent::normalize('not-a-plan'));

        config(['billing.plans.premium_yearly.purchasable' => false]);
        $this->assertNull(BillingIntent::normalize('premium_yearly'));
    }

    public function test_verified_user_with_billing_intent_goes_to_pricing_checkout(): void
    {
        $user = User::factory()->create();

        session([BillingIntent::SESSION_KEY => 'premium_plus_monthly']);

        $this->assertSame(
            route('pricing', ['plan' => 'premium_plus_monthly', 'checkout' => 1], false),
            AuthRedirect::path($user)
        );
    }

    public function test_unverified_user_still_goes_to_verification(): void
    {
        config(['auth.require_email_verification' => true]);

        $user = User::factory()->unverified()->create();

        session([BillingIntent::SESSION_KEY => 'premium_plus_monthly']);

        $this->assertSame(route('verification.notice', absolute: false), AuthRedirect::path($user));
    }

    public function test_archived_pro_intent_is_not_resumed_after_login(): void
    {
        $user = User::factory()->create();

        session([BillingIntent::SESSION_KEY => 'pro_monthly']);

        $this->assertSame(route('memorisation', absolute: false), AuthRedirect::path($user));
    }
}
