<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_navigation_includes_pricings_link(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('class="nav-link nav-link-pricing', false)
            ->assertSee(__('ui.pricings'), false)
            ->assertSee(route('pricing'), false);
    }

    public function test_signed_in_navigation_includes_pricings_link(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('class="nav-link nav-link-pricing', false)
            ->assertSee(__('ui.pricings'), false);
    }

    public function test_free_account_menu_offers_upgrade(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('bi-stars', false)
            ->assertSee(__('ui.upgrade_your_plan'), false);
    }

    public function test_premium_plus_account_menu_hides_upgrade(): void
    {
        $user = User::factory()->pro()->create();

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertDontSee('bi-stars', false);
    }
}
