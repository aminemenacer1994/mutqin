<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WidgetDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class WidgetSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['widgets.enabled' => true]);
    }

    public function test_catalog_and_preferences_round_trip(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson(route('api.v1.widgets.catalog'))
            ->assertOk()
            ->assertJsonPath('native_only_disclaimer_key', 'widgets.settings.native_only_disclaimer')
            ->assertJsonStructure(['widgets', 'platform_guides', 'roles']);

        $this->actingAs($user)
            ->patchJson(route('api.v1.widgets.preferences.update'), [
                'offline_cache_enabled' => false,
                'show_stale_indicators' => true,
            ])
            ->assertOk()
            ->assertJsonPath('preferences.offline_cache_enabled', false);

        $this->actingAs($user)
            ->getJson(route('api.v1.widgets.preview'))
            ->assertOk()
            ->assertJsonPath('preview', true)
            ->assertJsonStructure(['client_hints', 'widgets']);
    }

    public function test_logout_revokes_widget_devices(): void
    {
        $user = User::factory()->create();
        $deviceUuid = (string) Str::uuid();

        $this->actingAs($user)->postJson(route('api.v1.widgets.devices.store'), [
            'device_uuid' => $deviceUuid,
            'platform' => 'ios',
        ])->assertCreated();

        $this->assertDatabaseHas('widget_devices', [
            'device_uuid' => $deviceUuid,
            'revoked_at' => null,
        ]);

        $this->post(route('logout'));

        $this->assertNotNull(WidgetDevice::query()->where('device_uuid', $deviceUuid)->value('revoked_at'));
    }
}