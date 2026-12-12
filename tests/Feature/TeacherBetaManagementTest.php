<?php

namespace Tests\Feature;

use App\Models\TeacherBetaGroup;
use App\Models\TeacherBetaInvitation;
use App\Models\TeacherBetaSetting;
use App\Models\User;
use App\Services\Auth\TeacherBetaInvitationService;
use App\Services\UserAiReciteUsageService;
use App\Support\TeacherBeta;
use App\Support\TeacherOnboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TeacherBetaManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_stored_and_environment_teacher_caps_no_longer_block_invites(): void
    {
        $this->useBeta();
        config(['mutqin.teacher_beta.max_teachers' => 1]);
        TeacherBetaSetting::query()->create(['max_teachers' => 1, 'active' => true]);
        $service = app(TeacherBetaInvitationService::class);
        $service->invite('first@school.test', 'First');

        $second = $service->invite('second@school.test', 'Second');
        $this->assertTrue(TeacherBeta::isInvitedTeacher($second['user']));
        $this->assertSame(2, TeacherBetaInvitation::query()->count());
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
            ->assertJsonPath('limits.max_teachers', null)
            ->assertJsonPath('limits.effective_cap', null)
            ->assertJsonPath('limits.remaining_slots', null)
            ->assertJsonPath('limits.invitations_unlimited', true)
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

    public function test_legacy_group_limit_does_not_cap_invites(): void
    {
        $this->useBeta();
        $service = app(TeacherBetaInvitationService::class);

        TeacherBetaGroup::query()->update(['participant_limit' => 1]);
        foreach (range(1, 5) as $index) {
            $service->invite("teacher{$index}@school.test", "Teacher {$index}");
        }

        $sixth = $service->invite('teacher6@school.test', 'Teacher 6');
        $this->assertTrue(TeacherBeta::isInvitedTeacher($sixth['user']));
    }

    public function test_admin_group_update_cannot_reintroduce_a_capacity_limit(): void
    {
        $this->useBeta();
        config(['mutqin.admin_emails' => ['ops@mutqin.ai']]);
        $admin = User::factory()->admin()->create(['email' => 'ops@mutqin.ai']);
        $groupId = TeacherBetaGroup::query()->where('name', 'Week 1')->value('id');

        $this->actingAs($admin)
            ->putJson('/api/admin/teacher-beta/groups/'.$groupId, [
                'name' => 'Week 1',
                'participant_limit' => 6,
            ])
            ->assertOk()
            ->assertJsonPath('group.participant_limit', null);

        $service = app(TeacherBetaInvitationService::class);
        foreach (range(1, 6) as $index) {
            $service->invite("raised{$index}@school.test", "Raised {$index}");
        }

        $this->assertSame(6, TeacherBetaInvitation::query()->count());
    }

    public function test_bulk_invites_do_not_silently_drop_addresses_after_fifty(): void
    {
        $this->useBeta();
        Mail::fake();
        config(['mutqin.admin_emails' => ['ops@mutqin.ai']]);
        $admin = User::factory()->admin()->create(['email' => 'ops@mutqin.ai']);
        $emails = array_map(fn ($index) => "bulk{$index}@school.test", range(1, 51));

        $response = $this->actingAs($admin)
            ->postJson('/api/admin/teacher-beta/invitations/bulk', ['emails' => implode("\n", $emails)])
            ->assertOk()
            ->assertJsonCount(51, 'results');

        $this->assertTrue(collect($response->json('results'))->every(fn ($result) => $result['ok']));
        $this->assertDatabaseHas('teacher_beta_invitations', ['email' => 'bulk51@school.test']);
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
