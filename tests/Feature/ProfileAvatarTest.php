<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\ParentGuardianPermission;
use App\Enums\ParentLinkStatus;
use App\Models\ParentStudentLink;
use App\Models\User;
use App\Support\ProfileAvatar;
use App\Support\ProfileAvatarDisk;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileAvatarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        if (! function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP support is required for profile avatars.');
        }

        Storage::fake(ProfileAvatarDisk::name());
    }

    public function test_user_can_upload_crop_and_remove_avatar(): void
    {
        $user = User::factory()->create([
            'account_role' => AccountRole::Individual->value,
        ]);

        $file = UploadedFile::fake()->image('avatar.jpg', 800, 600);

        $this->actingAs($user)
            ->postJson(route('api.profile.avatar.store'), [
                'avatar' => $file,
                'crop_x' => 0.2,
                'crop_y' => 0.2,
                'crop_size' => 0.8,
            ])
            ->assertOk()
            ->assertJsonPath('avatar.kind', 'upload');

        $this->actingAs($user)
            ->post(route('api.profile.avatar.store'), [
                'avatar' => UploadedFile::fake()->image('browser.jpg', 640, 480),
                'crop_x' => '0.25',
                'crop_y' => '0.25',
                'crop_size' => '0.75',
            ])
            ->assertOk()
            ->assertJsonPath('avatar.kind', 'upload');

        $user->refresh();
        $this->assertNotNull($user->avatar_upload_path);
        Storage::disk(ProfileAvatarDisk::name())->assertExists((string) $user->avatar_upload_path);

        $full = $this->actingAs($user)
            ->get(route('profile.avatar.show', ['user' => $user->id]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        $small = $this->actingAs($user)
            ->get(route('profile.avatar.show', ['user' => $user->id, 'w' => 96]))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp');

        $this->assertLessThan(
            strlen($full->getContent()),
            strlen($small->getContent()),
            'Sized avatar delivery should be smaller than the stored master.'
        );

        $this->assertNotNull(ProfileAvatar::uploadSrcset($user->fresh()));

        $this->actingAs($user)
            ->deleteJson(route('api.profile.avatar.destroy'))
            ->assertOk()
            ->assertJsonPath('avatar.kind', 'initials');

        $user->refresh();
        $this->assertNull($user->avatar_upload_path);
    }

    public function test_parent_can_manage_child_avatar_with_permission(): void
    {
        $this->enableParentFeatures();

        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        $child = User::factory()->create(['account_role' => AccountRole::Student->value]);

        ParentStudentLink::factory()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $child->id,
            'status' => ParentLinkStatus::Approved->value,
            'permissions' => [ParentGuardianPermission::ManageAvatar->value],
        ]);

        $file = UploadedFile::fake()->image('child.png', 640, 640);

        $this->actingAs($parent)
            ->postJson(route('api.profile.avatar.store'), [
                'avatar' => $file,
                'managed_user_id' => $child->id,
            ])
            ->assertOk();

        $this->actingAs($parent)
            ->get(route('profile.avatar.show', ['user' => $child->id]))
            ->assertOk();

        $this->actingAs($parent)
            ->getJson(route('api.profile.avatar.show', ['managed_user_id' => $child->id]))
            ->assertOk()
            ->assertJsonPath('avatar.kind', 'upload');
    }

    public function test_unauthorised_viewer_cannot_fetch_child_avatar(): void
    {
        $owner = User::factory()->create(['account_role' => AccountRole::Student->value]);
        $stranger = User::factory()->create();

        $file = UploadedFile::fake()->image('mine.jpg', 400, 400);
        $this->actingAs($owner)
            ->postJson(route('api.profile.avatar.store'), ['avatar' => $file])
            ->assertOk();

        $this->actingAs($stranger)
            ->get(route('profile.avatar.show', ['user' => $owner->id]))
            ->assertForbidden();
    }

    public function test_preset_avatar_does_not_require_delivery_route(): void
    {
        $user = User::factory()->create([
            'avatar' => 'https://lh3.googleusercontent.com/example-avatar',
        ]);

        $this->actingAs($user)
            ->putJson(route('api.profile.avatar.preset'), ['preset_key' => ProfileAvatar::PRESET_KEYS[0]])
            ->assertOk()
            ->assertJsonPath('avatar.kind', 'preset');

        $user->refresh();
        $this->assertSame(ProfileAvatar::PRESET_KEYS[0], $user->avatar_preset_key);
        $this->assertNull($user->avatar);
        $this->assertStringContainsString('/img/avatars/presets/', (string) ProfileAvatar::displayUrl($user));
    }
}