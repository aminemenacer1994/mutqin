<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[RunTestsInSeparateProcesses]
class BillingSandboxCheckoutConfigTest extends TestCase
{
    #[Test]
    public function billing_plans_use_sandbox_price_ids_when_sandbox_checkout_secret_is_test(): void
    {
        putenv('BILLING_SANDBOX_CHECKOUT=true');
        putenv('STRIPE_SANDBOX_SECRET_KEY=sk_test_sandbox_qa');
        putenv('STRIPE_SECRET_KEY=sk_live_should_not_be_used');

        $billing = require config_path('billing.php');

        $this->assertSame('price_1UsBibKHwZ9fhmRp6VtMLyKK', $billing['plans']['premium_monthly']['price_id'] ?? null);
        $this->assertSame('price_1UsBicKHwZ9fhmRpNuEKvimW', $billing['plans']['premium_plus_monthly']['price_id'] ?? null);
    }

}