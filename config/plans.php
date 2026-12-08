<?php

/**
 * Individual subscription catalog.
 *
 * Premium replaces listed Free values and inherits the rest.
 * Premium Plus replaces listed Premium values and inherits the rest.
 * Stored billing tiers stay free / premium / pro (pro is Premium Plus).
 * Teacher and institution audiences inherit the member's individual plan
 * until a catalog plan key is set on that audience.
 */
$yearlyDiscountPercent = 25;
$lifetimeDiscountPercent = 50;
$lifetimeComparedToMonths = 36;

$premiumMonthlyPence = 299;
$premiumPlusMonthlyPence = 499;

$premiumYearlyPence = (int) round($premiumMonthlyPence * 12 * (100 - $yearlyDiscountPercent) / 100);
$premiumPlusYearlyPence = (int) round($premiumPlusMonthlyPence * 12 * (100 - $yearlyDiscountPercent) / 100);
$premiumLifetimePence = (int) round($premiumMonthlyPence * $lifetimeComparedToMonths * (100 - $lifetimeDiscountPercent) / 100);
$premiumPlusLifetimePence = (int) round($premiumPlusMonthlyPence * $lifetimeComparedToMonths * (100 - $lifetimeDiscountPercent) / 100);

return [
    'discounts' => [
        'yearly_percent' => $yearlyDiscountPercent,
        'lifetime_percent' => $lifetimeDiscountPercent,
        'lifetime_compared_to_months' => $lifetimeComparedToMonths,
    ],

    /*
     | null on a numeric allowance means unlimited.
     | Level ranks are ordered. Unknown levels do not satisfy a requirement.
     */
    'levels' => [
        'memorisation' => [
            'essential' => 1,
            'advanced' => 2,
        ],
        'analytics' => [
            'basic' => 1,
            'advanced' => 2,
        ],
        'achievements' => [
            'basic' => 1,
            'all' => 2,
        ],
    ],

    'tier_plans' => [
        'free' => 'free',
        'premium' => 'premium',
        'pro' => 'premium_plus',
    ],

    'audiences' => [
        'individual' => [
            'inherits' => null,
            'plan' => null,
        ],
        'teacher' => [
            'inherits' => 'individual',
            'plan' => null,
        ],
        'institution' => [
            'inherits' => 'individual',
            'plan' => null,
        ],
    ],

    'plans' => [
        'free' => [
            'name' => 'Free',
            'tier' => 'free',
            'inherits' => null,
            'prices' => [
                'month' => 0,
                'year' => 0,
            ],
            'trial_days' => 0,
            'features' => [
                'ai_checks_per_day' => 5,
                'saved_sessions' => 5,
                'ayah_searches_per_day' => 5,
                'memorisation' => 'essential',
                'translation' => true,
                'transliteration' => true,
                'word_by_word' => false,
                'analytics' => 'basic',
                'achievements' => 'basic',
                'offline_audio' => false,
                'reports_basic_pdf' => true,
                'reports_advanced_pdf' => false,
                'reports_csv' => false,
                'reports_complete_progress' => false,
                'reports_achievements_all' => false,
            ],
        ],
        'premium' => [
            'name' => 'Premium',
            'tier' => 'premium',
            'inherits' => 'free',
            'prices' => [
                'month' => $premiumMonthlyPence,
                'year' => $premiumYearlyPence,
                'lifetime' => $premiumLifetimePence,
            ],
            'trial_days' => 0,
            'features' => [
                'ai_checks_per_day' => 20,
                'saved_sessions' => 10,
                'ayah_searches_per_day' => 10,
                'memorisation' => 'advanced',
                'word_by_word' => true,
                'analytics' => 'advanced',
                'reports_advanced_pdf' => true,
                'reports_csv' => true,
                'reports_complete_progress' => true,
            ],
        ],
        'premium_plus' => [
            'name' => 'Premium Plus',
            'tier' => 'pro',
            'inherits' => 'premium',
            'prices' => [
                'month' => $premiumPlusMonthlyPence,
                'year' => $premiumPlusYearlyPence,
                'lifetime' => $premiumPlusLifetimePence,
            ],
            'trial_days' => 7,
            'features' => [
                'ai_checks_per_day' => null,
                'saved_sessions' => null,
                'ayah_searches_per_day' => null,
                'achievements' => 'all',
                'offline_audio' => true,
                'reports_achievements_all' => true,
            ],
        ],
    ],
];
