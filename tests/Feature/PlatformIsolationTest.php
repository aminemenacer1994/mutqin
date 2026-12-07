<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\User;
use App\Services\Auth\UserRoleService;
use App\Support\PlatformContextResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_a_workspace_sets_the_active_platform_without_changing_login_preference(): void
    {
        $this->enableParentFeatures();
        $this->enableTeacherFeatures();

        $user = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'preferred_platform' => null,
        ]);
        app(UserRoleService::class)->grant($user, AccountRole::Parent);

        $this->actingAs($user)
            ->get(route('parent.dashboard'))
            ->assertOk()
            ->assertSee('data-platform-shell="parent"', false)
            ->assertSee('data-tour="nav-parent-dashboard"', false)
            ->assertDontSee('data-tour="nav-dashboard"', false)
            ->assertSessionHas(PlatformContextResolver::SESSION_KEY, 'parent');

        $this->assertNull($user->fresh()->preferred_platform);

        $this->actingAs($user)
            ->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('data-tour="nav-dashboard"', false)
            ->assertSessionHas(PlatformContextResolver::SESSION_KEY, 'teacher');

        $this->assertNull($user->fresh()->preferred_platform);
    }

    public function test_parent_only_accounts_do_not_enter_the_teacher_workspace(): void
    {
        $this->enableParentFeatures();
        $this->enableTeacherFeatures();

        $parent = User::factory()->create([
            'account_role' => AccountRole::Parent->value,
        ]);
        app(UserRoleService::class)->grant($parent, AccountRole::Parent);

        $this->actingAs($parent)
            ->get(route('teacher.dashboard'))
            ->assertRedirect(route('parent.dashboard'));

        $this->assertNull(session(PlatformContextResolver::SESSION_KEY));
    }

    public function test_parent_widget_preview_omits_teacher_records(): void
    {
        $this->enableParentFeatures();
        $this->enableTeacherFeatures();
        config(['widgets.enabled' => true]);

        $user = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
        ]);
        app(UserRoleService::class)->grant($user, AccountRole::Parent);

        $this->actingAs($user)->get(route('parent.dashboard'))->assertOk();

        $preview = $this->actingAs($user)
            ->getJson(route('api.v1.widgets.preview', ['platform' => 'parent']))
            ->assertOk();

        $keys = array_keys($preview->json('widgets') ?? []);
        $this->assertNotEmpty($keys);
        foreach ($keys as $key) {
            $this->assertStringStartsNotWith('teacher_', (string) $key);
        }

        $this->actingAs($user)
            ->getJson(route('api.v1.widgets.preview', ['platform' => 'teacher']))
            ->assertOk()
            ->assertJsonMissingPath('widgets.parent_children_overview');
    }

    public function test_parent_api_rejects_another_role_declared_on_the_request(): void
    {
        $this->enableParentFeatures();
        $this->enableTeacherFeatures();

        $user = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
        ]);
        app(UserRoleService::class)->grant($user, AccountRole::Parent);

        $this->actingAs($user)
            ->getJson(route('api.parent.shell'), ['X-Mutqin-Platform' => 'teacher'])
            ->assertForbidden();

        $this->actingAs($user)
            ->getJson(route('api.parent.shell'), ['X-Mutqin-Platform' => 'parent'])
            ->assertOk();
    }
}
