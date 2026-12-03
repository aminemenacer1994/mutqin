<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\TeacherBetaInvitationService;
use App\Services\UserAiReciteUsageService;
use App\Support\TeacherBeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TeacherBetaManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_teacher_slot_cap_blocks_new_invites(): void
    {
        $this->useBeta();
        config(['mutqin.teacher_beta.max_teachers' => 1]);
        $service = app(TeacherBetaInvitationService::class);
        $service->invite('first@school.test', 'First');

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->invite('second@school.test', 'Second');
    }

    public function test_suspended_teachers_cannot_sign_in(): void
    {
        $this->useBeta();
        $service = app(TeacherBetaInvitationService::class);
        $invited = $service->invite('teacher@school.test', 'Teacher');
        $service->suspend('teacher@school.test');

        $this->post('/login', [
            'email' => 'teacher@school.test',
            'password' => $invited['password'],
        ])->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
    }

    public function test_beta_teacher_daily_ai_limit_defaults_to_five(): void
    {
        $this->useBeta();
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Teacher');
        $teacher = $invited['user']->fresh();
        $usage = app(UserAiReciteUsageService::class);

        $this->assertSame(5, $usage->resolvedDailyLimit($teacher));
    }

    public function test_beta_admin_api_lists_invitations(): void
    {
        $this->useBeta();
        config(['mutqin.admin_emails' => ['ops@mutqin.ai']]);
        $admin = User::factory()->admin()->create(['email' => 'ops@mutqin.ai']);
        app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Teacher');

        $this->actingAs($admin)
            ->getJson('/api/admin/teacher-beta')
            ->assertOk()
            ->assertJsonPath('limits.max_teachers', 50)
            ->assertJsonPath('invitations.0.email', 'teacher@school.test');
    }

    public function test_expired_program_blocks_invited_teacher_access(): void
    {
        $this->useBeta();
        config(['mutqin.teacher_beta.ends_at' => now()->subDay()->toDateTimeString()]);
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Teacher');

        $this->actingAs($invited['user']->fresh())
            ->get('/teacher')
            ->assertRedirect(route('login'));
    }

    private function useBeta(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'app.url' => 'https://beta.mutqin.ai',
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');
        $this->enableTeacherFeatures();
    }
}