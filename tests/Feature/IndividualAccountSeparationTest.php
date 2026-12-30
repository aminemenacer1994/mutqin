<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndividualAccountSeparationTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_progress_does_not_open_the_student_platform(): void
    {
        $this->enableTeacherFeatures();

        $individual = User::factory()->create([
            'account_role' => AccountRole::Individual->value,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($individual)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('"student_platform":false', false);

        $this->actingAs($individual)
            ->get(route('progress.dashboard'))
            ->assertOk()
            ->assertSee('"student_platform":false', false);

        $this->actingAs($individual)
            ->get(route('dashboard', ['tab' => 'learning']))
            ->assertRedirect(route('progress.dashboard'));

        $this->actingAs($individual)
            ->getJson(route('api.me.assignments.index'))
            ->assertNotFound();
    }

    public function test_student_dashboard_is_limited_to_the_student_role(): void
    {
        $this->enableTeacherFeatures();

        $student = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('"student_platform":true', false);

        $this->actingAs($student)
            ->get(route('progress.dashboard'))
            ->assertOk()
            ->assertSee('"student_platform":false', false);
    }

    public function test_super_admin_account_shows_full_access_without_a_free_plan(): void
    {
        config(['mutqin.admin_emails' => ['admin@example.com']]);

        $admin = User::factory()->admin()->create([
            'email' => 'admin@example.com',
            'account_role' => AccountRole::Individual->value,
        ]);

        $this->actingAs($admin)
            ->get(route('profile.show'))
            ->assertRedirect(route('progress.dashboard', [
                'tab' => 'profile',
                'section' => 'general',
            ]));

        $this->actingAs($admin)
            ->get(route('profile.show', ['legacy' => 1]))
            ->assertOk()
            ->assertSee(__('profile.role_super_admin'), false)
            ->assertSee(__('profile.full_access_status'), false)
            ->assertSee(__('profile.no_subscription_required'), false)
            ->assertSee(__('profile.usage_unlimited'), false)
            ->assertDontSee(__('profile.price_free'), false)
            ->assertDontSee(__('profile.view_plans'), false)
            ->assertDontSee(__('profile.upgrade_to_pro'), false)
            ->assertDontSee(__('profile.free_access'), false);

        $this->assertSame(AccountRole::Individual, $admin->fresh()->account_role);
    }

    public function test_individual_account_uses_personal_tabs_and_keeps_its_role(): void
    {
        $user = User::factory()->create([
            'account_role' => AccountRole::Individual->value,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('profile.show'))
            ->assertRedirect(route('progress.dashboard', [
                'tab' => 'profile',
                'section' => 'general',
            ]));

        $this->actingAs($user)
            ->get(route('profile.show', ['legacy' => 1]))
            ->assertOk()
            ->assertSee(__('profile.tab_general'), false)
            ->assertSee(__('profile.tab_subscription'))
            ->assertSee(__('profile.view_plans'), false)
            ->assertSee(__('profile.tab_preferences'), false)
            ->assertSee(__('profile.tab_security'), false)
            ->assertSee(__('profile.plan_free'), false)
            ->assertSee(__('profile.free_forever'), false)
            ->assertSee(__('profile.view_plans'), false)
            ->assertSee(__('profile.weekly_practice_goal'), false)
            ->assertSee('data-open-password-dialog', false)
            ->assertDontSee(__('profile.open_student_platform'), false);

        $this->assertSame(AccountRole::Individual, $user->fresh()->account_role);
    }

    public function test_individual_legacy_account_routes_fold_into_profile_sections(): void
    {
        $user = User::factory()->create([
            'account_role' => AccountRole::Individual->value,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('profile.show', ['section' => 'subscription']))
            ->assertRedirect(route('progress.dashboard', [
                'tab' => 'profile',
                'section' => 'subscription',
            ]));

        $this->actingAs($user)
            ->get(route('profile.show', ['tab' => 'downloads']))
            ->assertRedirect(route('progress.dashboard', [
                'tab' => 'profile',
                'section' => 'preferences',
            ]));
    }
}
