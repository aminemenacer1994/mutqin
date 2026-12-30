<?php

$annualEnabled = filter_var(env('BILLING_ANNUAL_ENABLED', true), FILTER_VALIDATE_BOOL);
$lifetimeEnabled = filter_var(env('BILLING_LIFETIME_ENABLED', false), FILTER_VALIDATE_BOOL);

$catalog = require __DIR__.'/plans.php';
$yearlyDiscountPercent = (int) $catalog['discounts']['yearly_percent'];
$lifetimeDiscountPercent = (int) $catalog['discounts']['lifetime_percent'];
$freeFeatures = $catalog['plans']['free']['features'];
$premiumFeatures = array_replace($freeFeatures, $catalog['plans']['premium']['features']);
$premiumPlusFeatures = array_replace($premiumFeatures, $catalog['plans']['premium_plus']['features']);
$premiumMonthlyPence = (int) $catalog['plans']['premium']['prices']['month'];
$premiumYearlyPence = (int) $catalog['plans']['premium']['prices']['year'];
$premiumLifetimePence = (int) $catalog['plans']['premium']['prices']['lifetime'];
$premiumPlusMonthlyPence = (int) $catalog['plans']['premium_plus']['prices']['month'];
$premiumPlusYearlyPence = (int) $catalog['plans']['premium_plus']['prices']['year'];
$premiumPlusLifetimePence = (int) $catalog['plans']['premium_plus']['prices']['lifetime'];
// Premium Plus trial length is the catalog value (exactly 7 days), not an env override.
$premiumPlusTrialDays = max(0, (int) $catalog['plans']['premium_plus']['trial_days']);
$billingSandboxCheckout = \App\Support\Billing\BillingStripeEnvironment::sandboxCheckoutActive();
$stripeSecretForCheckout = $billingSandboxCheckout
    ? trim((string) env('STRIPE_SANDBOX_SECRET_KEY', ''))
    : trim((string) env('STRIPE_SECRET_KEY', ''));
$stripeLive = $stripeSecretForCheckout !== '' && str_starts_with($stripeSecretForCheckout, 'sk_live_');
$testCheckoutPrices = [
    'premium_monthly' => 'price_1UsBibKHwZ9fhmRp6VtMLyKK',
    'premium_yearly' => 'price_1UsBibKHwZ9fhmRpfRtd6Fbw',
    'premium_plus_monthly' => 'price_1UsBicKHwZ9fhmRpNuEKvimW',
    'premium_plus_yearly' => 'price_1UsBicKHwZ9fhmRpZMO8yN9a',
];
$checkoutPriceId = static function (string $planKey, mixed $livePriceId) use ($stripeLive, $testCheckoutPrices): mixed {
    if ($stripeLive) {
        return $livePriceId;
    }

    return env('STRIPE_TEST_PRICE_'.strtoupper($planKey), $testCheckoutPrices[$planKey] ?? $livePriceId);
};

return [
    'currency' => env('BILLING_CURRENCY', 'GBP'),
    'currency_symbol' => env('BILLING_CURRENCY_SYMBOL', '£'),
    'annual_billing_enabled' => $annualEnabled,
    'lifetime_billing_enabled' => $lifetimeEnabled,
    'payment_grace_days' => max(0, (int) env('BILLING_PAYMENT_GRACE_DAYS', 0)),
    // Self-serve refund window for the latest paid subscription invoice.
    // Lifetime refunds stay unresolved and are not offered here.
    'refund_window_days' => max(0, (int) env('BILLING_REFUND_WINDOW_DAYS', 14)),
    // Estimate for the admin cost card. Not an invoice and not charged to learners.
    'estimated_ai_check_cost_pence' => max(0, (int) env('BILLING_AI_CHECK_COST_PENCE', 2)),
    'verify_price_on_checkout' => filter_var(env('BILLING_VERIFY_PRICE_ON_CHECKOUT', true), FILTER_VALIDATE_BOOL),
    'offline_audio_grace_days' => max(0, (int) env('MUTQIN_OFFLINE_AUDIO_GRACE_DAYS', 7)),
    'limits' => [
        'free' => [
            'ai_assessments_per_day' => max(0, (int) env('BILLING_FREE_AI_ASSESSMENTS_PER_DAY', $freeFeatures['ai_checks_per_day'])),
            'saved_sessions' => max(0, (int) env('BILLING_FREE_SAVED_SESSIONS', $freeFeatures['saved_sessions'])),
            'find_ayah_per_day' => max(0, (int) env('BILLING_FREE_FIND_AYAH_PER_DAY', $freeFeatures['ayah_searches_per_day'])),
        ],
        'premium' => [
            // Catalog is the floor. A lower env value must not advertise Premium as fewer than 20 tries.
            'ai_assessments_per_day' => max(
                (int) $premiumFeatures['ai_checks_per_day'],
                max(0, (int) env('BILLING_PREMIUM_AI_ASSESSMENTS_PER_DAY', $premiumFeatures['ai_checks_per_day']))
            ),
            'saved_sessions' => max(0, (int) env('BILLING_PREMIUM_SAVED_SESSIONS', $premiumFeatures['saved_sessions'])),
            'find_ayah_per_day' => max(0, (int) env('BILLING_PREMIUM_FIND_AYAH_PER_DAY', $premiumFeatures['ayah_searches_per_day'])),
        ],
        'pro' => [
            'ai_assessments_per_day' => $premiumPlusFeatures['ai_checks_per_day'],
            'saved_sessions' => $premiumPlusFeatures['saved_sessions'],
            'find_ayah_per_day' => $premiumPlusFeatures['ayah_searches_per_day'],
        ],
    ],
    'plans' => [
        'free' => [
            'name' => 'Free',
            'tier' => 'free',
            'purchasable' => false,
            'display_amount' => '0',
            'interval' => 'month',
            'features' => [],
        ],
        /*
         | Legacy £9.99 Premium prices. Existing subscribers keep Premium Plus (pro) access.
         */
        'legacy_premium_monthly' => [
            'name' => 'Premium',
            'tier' => 'pro',
            'purchasable' => false,
            'interval' => 'month',
            'checkout_mode' => 'subscription',
            'price_type' => 'recurring',
            'price_id' => env('STRIPE_PRICE_LEGACY_PREMIUM_MONTHLY', 'price_1UY4m2GnjnR8GCMXwdZmzBoU'),
            'trial_days' => 0,
            'expected_unit_amount' => 999,
            'audited_unit_amount' => 999,
            'features' => [],
        ],
        'legacy_premium_yearly' => [
            'name' => 'Premium',
            'tier' => 'pro',
            'purchasable' => false,
            'interval' => 'year',
            'checkout_mode' => 'subscription',
            'price_type' => 'recurring',
            'price_id' => env('STRIPE_PRICE_LEGACY_PREMIUM_YEARLY', 'price_1UY4m3GnjnR8GCMXVLwuQOx4'),
            'trial_days' => 0,
            'expected_unit_amount' => 1799,
            'audited_unit_amount' => 1799,
            'features' => [],
        ],
        'premium_monthly' => [
            'name' => 'Premium',
            'tier' => 'premium',
            'purchasable' => true,
            'interval' => 'month',
            'checkout_mode' => 'subscription',
            'price_type' => 'recurring',
            'price_id' => $checkoutPriceId('premium_monthly', env('STRIPE_PRICE_PREMIUM_MONTHLY', env('STRIPE_PRICE_PRO_MONTHLY', 'price_1UZsO6GnjnR8GCMXSV6BF8Ql'))),
            'legacy_price_ids' => [],
            'trial_days' => 0,
            'display_amount' => number_format($premiumMonthlyPence / 100, 2, '.', ''),
            'expected_unit_amount' => $premiumMonthlyPence,
            'audited_unit_amount' => $premiumMonthlyPence,
            'expected_currency' => 'gbp',
            'features' => [],
        ],
        'premium_yearly' => [
            'name' => 'Premium',
            'tier' => 'premium',
            'purchasable' => $annualEnabled,
            'interval' => 'year',
            'checkout_mode' => 'subscription',
            'price_type' => 'recurring',
            'price_id' => $checkoutPriceId('premium_yearly', env('STRIPE_PRICE_PREMIUM_YEARLY', env('STRIPE_PRICE_PRO_YEARLY', 'price_1UZslNGnjnR8GCMX8laCHfmS'))),
            'legacy_price_ids' => [],
            'trial_days' => 0,
            'display_amount' => number_format($premiumYearlyPence / 100, 2, '.', ''),
            'display_monthly_equivalent' => number_format($premiumYearlyPence / 12 / 100, 2, '.', ''),
            'annual_discount_percent' => $yearlyDiscountPercent,
            'expected_unit_amount' => $premiumYearlyPence,
            'audited_unit_amount' => $premiumYearlyPence,
            'expected_currency' => 'gbp',
            'features' => [],
        ],
        'premium_lifetime' => [
            'name' => 'Premium',
            'tier' => 'premium',
            'purchasable' => $lifetimeEnabled,
            'interval' => 'lifetime',
            'checkout_mode' => 'payment',
            'price_type' => 'one_time',
            'price_id' => env('STRIPE_PRICE_PREMIUM_LIFETIME'),
            'trial_days' => 0,
            'display_amount' => number_format($premiumLifetimePence / 100, 2, '.', ''),
            'lifetime_discount_percent' => $lifetimeDiscountPercent,
            'expected_unit_amount' => $premiumLifetimePence,
            'audited_unit_amount' => $premiumLifetimePence,
            'expected_currency' => 'gbp',
            'features' => [],
        ],
        'premium_plus_monthly' => [
            'name' => 'Premium Plus',
            'tier' => 'pro',
            'purchasable' => true,
            'interval' => 'month',
            'checkout_mode' => 'subscription',
            'price_type' => 'recurring',
            'price_id' => $checkoutPriceId('premium_plus_monthly', env('STRIPE_PRICE_PREMIUM_PLUS_MONTHLY', 'price_1UkS0BGnjnR8GCMXaOcWCS45')),
            'trial_days' => $premiumPlusTrialDays,
            'display_amount' => number_format($premiumPlusMonthlyPence / 100, 2, '.', ''),
            'expected_unit_amount' => $premiumPlusMonthlyPence,
            'audited_unit_amount' => $premiumPlusMonthlyPence,
            'expected_currency' => 'gbp',
            'features' => [],
        ],
        'premium_plus_yearly' => [
            'name' => 'Premium Plus',
            'tier' => 'pro',
            'purchasable' => $annualEnabled,
            'interval' => 'year',
            'checkout_mode' => 'subscription',
            'price_type' => 'recurring',
            'price_id' => $checkoutPriceId('premium_plus_yearly', env('STRIPE_PRICE_PREMIUM_PLUS_YEARLY', 'price_1UkS0CGnjnR8GCMXpTTT8jqy')),
            'trial_days' => $premiumPlusTrialDays,
            'display_amount' => number_format($premiumPlusYearlyPence / 100, 2, '.', ''),
            'display_monthly_equivalent' => number_format($premiumPlusYearlyPence / 12 / 100, 2, '.', ''),
            'annual_discount_percent' => $yearlyDiscountPercent,
            'expected_unit_amount' => $premiumPlusYearlyPence,
            'audited_unit_amount' => $premiumPlusYearlyPence,
            'expected_currency' => 'gbp',
            'features' => [],
        ],
        'premium_plus_lifetime' => [
            'name' => 'Premium Plus',
            'tier' => 'pro',
            'purchasable' => $lifetimeEnabled,
            'interval' => 'lifetime',
            'checkout_mode' => 'payment',
            'price_type' => 'one_time',
            'price_id' => env('STRIPE_PRICE_PREMIUM_PLUS_LIFETIME'),
            'trial_days' => 0,
            'display_amount' => number_format($premiumPlusLifetimePence / 100, 2, '.', ''),
            'lifetime_discount_percent' => $lifetimeDiscountPercent,
            'expected_unit_amount' => $premiumPlusLifetimePence,
            'audited_unit_amount' => $premiumPlusLifetimePence,
            'expected_currency' => 'gbp',
            'features' => [],
        ],
        /*
         | Archived Pro plan keys. Kept for existing Stripe subscriptions.
         */
        'pro_monthly' => [
            'name' => 'Premium Plus',
            'tier' => 'pro',
            'purchasable' => false,
            'interval' => 'month',
            'checkout_mode' => 'subscription',
            'price_type' => 'recurring',
            'price_id' => env('STRIPE_PRICE_PRO_MONTHLY', 'price_1UY4m0GnjnR8GCMXlzedCo7N'),
            'legacy_price_ids' => array_values(array_filter([
                'price_1UY4m0GnjnR8GCMXlzedCo7N',
            ])),
            'trial_days' => 0,
            'display_amount' => number_format($premiumMonthlyPence / 100, 2, '.', ''),
            'expected_unit_amount' => $premiumMonthlyPence,
            'audited_unit_amount' => $premiumMonthlyPence,
            'expected_currency' => 'gbp',
            'features' => [],
        ],
        'pro_yearly' => [
            'name' => 'Premium Plus',
            'tier' => 'pro',
            'purchasable' => false,
            'interval' => 'year',
            'checkout_mode' => 'subscription',
            'price_type' => 'recurring',
            'price_id' => env('STRIPE_PRICE_PRO_YEARLY', 'price_1UY4m1GnjnR8GCMXeNk1veNH'),
            'legacy_price_ids' => array_values(array_filter([
                'price_1UY4m1GnjnR8GCMXeNk1veNH',
            ])),
            'trial_days' => 0,
            'display_amount' => number_format($premiumYearlyPence / 100, 2, '.', ''),
            'expected_unit_amount' => $premiumYearlyPence,
            'audited_unit_amount' => $premiumYearlyPence,
            'features' => [],
        ],
        'pro_lifetime' => [
            'name' => 'Premium Plus',
            'tier' => 'pro',
            'purchasable' => false,
            'interval' => 'lifetime',
            'checkout_mode' => 'payment',
            'price_type' => 'one_time',
            'price_id' => env('STRIPE_PRICE_PRO_LIFETIME', env('STRIPE_PRICE_PREMIUM_LIFETIME', 'price_1UZslOGnjnR8GCMXZhXOb4X6')),
            'trial_days' => 0,
            'display_amount' => number_format($premiumLifetimePence / 100, 2, '.', ''),
            'expected_unit_amount' => $premiumLifetimePence,
            'audited_unit_amount' => $premiumLifetimePence,
            'features' => [],
        ],
    ],
];
