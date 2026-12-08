<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\TeacherBetaInvitationService;
use App\Services\UserAiReciteUsageService;
use App\Support\TeacherBeta;
use App\Support\TeacherOnboarding;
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
            ->assertRedirect(route('teacher-beta.ended'));

        $this->get(route('teacher-beta.ended'))
            ->assertOk()
            ->assertSee(__('ui.teacher_beta_ended_title'));
    }

    public function test_week_one_group_caps_invites_at_five(): void
    {
        $this->useBeta();
        $service = app(TeacherBetaInvitationService::class);

        foreach (range(1, 5) as $index) {
            $service->invite("teacher{$index}@school.test", "Teacher {$index}");
        }

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $service->invite('teacher6@school.test', 'Teacher 6');
    }

    public function test_admin_can_raise_the_current_group_limit(): void
    {
        $this->useBeta();
        config(['mutqin.admin_emails' => ['ops@mutqin.ai']]);
        $admin = User::factory()->admin()->create(['email' => 'ops@mutqin.ai']);
        $groupId = \App\Models\TeacherBetaGroup::query()->where('name', 'Week 1')->value('id');

        $this->actingAs($admin)
            ->putJson('/api/admin/teacher-beta/groups/'.$groupId, [
                'name' => 'Week 1',
                'participant_limit' => 6,
            ])
            ->assertOk()
            ->assertJsonPath('group.participant_limit', 6);

        $service = app(TeacherBetaInvitationService::class);
        foreach (range(1, 6) as $index) {
            $service->invite("raised{$index}@school.test", "Raised {$index}");
        }

        $this->assertSame(6, \App\Models\TeacherBetaInvitation::query()->count());
    }

    public function test_real_student_entry_stays_locked_until_an_admin_enables_it(): void
    {
        $this->useBeta();
        $invited = app(TeacherBetaInvitationService::class)->invite('teacher@school.test', 'Teacher');

        $this->assertFalse(TeacherBeta::realStudentImportsEnabled());

        $teacher = app(TeacherBetaInvitationService::class)->ensurePersonalClassroom($invited['user']->fresh());
        TeacherOnboarding::rememberBetaPreferences($teacher, ['beta_demo_seeded' => '1']);

        $this->assertSame('1', $teacher->fresh()->teacher_onboarding['preferences']['beta_demo_seeded']);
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