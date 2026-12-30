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

$catalogue = require __DIR__.'/catalogue.php';
$matrix = $catalogue['access_matrix'];

$premiumMonthlyPence = (int) $matrix['premium']['prices']['month'];
$premiumPlusMonthlyPence = (int) $matrix['premium_plus']['prices']['month'];
$premiumYearlyPence = (int) $matrix['premium']['prices']['year'];
$premiumPlusYearlyPence = (int) $matrix['premium_plus']['prices']['year'];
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
            'name' => $matrix['free']['name'],
            'tier' => 'free',
            'inherits' => $matrix['free']['inherits'],
            'prices' => $matrix['free']['prices'],
            'trial_days' => $matrix['free']['trial_days'],
            'features' => $matrix['free']['features'],
        ],
        'premium' => [
            'name' => $matrix['premium']['name'],
            'tier' => 'premium',
            'inherits' => $matrix['premium']['inherits'],
            'prices' => [
                'month' => $premiumMonthlyPence,
                'year' => $premiumYearlyPence,
                'lifetime' => $premiumLifetimePence,
            ],
            'trial_days' => $matrix['premium']['trial_days'],
            'features' => $matrix['premium']['features'],
        ],
        'premium_plus' => [
            'name' => $matrix['premium_plus']['name'],
            'tier' => 'pro',
            'inherits' => $matrix['premium_plus']['inherits'],
            'prices' => [
                'month' => $premiumPlusMonthlyPence,
                'year' => $premiumPlusYearlyPence,
                'lifetime' => $premiumPlusLifetimePence,
            ],
            'trial_days' => $matrix['premium_plus']['trial_days'],
            'features' => $matrix['premium_plus']['features'],
        ],
    ],
];
