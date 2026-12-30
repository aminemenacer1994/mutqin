<?php

use App\Support\MutqinDomains;

$marketingHost = MutqinDomains::marketingHost();
$portalReturnPath = '/progress?tab=profile&section=subscription';

return [
    /*
    | Stripe object IDs and rollout event lists for mutqin:stripe-billing-rollout.
    | Live IDs come from docs/billing-launch-readiness.md (30 Dec 2026).
    */
    'live' => [
        'account_id' => 'acct_1TffhwGnjnR8GCMX',
        'webhook_endpoint_id' => 'we_1UY4mBGnjnR8GCMXLjIsdDpH',
        // Pinned to Stripe Dashboard (do not derive from APP_URL on developer machines).
        'webhook_url' => 'https://app.mutqin.ai/api/stripe/webhook',
        'portal_configuration_id' => 'bpc_1UkiKyGnjnR8GCMXA5OOpidJ',
    ],

    'sandbox' => [
        'account_id' => 'acct_1Tffi9KHwZ9fhmRp',
        'webhook_endpoint_id' => env('STRIPE_SANDBOX_WEBHOOK_ENDPOINT_ID'),
        'webhook_url' => env('BILLING_SANDBOX_WEBHOOK_URL'),
        'portal_configuration_id' => env('STRIPE_SANDBOX_PORTAL_CONFIGURATION_ID', 'bpc_1TfgS9KHwZ9fhmRp9fWet6qF'),
    ],

  /**
   * Full billing webhook subscription (existing four events are a subset).
   */
    'webhook_events' => [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.async_payment_failed',
        'customer.subscription.created',
        'customer.subscription.updated',
        'customer.subscription.deleted',
        'customer.subscription.paused',
        'customer.subscription.resumed',
        'customer.subscription.trial_will_end',
        'invoice.paid',
        'invoice.payment_failed',
        'invoice.payment_action_required',
        'charge.refunded',
    ],

    'portal' => [
        'default_return_url' => 'https://'.$marketingHost.$portalReturnPath,
        'privacy_policy_url' => 'https://'.$marketingHost.'/privacy',
        // Terms page is not routed yet; leave unset until /terms ships.
        'terms_of_service_url' => env('BILLING_PORTAL_TERMS_URL'),
        /*
         | Customer pause (`status=paused`) ends paid access in Mutqin handlers.
         | Collection pause alone does not. See BillingLifecyclePhase3Test.
         */
        'subscription_pause' => [
            'enabled' => filter_var(env('BILLING_PORTAL_PAUSE_ENABLED', true), FILTER_VALIDATE_BOOL),
            'mode' => 'void',
        ],
    ],
];