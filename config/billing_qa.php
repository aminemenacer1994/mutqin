<?php

/**
 * Billing QA runner boundaries. Expected capability values live in
 * tests/Fixtures/Billing/Phase9ExpectedAccess.php and are not read from here.
 */
return [
    'policy_revision' => 'phase-3.5-catalogue-2-head-c86f3759-granular',
    'catalogue_version' => 2,
    'modes' => ['sandbox', 'live-readonly', 'live-canary'],
    'accounts' => [
        'sandbox' => 'acct_1Tffi9KHwZ9fhmRp',
        'live' => 'acct_1TffhwGnjnR8GCMX',
        'testing' => 'acct_phpunit',
    ],
    'hosts' => [
        'sandbox' => ['localhost', '127.0.0.1'],
        'live-readonly' => ['mutqin.ai', 'app.mutqin.ai'],
        'live-canary' => ['mutqin.ai', 'app.mutqin.ai'],
        'testing' => ['localhost', '127.0.0.1'],
    ],
    'prices' => [
        'live' => [
            'premium_monthly' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql',
            'premium_yearly' => 'price_1UZslNGnjnR8GCMX8laCHfmS',
            'premium_plus_monthly' => 'price_1UkS0BGnjnR8GCMXaOcWCS45',
            'premium_plus_yearly' => 'price_1UkS0CGnjnR8GCMXpTTT8jqy',
        ],
        'sandbox' => [
            'premium_monthly' => 'price_1UsBibKHwZ9fhmRp6VtMLyKK',
            'premium_yearly' => 'price_1UsBibKHwZ9fhmRpfRtd6Fbw',
            'premium_plus_monthly' => 'price_1UsBicKHwZ9fhmRpNuEKvimW',
            'premium_plus_yearly' => 'price_1UsBicKHwZ9fhmRpZMO8yN9a',
        ],
    ],
    'live_readonly_operations' => [
        'http.get',
        'http.head',
        'stripe.read',
        'browser.inspect',
        'webhook.unsigned_reject',
        'reconcile.dry_run',
    ],
    'forbidden_live_readonly' => [
        'session.create',
        'quota.consume',
        'customer.write',
        'checkout.create',
        'webhook.replay',
        'repair.apply',
        'fault.inject',
        'load.test',
        'payment.real',
        'stripe.write',
        'browser.mutate',
    ],
    'canary_approval_path' => storage_path('app/billing-qa/canary-approval.json'),
    'kill_switch_path' => storage_path('app/billing-qa/KILL'),
    'evidence_root' => storage_path('app/billing-qa'),
    'max_retries' => 2,
    'max_concurrency' => 2,
    'cost_ceiling_pence' => 0,
    'monitoring' => [
        'enabled' => false,
        'schedule' => false,
        'alerts' => false,
    ],
];
