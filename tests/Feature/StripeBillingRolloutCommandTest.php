<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StripeBillingRolloutCommandTest extends TestCase
{
    public function test_dry_run_lists_webhook_event_diff_without_posting(): void
    {
        Http::fake([
            'https://api.stripe.com/v1/webhook_endpoints/we_sandbox' => Http::response([
                'id' => 'we_sandbox',
                'url' => 'https://sandbox.test/api/stripe/webhook',
                'enabled_events' => ['checkout.session.completed'],
            ], 200),
            'https://api.stripe.com/v1/billing_portal/configurations/bpc_sandbox' => Http::response([
                'id' => 'bpc_sandbox',
                'default_return_url' => null,
                'business_profile' => [],
            ], 200),
        ]);

        config([
            'services.stripe.secret_key' => 'sk_test_rollout',
            'billing_rollout.sandbox.webhook_endpoint_id' => 'we_sandbox',
            'billing_rollout.sandbox.portal_configuration_id' => 'bpc_sandbox',
        ]);

        $this->artisan('mutqin:stripe-billing-rollout', [
            '--target' => 'sandbox',
        ])->assertSuccessful();

        Http::assertSentCount(2);
    }
}