<?php

namespace Tests\Feature;

use App\Models\TeacherBetaSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TeacherBetaSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seed_command_creates_program_settings_on_beta_host(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'app.url' => 'https://beta.mutqin.ai',
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');

        $this->assertNull(TeacherBetaSetting::query()->first());

        $this->artisan('mutqin:seed-teacher-beta')
            ->assertSuccessful();

        $settings = TeacherBetaSetting::query()->first();
        $this->assertNotNull($settings);
        $this->assertTrue($settings->active);
    }
}