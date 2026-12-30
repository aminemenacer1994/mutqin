<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingInvoicesApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_signed_in_account_without_stripe_gets_an_empty_history(): void
    {
        $user = User::factory()->create([
            'stripe_customer_id' => null,
        ]);

        $this->actingAs($user)
            ->getJson(route('api.billing.invoices'))
            ->assertOk()
            ->assertJsonPath('invoices', [])
            ->assertJsonPath('refund.eligible', false);
    }

    public function test_guests_cannot_read_payment_history(): void
    {
        $this->getJson(route('api.billing.invoices'))->assertUnauthorized();
    }
}
