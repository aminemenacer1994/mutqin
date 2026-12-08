<?php

namespace Database\Seeders;

use App\Models\User;
use Database\Seeders\Concerns\GuardsDemoSeeding;
use Illuminate\Database\Seeder;

/**
 * Local plan accounts for checkout and entitlement checks.
 * Stripe customer ids use the cus_demo prefix so they cannot open a live portal.
 */
class PlanDemoSeeder extends Seeder
{
    use GuardsDemoSeeding;

    public function run(): void
    {
        $this->guardAgainstProductionSeeding();

        $periodEnd = now()->addYear();
        $accounts = [
            [
                'name' => 'Plan demo — Free',
                'email' => 'plan.free@mutqin.test',
                'password' => 'PlanFree-2026!',
                'subscription_tier' => 'free',
                'subscription_plan' => 'free',
                'subscription_status' => 'free',
                'stripe_customer_id' => null,
                'subscription_current_period_ends_at' => null,
            ],
            [
                'name' => 'Plan demo — Premium',
                'email' => 'plan.premium@mutqin.test',
                'password' => 'PlanPremium-2026!',
                'subscription_tier' => 'premium',
                'subscription_plan' => 'premium_monthly',
                'subscription_status' => 'active',
                'stripe_customer_id' => 'cus_demo_plan_premium',
                'subscription_current_period_ends_at' => $periodEnd,
            ],
            [
                'name' => 'Plan demo — Premium Plus',
                'email' => 'plan.plus@mutqin.test',
                'password' => 'PlanPlus-2026!',
                'subscription_tier' => 'pro',
                'subscription_plan' => 'premium_plus_monthly',
                'subscription_status' => 'active',
                'stripe_customer_id' => 'cus_demo_plan_plus',
                'subscription_current_period_ends_at' => $periodEnd,
            ],
        ];

        foreach ($accounts as $account) {
            $this->assertSafeDemoEmail($account['email']);

            User::updateOrCreate(
                ['email' => $account['email']],
                [
                    'name' => $account['name'],
                    'password' => $account['password'],
                    'email_verified_at' => now(),
                    'password_set_at' => now(),
                    'locale' => 'en',
                    'subscription_tier' => $account['subscription_tier'],
                    'subscription_plan' => $account['subscription_plan'],
                    'subscription_status' => $account['subscription_status'],
                    'stripe_customer_id' => $account['stripe_customer_id'],
                    'subscription_current_period_ends_at' => $account['subscription_current_period_ends_at'],
                ]
            );
        }
    }
}
