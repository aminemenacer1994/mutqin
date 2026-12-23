<?php

namespace Tests\Feature;

use App\Jobs\ProcessStudentImportBatchJob;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\StudentImportBatch;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Organisations\GroupMembershipService;
use App\Services\Organisations\StudentAccessAuthorizer;
use App\Services\Organisations\StudentImportCommitService;
use App\Services\Teacher\BetaDemoClassroomPlanter;
use App\Services\Teacher\TeacherOnboardingMigration;
use App\Support\BetaTeacherOnboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesBetaTeachers;
use Tests\TestCase;

class BetaTeacherOnboardingTest extends TestCase
{
    use CreatesBetaTeachers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        config(['app.url' => 'https://beta.mutqin.ai', 'mutqin.teacher_beta.enabled' => true, 'mutqin.teacher_beta.host' => 'beta.mutqin.ai']);
        URL::forceRootUrl('https://beta.mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'beta.mutqin.ai']);
        Storage::fake('student_imports');
    }

    private function teacher(bool $visitDashboard = true): User
    {
        $result = $this->betaTeacher(Str::uuid().'@school.test', 'Amina Teacher');
        $teacher = $result['user'];
        $this->actingAs($teacher);
        if ($visitDashboard) {
            $this->get('/teacher')->assertOk();
            $teacher = $teacher->fresh();
            $this->actingAs($teacher);
        }

        return $teacher;
    }

    public function test_teacher_dashboard_seeds_demo_data_before_onboarding_completes(): void
    {
        $result = $this->betaTeacher(Str::uuid().'@school.test', 'Preload Teacher');
        $teacher = $result['user'];
        $this->assertFalse(BetaTeacherOnboarding::state($teacher)['completed']);
        $this->assertSame(0, User::query()->where('email', 'like', '%@students.beta.mutqin.test')->count());

        $this->actingAs($teacher)->get('/teacher')->assertOk();

        $this->assertSame(10, User::query()->where('email', 'like', '%@students.beta.mutqin.test')->count());
        $this->assertGreaterThanOrEqual(BetaDemoClassroomPlanter::MIN_HOMEWORK * 10, TeacherAssignment::query()->where('teacher_id', $teacher->id)->count());
        $this->assertGreaterThanOrEqual(BetaDemoClassroomPlanter::MIN_LEARNING_PLANS * 10, LearningPlan::query()->where('teacher_id', $teacher->id)->count());
        $state = BetaTeacherOnboarding::state($teacher->fresh());
        $this->assertTrue($state['completed']);
        $this->assertSame('pending', $state['tour']['status']);
        $this->assertSame(BetaTeacherOnboarding::TOUR_VERSION, $state['tour']['version']);
    }

    public function test_dashboard_does_not_redirect_to_the_previous_asset_when_a_teacher_has_multiple_classes(): void
    {
        $teacher = $this->betaTeacher('multiple.classes@school.test')['user'];
        $group = LearningGroup::factory()->create(['organisation_id' => $teacher->organisation_id]);
        app(GroupMembershipService::class)->joinAsTeacher($teacher, $group);

        $this->actingAs($teacher)
            ->from('https://beta.mutqin.ai/sw.js')
            ->get('/teacher')
            ->assertOk()
            ->assertViewIs('teacher.dashboard');

        $this->assertSame(10, User::query()->whereIn('email', app(TeacherOnboardingMigration::class)->demoStudentEmails($teacher))->count());
    }

    public function test_dashboard_completes_a_partial_demo_roster_without_changing_sample_emails(): void
    {
        $teacher = $this->betaTeacher('partial.samples@school.test')['user'];
        $migration = app(TeacherOnboardingMigration::class);
        $batch = $migration->createNamedStudentBatch($teacher, Request::create('/', 'POST', [
            'student_names' => TeacherOnboardingMigration::DEMO_NAMES[0],
        ]));
        app(StudentImportCommitService::class)->commit($teacher, $batch);

        $this->actingAs($teacher)->from('https://beta.mutqin.ai/sw.js')->get('/teacher')->assertOk();
        $this->get('/teacher')->assertOk();

        $this->assertSame(10, User::query()->whereIn('email', $migration->demoStudentEmails($teacher))->count());
        $this->assertSame(10, User::query()->where('email', 'like', '%@students.beta.mutqin.test')->count());
        $this->assertDatabaseCount('student_import_batches', 2);
    }

    public function test_dashboard_sample_setup_finishes_when_normal_imports_use_the_queue(): void
    {
        Queue::fake();
        config(['mutqin.student_import.queue_processing' => true]);
        $teacher = $this->betaTeacher('queued.samples@school.test')['user'];

        $this->actingAs($teacher)->from('https://beta.mutqin.ai/sw.js')->get('/teacher')->assertOk();

        $this->assertSame(10, User::query()->whereIn('email', app(TeacherOnboardingMigration::class)->demoStudentEmails($teacher))->count());
        Queue::assertNotPushed(ProcessStudentImportBatchJob::class);
    }

    public function test_demo_validation_failure_does_not_redirect_or_block_the_dashboard(): void
    {
        $teacher = $this->betaTeacher('sample.failure@school.test')['user'];
        $errors = ['demo' => ['Sample import could not be completed.']];
        $this->mock(TeacherOnboardingMigration::class)
            ->shouldReceive('ensureBetaDemoClassroom')
            ->twice()
            ->andThrow(ValidationException::withMessages($errors));
        Log::shouldReceive('warning')->twice()->with('Beta demo classroom setup failed.', [
            'teacher_id' => $teacher->id,
            'errors' => $errors,
        ]);

        foreach (['/sw.js', '/teacher'] as $previous) {
            $this->actingAs($teacher)->from('https://beta.mutqin.ai'.$previous)
                ->get('/teacher')->assertOk()->assertViewIs('teacher.dashboard');
        }
        $this->assertAuthenticatedAs($teacher);
    }

    public function test_registration_is_open_to_any_teacher_and_forces_the_teacher_role(): void
    {
        $form = ['name' => 'Open Teacher', 'email' => 'open@school.test', 'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123', 'account_role' => 'parent'];
        $this->post('/register', $form)->assertRedirect(route('teacher.dashboard'));
        $user = User::where('email', $form['email'])->firstOrFail();
        $this->assertTrue($user->isTeacher());
        $this->assertFalse($user->isParent());
        $this->assertFalse($user->isStudent());
        $this->assertNotNull($user->organisation_id);

        $this->post('/sign-out');
        $second = ['name' => 'Second Teacher', 'email' => 'second@school.test', 'password' => 'Secret-pass-123', 'password_confirmation' => 'Secret-pass-123'];
        $this->post('/register', $second)->assertRedirect(route('teacher.dashboard'));
        $this->assertTrue(User::where('email', $second['email'])->firstOrFail()->isTeacher());

        $this->post('/sign-out');
        $this->post('/login', ['email' => $form['email'], 'password' => 'Secret-pass-123'])->assertRedirect(route('teacher.dashboard'));
    }

    public function test_legacy_setup_wizard_actions_are_unavailable_after_spotlight_prime(): void
    {
        $teacher = $this->teacher();
        $this->patchJson('/api/teacher/onboarding', ['action' => 'continue'])->assertUnprocessable();
        $this->patchJson('/api/teacher/onboarding', ['action' => 'complete'])->assertUnprocessable();
        $this->postJson('/api/teacher/onboarding/students', [
            'student_name' => 'Sample Student',
            'request_id' => (string) Str::uuid(),
        ])->assertConflict();
        $this->assertSame(10, User::query()->where('email', 'like', '%@students.beta.mutqin.test')->count());
        $this->get('/teacher/onboarding')->assertRedirect(route('teacher.dashboard'));
        $this->post('/sign-out');
        $teacher->update(['password' => 'Secret-pass-123']);
        $this->post('/login', ['email' => $teacher->email, 'password' => 'Secret-pass-123'])->assertRedirect(route('teacher.dashboard'));
    }

    public function test_demo_classroom_is_seeded_without_the_setup_wizard(): void
    {
        $teacher = $this->teacher();
        $this->assertSame(10, User::query()->where('email', 'like', '%@students.beta.mutqin.test')->count());
        $this->get('/teacher')->assertOk();
        $this->assertSame(10, User::query()->where('email', 'like', '%@students.beta.mutqin.test')->count());
        $state = BetaTeacherOnboarding::state($teacher->fresh());
        $this->assertTrue($state['completed']);
        $this->assertSame('pending', $state['tour']['status']);
    }

    public function test_dismissals_are_account_scoped_and_profile_restarts_only_guidance(): void
    {
        $teacher = $this->teacher();
        foreach (BetaTeacherOnboarding::SECTIONS as $section) {
            $this->patchJson('/api/teacher/onboarding', ['action' => 'dismiss', 'section' => $section])->assertOk();
        }
        $this->patchJson('/api/teacher/onboarding', ['action' => 'dismiss', 'section' => 'bogus'])->assertUnprocessable();
        $this->assertCount(7, BetaTeacherOnboarding::state($teacher->fresh())['dismissed']);
        $other = $this->teacher();
        $this->assertSame([], BetaTeacherOnboarding::state($other)['dismissed']);
        $profile = $this->actingAs($teacher->fresh())->get('/profile')->assertOk();
        $profile->assertDontSee('action="restart"', false);
        $this->post('/teacher/onboarding', ['action' => 'restart'])->assertRedirect(route('teacher.dashboard'));
        $state = BetaTeacherOnboarding::state($teacher->fresh());
        $this->assertSame([], $state['dismissed']);
        $this->assertTrue($state['completed']);
    }

    public function test_existing_completed_teachers_do_not_restart_and_classroom_creation_is_idempotent(): void
    {
        $teacher = $this->teacher();
        $teacher->storeTeacherOnboarding(['status' => 'completed', 'completed_at' => now()->subMonth()->toIso8601String(), 'step' => 'migration']);
        $this->actingAs($teacher)->get('/teacher/onboarding')->assertRedirect(route('teacher.dashboard'));
        $this->get('/teacher')->assertOk();
        $this->get('/teacher')->assertOk();
        $this->assertSame(1, LearningGroup::where('organisation_id', $teacher->organisation_id)->count());
        $this->assertTrue(BetaTeacherOnboarding::state($teacher->fresh())['completed']);
    }

    public function test_private_beta_endpoints_are_unavailable_to_public_teachers(): void
    {
        $teacher = $this->teacher();
        config(['mutqin.teacher_beta.enabled' => false]);
        $this->actingAs($teacher)->patchJson('/api/teacher/onboarding', ['action' => 'restart'])->assertForbidden();
        $this->postJson('/api/teacher/onboarding/students', ['student_name' => 'Sample', 'request_id' => (string) Str::uuid()])->assertForbidden();
    }

    public function test_review_guidance_does_not_reuse_legacy_plan_completion(): void
    {
        $teacher = $this->teacher();
        $this->patchJson('/api/teacher/onboarding', ['action' => 'check', 'item' => 'plans', 'checked' => true])
            ->assertOk()->assertJsonPath('state.checklist', []);
        $this->patchJson('/api/teacher/onboarding', ['action' => 'check', 'item' => 'reviews', 'checked' => true])
            ->assertOk()->assertJsonPath('state.checklist', ['reviews']);
        $this->assertContains('plans', $teacher->fresh()->teacher_onboarding['beta']['checklist']);
        $this->patchJson('/api/teacher/onboarding', ['action' => 'hide_checklist'])
            ->assertOk()->assertJsonPath('state.checklist_hidden', true);
        $this->patchJson('/api/teacher/onboarding', ['action' => 'show_checklist'])
            ->assertOk()->assertJsonPath('state.checklist', ['reviews']);
    }

    public function test_checklist_is_saved_per_teacher_and_can_be_hidden_restored_and_unchecked(): void
    {
        $teacher = $this->teacher();
        $this->patchJson('/api/teacher/onboarding', ['action' => 'check', 'item' => 'students', 'checked' => true])
            ->assertOk()->assertJsonPath('state.checklist', ['students']);
        $this->patchJson('/api/teacher/onboarding', ['action' => 'check', 'item' => 'students', 'checked' => true])
            ->assertOk()->assertJsonPath('state.checklist', ['students']);
        $this->patchJson('/api/teacher/onboarding', ['action' => 'check', 'item' => 'invalid', 'checked' => true])->assertUnprocessable();
        $this->patchJson('/api/teacher/onboarding', ['action' => 'check', 'item' => 'plans'])->assertUnprocessable();
        $this->patchJson('/api/teacher/onboarding', ['action' => 'hide_checklist'])->assertOk()->assertJsonPath('state.checklist_hidden', true);
        $this->get('/teacher')->assertViewHas('auth', fn ($auth) => $auth['beta_onboarding']['checklist_hidden'] && $auth['beta_onboarding']['checklist'] === ['students']);
        $this->patchJson('/api/teacher/onboarding', ['action' => 'show_checklist'])->assertOk()->assertJsonPath('state.checklist_hidden', false);
        $this->patchJson('/api/teacher/onboarding', ['action' => 'hide_checklist'])->assertOk();
        $this->post('/teacher/onboarding', ['action' => 'restart'])->assertRedirect(route('teacher.dashboard'));
        $state = BetaTeacherOnboarding::state($teacher->fresh());
        $this->assertFalse($state['checklist_hidden']);
        $this->assertSame(['students'], $state['checklist']);
        $other = $this->teacher();
        $this->assertSame([], BetaTeacherOnboarding::state($other)['checklist']);
        $this->actingAs($teacher->fresh())->patchJson('/api/teacher/onboarding', ['action' => 'check', 'item' => 'students', 'checked' => false])
            ->assertOk()->assertJsonPath('state.checklist', []);
    }

    public function test_added_students_remain_visible_when_setup_is_reloaded(): void
    {
        $teacher = $this->teacher();
        $authorizer = app(StudentAccessAuthorizer::class);
        $this->assertSame(10, $authorizer->authorizedStudentIds($teacher->fresh())->count());
        $this->postJson(route('api.teacher.students.store'), ['name' => 'Practice Student'])
            ->assertCreated();
        $this->assertSame(11, $authorizer->authorizedStudentIds($teacher->fresh())->count());
        $other = $this->teacher();
        $this->assertSame(10, $authorizer->authorizedStudentIds($other->fresh())->count());
    }

    public function test_spotlight_tour_is_saved_and_restart_plays_it_again(): void
    {
        $teacher = $this->teacher();
        $this->assertSame('pending', BetaTeacherOnboarding::state($teacher)['tour']['status']);
        $this->patchJson('/api/teacher/onboarding', [
            'action' => 'tour',
            'status' => 'active',
            'step' => 2,
            'version' => BetaTeacherOnboarding::TOUR_VERSION,
        ])->assertOk()->assertJsonPath('state.tour.status', 'active')->assertJsonPath('state.tour.step', 2);
        $this->patchJson('/api/teacher/onboarding', [
            'action' => 'tour',
            'status' => 'completed',
            'step' => 2,
            'version' => BetaTeacherOnboarding::TOUR_VERSION,
        ])->assertOk()->assertJsonPath('state.tour.status', 'completed');
        $this->post('/teacher/onboarding', ['action' => 'restart'])->assertRedirect(route('teacher.dashboard'));
        $this->assertSame('pending', BetaTeacherOnboarding::state($teacher->fresh())['tour']['status']);
        $this->patchJson('/api/teacher/onboarding', ['action' => 'tour', 'status' => 'nope', 'step' => 0])->assertUnprocessable();
    }
}
