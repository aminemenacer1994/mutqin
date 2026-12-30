<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Billing\AccessResolver;
use App\Services\Billing\BillingSummaryPresenter;
use App\Support\Billing\Catalogue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BillingUiPhase5Test extends TestCase
{
    use RefreshDatabase;

    public function test_catalogue_ui_payload_matches_phase_35_prices_and_allowances(): void
    {
        $payload = app(Catalogue::class)->uiPayload();

        $this->assertSame(2, $payload['version']);
        $this->assertSame('2.99', $payload['plans']['premium']['prices']['month']['display']);
        $this->assertSame('26.91', $payload['plans']['premium']['prices']['year']['display']);
        $this->assertSame('4.99', $payload['plans']['premium_plus']['prices']['month']['display']);
        $this->assertSame('44.91', $payload['plans']['premium_plus']['prices']['year']['display']);
        $this->assertSame('2.24', $payload['plans']['premium']['yearly_monthly_equivalent']['display']);
        $this->assertSame('3.74', $payload['plans']['premium_plus']['yearly_monthly_equivalent']['display']);
        $this->assertSame(25, $payload['annual_savings_percent']);
        $this->assertSame(25, $payload['plus_annual_savings_percent']);
        $this->assertSame(5, $payload['plans']['free']['allowances']['ai_checks_per_day']['limit']);
        $this->assertSame(20, $payload['plans']['premium']['allowances']['ai_checks_per_day']['limit']);
        $this->assertTrue($payload['plans']['premium_plus']['allowances']['ai_checks_per_day']['unlimited']);
        $this->assertSame('advanced', $payload['plans']['premium']['features']['analytics']);
        $this->assertSame('advanced', $payload['plans']['premium_plus']['features']['analytics']);
        $this->assertSame('advanced', $payload['plans']['premium']['features']['memorisation']);
        $this->assertSame('advanced', $payload['plans']['premium_plus']['features']['memorisation']);
        $this->assertFalse($payload['plans']['premium']['features']['offline_audio']);
        $this->assertTrue($payload['plans']['premium_plus']['features']['offline_audio']);
        $this->assertSame(0, $payload['plans']['premium']['trial_days']);
        $this->assertSame(7, $payload['plans']['premium_plus']['trial_days']);
    }

    public function test_pricing_page_renders_catalogue_cards_and_compare_disclosure(): void
    {
        $this->get(route('pricing'))
            ->assertOk()
            ->assertSee('26.91', false)
            ->assertSee('44.91', false)
            ->assertSee('billed yearly', false)
            ->assertSee('Everything in Free', false)
            ->assertSee('Everything in Premium', false)
            ->assertDontSee('£5.99', false);
    }

    public function test_access_snapshot_matches_matrix_after_purchase_and_expiry(): void
    {
        $premium = User::factory()->premium()->create();
        $resolved = app(AccessResolver::class)->resolve($premium);
        $this->assertSame('premium', $resolved['effective_plan']);
        $this->assertSame(20, $resolved['limits']['ai_checks_per_day']['limit']);
        $this->assertSame('advanced', $resolved['capabilities']['analytics']);
        $this->assertFalse($resolved['capabilities']['offline_audio']);
        $this->actingAs($premium)
            ->getJson('/api/entitlements')
            ->assertOk()
            ->assertJsonPath('access.effective_plan', 'premium')
            ->assertJsonPath('access.limits.ai_checks_per_day.limit', 20)
            ->assertJsonPath('access.capabilities.analytics', 'advanced')
            ->assertJsonPath('access.capabilities.offline_audio', false);

        $plus = User::factory()->pro()->create();
        $plusAccess = app(AccessResolver::class)->resolve($plus);
        $this->assertSame('premium_plus', $plusAccess['effective_plan']);
        $this->assertTrue($plusAccess['limits']['ai_checks_per_day']['unlimited']);
        $this->assertTrue($plusAccess['capabilities']['offline_audio']);
        $this->actingAs($plus)
            ->getJson('/api/entitlements')
            ->assertOk()
            ->assertJsonPath('access.effective_plan', 'premium_plus')
            ->assertJsonPath('access.limits.ai_checks_per_day.unlimited', true)
            ->assertJsonPath('access.capabilities.offline_audio', true);

        $expired = User::factory()->premium()->create([
            'subscription_status' => 'canceled',
            'subscription_current_period_ends_at' => now()->subDay(),
        ]);
        $expiredAccess = app(AccessResolver::class)->resolve($expired->fresh());
        $this->assertSame('free', $expiredAccess['effective_plan']);
        $this->assertSame(5, $expiredAccess['limits']['ai_checks_per_day']['limit']);
        $this->actingAs($expired->fresh())
            ->getJson('/api/entitlements')
            ->assertOk()
            ->assertJsonPath('access.effective_plan', 'free')
            ->assertJsonPath('access.limits.ai_checks_per_day.limit', 5)
            ->assertJsonPath('access.capabilities.analytics', 'basic')
            ->assertJsonPath('access.capabilities.offline_audio', false);
    }

    public function test_role_switch_does_not_grant_personal_paid_access(): void
    {
        $teacher = User::factory()->create([
            'account_role' => \App\Enums\AccountRole::Teacher->value,
        ]);
        $this->actingAs($teacher)
            ->getJson('/api/entitlements')
            ->assertOk()
            ->assertJsonPath('access.effective_plan', 'free')
            ->assertJsonPath('access.capabilities.offline_audio', false);
    }

    public function test_billing_summary_keeps_purchased_plan_and_source_separate(): void
    {
        $user = User::factory()->premium()->create([
            'complimentary_pro_until' => now()->addWeek(),
        ]);

        $summary = app(BillingSummaryPresenter::class)->present($user);
        $this->assertSame('premium', $summary['purchased_plan']);
        $this->assertSame('premium_plus', $summary['effective_plan']);
        $this->assertSame('complimentary', $summary['access_source']);
        $this->assertTrue($summary['usage']['ai_assessment']['unlimited']);

        $this->actingAs($user)
            ->getJson('/api/billing/summary')
            ->assertOk()
            ->assertJsonPath('purchased_plan', 'premium')
            ->assertJsonPath('effective_plan', 'premium_plus')
            ->assertJsonPath('catalogue_version', 2);
    }

    public function test_lifetime_summary_has_no_invented_renewal(): void
    {
        $user = User::factory()->premium()->create([
            'subscription_status' => 'lifetime',
            'subscription_plan' => 'premium_lifetime',
            'subscription_current_period_ends_at' => null,
        ]);

        $summary = app(BillingSummaryPresenter::class)->present($user);
        $this->assertSame('lifetime', $summary['interval']);
        $this->assertSame(__('profile.renewal_lifetime'), $summary['renewal_label']);
        $this->assertStringContainsString('Lifetime', $summary['renewal_label']);
        $this->assertNull($summary['access_ends_at']);
    }

    public function test_checkout_preview_shows_interval_charge_and_payment_method(): void
    {
        config(['services.stripe.secret_key' => 'sk_test']);
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->get(route('billing.checkout-preview', ['plan' => 'premium_yearly']))
            ->assertOk()
            ->assertSee(__('billing.confirmation_frequency_yearly'), false)
            ->assertSee('£26.91', false)
            ->assertSee(__('billing.checkout_preview_payment_method_required'), false)
            ->assertSee(__('billing.checkout_preview_redirect_note'), false);
    }

    public function test_guest_pricing_does_not_advertise_trial_without_eligibility(): void
    {
        $this->get(route('pricing'))
            ->assertOk()
            ->assertSee('eligible signed-in accounts', false)
            ->assertSee('A 7-day Premium Plus trial is offered only to eligible signed-in accounts.', false);
    }

    public function test_profile_plan_billing_is_reachable(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $this->actingAs($user)
            ->get(route('profile.show', ['legacy' => 1, 'section' => 'subscription']))
            ->assertOk()
            ->assertSee(__('profile.tab_subscription'))
            ->assertSee(__('profile.view_plans'), false);
    }
}
