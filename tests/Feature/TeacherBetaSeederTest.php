<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\LearningPlan;
use App\Models\TeacherAssignment;
use App\Models\TeacherBetaSetting;
use App\Models\User;
use App\Services\Teacher\BetaDemoClassroomPlanter;
use App\Services\Teacher\TeacherOnboardingMigration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TeacherBetaSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mutqin.teacher_features_enabled' => true]);
    }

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

    public function test_seed_provisions_beta_admin_with_full_demo_classroom_when_operator_password_set(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.teacher_beta.operator_password' => 'BetaOperator1!',
            'mutqin.admin_emails' => ['ops.beta@school.test'],
            'app.url' => 'https://beta.mutqin.ai',
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');

        $this->artisan('mutqin:seed-teacher-beta')
            ->assertSuccessful();

        $admin = User::query()->where('email', 'ops.beta@school.test')->first();
        $this->assertNotNull($admin);
        $this->assertTrue($admin->is_admin);
        $this->assertTrue($admin->isTeacher());
        $this->assertSame(AccountRole::Individual->value, $admin->account_role->value);
        $this->assertTrue(Hash::check('BetaOperator1!', (string) $admin->password));
        $this->assertNotNull($admin->organisation_id);

        $this->assertGreaterThanOrEqual(
            BetaDemoClassroomPlanter::MIN_HOMEWORK,
            TeacherAssignment::query()->where('teacher_id', $admin->id)->count()
        );
        $this->assertGreaterThanOrEqual(
            BetaDemoClassroomPlanter::MIN_LEARNING_PLANS,
            LearningPlan::query()->where('teacher_id', $admin->id)->count()
        );

        $sampleEmails = app(TeacherOnboardingMigration::class)->demoStudentEmails($admin);
        $this->assertCount(10, $sampleEmails);
        $this->assertSame(
            10,
            User::query()->whereIn('email', $sampleEmails)->count()
        );
    }
}