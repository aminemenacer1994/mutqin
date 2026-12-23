<?php

namespace Tests\Feature;

use App\Models\TeacherBetaSetting;
use App\Models\User;
use App\Services\UserAiReciteUsageService;
use App\Support\TeacherBeta;
use App\Support\TeacherOnboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesBetaTeachers;
use Tests\TestCase;

class TeacherBetaManagementTest extends TestCase
{
    use CreatesBetaTeachers;
    use RefreshDatabase;

    public function test_registration_closes_when_a_stored_cap_is_reached(): void
    {
        $this->useBeta();
        config(['mutqin.teacher_beta.max_teachers' => 1]);
        TeacherBetaSetting::query()->create(['max_teachers' => 1, 'active' => true]);

        $first = $this->betaTeacher('first@school.test', 'First');
        $this->assertTrue(TeacherBeta::allows($first['user']->fresh()));

        $this->post('/register', [
            'name' => 'Second',
            'email' => 'second@school.test',
            'password' => 'Secret-pass-123',
            'password_confirmation' => 'Secret-pass-123',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => 'second@school.test']);
        $this->assertSame(1, TeacherBeta::teacherCount());
    }

    public function test_beta_teacher_daily_ai_limit_defaults_to_five(): void
    {
        $this->useBeta();
        config(['mutqin.unrestricted_subscription' => false]);
        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher')['user']->fresh();

        $this->assertSame(5, app(UserAiReciteUsageService::class)->resolvedDailyLimit($teacher));
    }

    public function test_beta_admin_api_lists_registered_teachers(): void
    {
        $this->useBeta();
        config(['mutqin.admin_emails' => ['ops@mutqin.ai']]);
        $admin = User::factory()->admin()->create(['email' => 'ops@mutqin.ai']);
        $this->betaTeacher('teacher@school.test', 'Teacher');

        $response = $this->actingAs($admin)
            ->getJson('/api/admin/teacher-beta')
            ->assertOk()
            ->assertJsonPath('limits.ai_recite_daily_limit', 5)
            ->assertJsonPath('metrics.teachers', 2)
            ->assertJsonMissingPath('invitations');

        $emails = collect($response->json('teachers'))->pluck('email')->all();
        $this->assertContains('teacher@school.test', $emails);
        $this->assertContains('ops@mutqin.ai', $emails);
    }

    public function test_expired_program_blocks_teacher_access(): void
    {
        $this->useBeta();
        config(['mutqin.teacher_beta.ends_at' => now()->subDay()->toDateTimeString()]);
        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher')['user']->fresh();

        $this->actingAs($teacher)
            ->get('/teacher')
            ->assertRedirect(route('teacher-beta.ended'));

        $this->get(route('teacher-beta.ended'))
            ->assertOk()
            ->assertSee(__('ui.teacher_beta_ended_title'));
    }

    public function test_real_student_entry_stays_locked_until_an_admin_enables_it(): void
    {
        $this->useBeta();
        $teacher = $this->betaTeacher('teacher@school.test', 'Teacher')['user']->fresh();

        $this->assertFalse(TeacherBeta::realStudentImportsEnabled());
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
