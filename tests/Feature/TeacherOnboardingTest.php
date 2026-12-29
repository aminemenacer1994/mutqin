<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\PlatformContext;
use App\Jobs\CommitStudentImportBatchJob;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\LearningGroupInvitation;
use App\Models\LearningPlan;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\ParentInvitation;
use App\Models\StudentImportBatch;
use App\Models\StudentImportRow;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Auth\UserRoleService;
use App\Support\AuthRedirect;
use App\Support\Demo\PlatformDemoCatalog;
use App\Support\LandingPreviewDemo;
use App\Support\TeacherOnboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TeacherOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_new_teacher_registration_opens_classroom_setup_and_keeps_other_roles(): void
    {
        $this->post(route('register'), $this->registration('New Teacher', 'new-teacher@example.com', 'teacher'))
            ->assertRedirect(route('teacher.dashboard'));

        $teacher = User::where('email', 'new-teacher@example.com')->firstOrFail();
        $this->assertSame('pending', $teacher->teacher_onboarding['status']);
        $this->assertSame('environment', $teacher->teacher_onboarding['step']);

        $this->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('teacher-dashboard', false);

        $this->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_greeting', ['name' => 'New']))
            ->assertSee(__('ui.teacher_onboarding_environment_title'))
            ->assertSee(__('ui.teacher_onboarding_environment_independent'))
            ->assertSee(__('ui.teacher_onboarding_environment_academy'))
            ->assertSee(__('ui.teacher_onboarding_environment_masjid'))
            ->assertSee(__('ui.teacher_onboarding_environment_starting'))
            ->assertDontSee('Your first lesson')
            ->assertDontSee('What should students do first?')
            ->assertDontSee('New hifz and revision')
            ->assertDontSee('Choose a lesson type.')
            ->assertSee('role="progressbar"', false)
            ->assertSee('class="auth-page auth-page--compact"', false)
            ->assertSee('class="auth-role__mark"', false)
            ->assertSee('max-width: 640px', false)
            ->assertSee(__('ui.teacher_onboarding_skip_step'))
            ->assertSee(__('ui.teacher_onboarding_skip_setup'))
            ->assertDontSee('data-pwa-after-account', false)
            ->assertDontSee('<teacher-dashboard', false);

        $this->post(route('logout'));

        $this->post(route('register'), $this->registration('Student Learner', 'student-role@example.com', 'student'))
            ->assertRedirect(route('onboarding.connections'));

        $this->get(route('onboarding.connections'))
            ->assertOk();

        $this->post(route('logout'));

        $this->post(route('register'), $this->registration('Solo Learner', 'solo-role@example.com'))
            ->assertRedirect(route('memorisation'));

        $this->post(route('logout'));

        $this->get(route('register'))
            ->assertOk()
            ->assertSee('class="auth-page"', false)
            ->assertSee('id="register-form"', false)
            ->assertSee('data-register-progress', false)
            ->assertDontSee('class="auth-page auth-page--compact"', false)
            ->assertDontSee(__('ui.teacher_onboarding_environment_title'), false);
    }

    public function test_setup_persists_steps_back_skip_refresh_and_dashboard_access(): void
    {
        $teacher = $this->registerTeacher();

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'continue',
            'teaching_environment' => 'masjid',
        ])->assertRedirect(route('teacher.onboarding'));

        $teacher = $teacher->fresh();
        $this->assertNull($teacher->organisation_id);
        $this->assertSame(0, $teacher->organisationMemberships()->count());

        $this->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_size_title'));

        $this->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_size_title'));

        $this->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('teacher-dashboard', false)
            ->assertDontSee('data-pwa-after-account', false);

        $this->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_size_title'));

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'back',
        ])->assertRedirect(route('teacher.onboarding'));

        $environment = $this->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_environment_title'))
            ->assertSee(__('ui.teacher_onboarding_environment_masjid'));
        $this->assertMatchesRegularExpression(
            '/name="teaching_environment"\s+value="masjid"\s+checked/',
            $environment->getContent(),
        );

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'skip',
        ])->assertRedirect(route('teacher.onboarding'));

        $teacher = $teacher->fresh();
        $this->assertSame('size', $teacher->teacher_onboarding['step']);
        $this->assertContains('environment', $teacher->teacher_onboarding['skipped']);
        $this->assertSame('masjid', $teacher->teacher_onboarding['preferences']['teaching_environment']);
        $this->assertNull($teacher->organisation_id);

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'continue',
            'classroom_size' => '31_plus',
        ])->assertRedirect(route('teacher.onboarding'));

        $this->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_migration_title_import'))
            ->assertSee(__('ui.teacher_onboarding_migration_lede_import'))
            ->assertSee(__('ui.teacher_onboarding_environment_note_masjid'))
            ->assertSee(__('ui.teacher_onboarding_alternative_names'))
            ->assertSee(__('ui.teacher_onboarding_go_dashboard'))
            ->assertSee('id="teacher-onboarding-roster-file"', false)
            ->assertDontSee('value="invite"', false)
            ->assertDontSee('Your first lesson')
            ->assertDontSee('What should students do first?')
            ->assertDontSee('<table', false);

        $this->from(route('teacher.onboarding'))
            ->post(route('teacher.onboarding.update'), [
                'action' => 'preview',
                'pasted_text' => "email,name\nnew.student@example.test,New Student\n",
            ])->assertRedirect(route('teacher.onboarding'))
            ->assertSessionHasErrors('group');

        $this->assertSame(0, Organisation::query()->count());
        $this->assertSame(0, StudentImportBatch::query()->count());
        $this->assertSame(0, User::query()->where('email', 'new.student@example.test')->count());

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'dashboard',
        ])->assertRedirect(route('teacher.dashboard'));

        $this->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertDontSee('data-pwa-after-account', false)
            ->assertDontSee('id="mutqin-ios-pwa"', false);

        $teacher = $teacher->fresh();
        $this->assertSame('completed', $teacher->teacher_onboarding['status']);
        $this->assertSame('dashboard', $teacher->teacher_onboarding['preferences']['migration_method']);
        $this->assertSame('31_plus', $teacher->teacher_onboarding['preferences']['classroom_size']);
        $this->assertNull($teacher->organisation_id);
        $this->assertSame(0, $teacher->organisationMemberships()->count());
        $this->assertSame(0, TeacherAssignment::query()->where('teacher_id', $teacher->id)->count());
        $this->assertNotNull($teacher->teacher_onboarding['completed_at']);

        $this->post(route('logout'));
        $this->post(route('login'), [
            'email' => $teacher->email,
            'password' => 'secret12',
        ])->assertRedirect(route('teacher.dashboard'));

        $this->get(route('teacher.onboarding'))->assertRedirect(route('teacher.dashboard'));
    }

    public function test_skip_setup_is_not_offered_again(): void
    {
        $teacher = $this->registerTeacher();

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'dismiss',
        ])->assertRedirect(route('teacher.dashboard'));

        $teacher = $teacher->fresh();
        $this->assertSame('dismissed', $teacher->teacher_onboarding['status']);

        TeacherOnboarding::offer($teacher->fresh());
        $this->assertSame('dismissed', $teacher->fresh()->teacher_onboarding['status']);

        $this->post(route('logout'));
        $this->post(route('login'), [
            'email' => $teacher->email,
            'password' => 'secret12',
        ])->assertRedirect(route('teacher.dashboard'));
    }

    public function test_existing_teachers_keep_the_dashboard(): void
    {
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
        ]);

        $this->assertNull($teacher->teacher_onboarding);
        $this->assertSame(route('teacher.dashboard', absolute: false), AuthRedirect::path($teacher));

        $this->actingAs($teacher)
            ->get(route('teacher.onboarding'))
            ->assertRedirect(route('teacher.dashboard'));

        $this->actingAs($teacher)
            ->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertDontSee('data-pwa-after-account', false)
            ->assertDontSee('id="mutqin-ios-pwa"', false);

        auth()->logout();

        $this->post(route('login'), [
            'email' => $teacher->email,
            'password' => 'password',
        ])->assertRedirect(route('teacher.dashboard'));
    }

    public function test_other_roles_cannot_open_teacher_setup(): void
    {
        $student = User::factory()->create(['account_role' => AccountRole::Student->value]);
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        $learner = User::factory()->create(['account_role' => AccountRole::Individual->value]);

        $this->actingAs($student)->get(route('teacher.onboarding'))->assertForbidden();
        $this->actingAs($parent)->get(route('teacher.onboarding'))->assertForbidden();
        $this->actingAs($learner)->get(route('teacher.onboarding'))->assertForbidden();
        $this->actingAs($learner)->post(route('teacher.onboarding.update'), [
            'action' => 'continue',
            'teaching_environment' => 'academy',
        ])->assertForbidden();
    }

    public function test_setup_stays_hidden_until_email_verification_and_teacher_features(): void
    {
        $this->requireEmailVerification();

        $this->post(route('register'), $this->registration('Unverified Teacher', 'unverified-teacher@example.com', 'teacher'))
            ->assertRedirect(route('verification.notice'));

        $teacher = User::where('email', 'unverified-teacher@example.com')->firstOrFail();
        $this->assertSame('pending', $teacher->teacher_onboarding['status']);
        $this->assertNull($teacher->email_verified_at);

        $this->get(route('teacher.onboarding'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))
            ->assertOk()
            ->assertDontSee('data-pwa-after-account', false)
            ->assertDontSee('id="mutqin-ios-pwa"', false);

        $teacher->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($teacher->fresh())
            ->get(route('login'))
            ->assertRedirect(route('teacher.dashboard'));

        config(['mutqin.teacher_features_enabled' => false]);

        $this->actingAs($teacher->fresh())
            ->get(route('teacher.onboarding'))
            ->assertNotFound();

        $this->assertSame(route('memorisation', absolute: false), AuthRedirect::path($teacher->fresh()));
    }

    public function test_activating_the_teacher_role_offers_setup_once(): void
    {
        $user = User::factory()->create([
            'account_role' => AccountRole::Individual->value,
            'preferred_platform' => PlatformContext::Learner->value,
        ]);

        app(UserRoleService::class)->grant($user, AccountRole::Teacher);

        $user = $user->fresh();
        $this->assertSame('pending', $user->teacher_onboarding['status']);
        $this->assertSame(route('memorisation', absolute: false), AuthRedirect::path($user));

        $this->actingAs($user)
            ->post(route('platform.switch'), ['platform' => 'teacher'])
            ->assertRedirect(route('teacher.dashboard'));

        $this->post(route('teacher.onboarding.update'), ['action' => 'dismiss']);

        app(UserRoleService::class)->grant($user->fresh(), AccountRole::Teacher);

        $this->assertSame('dismissed', $user->fresh()->teacher_onboarding['status']);

        $this->actingAs($user->fresh())
            ->post(route('platform.switch'), ['platform' => 'teacher'])
            ->assertRedirect(route('teacher.dashboard'));
    }

    public function test_continue_requires_the_current_choice(): void
    {
        $this->registerTeacher();

        $this->from(route('teacher.onboarding'))
            ->post(route('teacher.onboarding.update'), [
                'action' => 'continue',
                'teaching_focus' => 'both',
                'lesson_focus' => 'revision',
            ])->assertRedirect(route('teacher.onboarding'))
            ->assertSessionHasErrors('teaching_environment');

        $teacher = User::where('email', 'classroom-setup@example.com')->firstOrFail();
        $this->assertNull($teacher->teacher_onboarding['preferences']['teaching_environment']);
        $this->assertArrayNotHasKey('teaching_focus', $teacher->teacher_onboarding['preferences']);
        $this->assertArrayNotHasKey('lesson_focus', $teacher->teacher_onboarding['preferences']);

        $this->get(route('teacher.onboarding'))
            ->assertSee(__('ui.teacher_onboarding_environment_title'))
            ->assertDontSee('Your first lesson')
            ->assertDontSee('What should students do first?');
    }

    public function test_classroom_size_opens_one_migration_screen_and_one_alternative(): void
    {
        $this->assertSame('names', TeacherOnboarding::primaryMigration('1_10'));
        $this->assertSame('import', TeacherOnboarding::primaryMigration('11_30'));
        $this->assertSame('import', TeacherOnboarding::primaryMigration('31_plus'));
        $this->assertSame('demo', TeacherOnboarding::primaryMigration('none'));
        $this->assertSame('names', TeacherOnboarding::primaryMigration(null));
        $this->assertSame('names', TeacherOnboarding::primaryMigration('memorisation'));
        $this->assertSame('simple', TeacherOnboarding::nameEntryMode(null));
        $this->assertSame('multiline', TeacherOnboarding::nameEntryMode('1_10'));

        $teacher = $this->registerTeacher();

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'continue',
            'teaching_environment' => 'independent',
        ]);
        $this->post(route('teacher.onboarding.update'), [
            'action' => 'continue',
            'classroom_size' => 'none',
        ]);

        $this->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_migration_title_demo'))
            ->assertSee(__('ui.teacher_onboarding_migration_lede_none'))
            ->assertSee(__('ui.teacher_onboarding_environment_note_independent'))
            ->assertSee(__('ui.teacher_onboarding_demo_open'))
            ->assertSee(__('ui.teacher_onboarding_alternative_simple'))
            ->assertSee('max-width: 640px', false)
            ->assertDontSee('<table', false);

        $this->from(route('teacher.onboarding'))
            ->post(route('teacher.onboarding.update'), [
                'action' => 'demo',
            ])->assertRedirect(route('teacher.onboarding'))
            ->assertSessionHasErrors('demo');

        $teacher = $teacher->fresh();
        $this->assertSame('in_progress', $teacher->teacher_onboarding['status']);
        $this->assertAuthenticatedAs($teacher);
        $this->assertNull($teacher->organisation_id);
        $this->assertSame(0, TeacherAssignment::query()->where('teacher_id', $teacher->id)->count());

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'switch',
            'migration_method' => 'names',
        ])->assertRedirect(route('teacher.onboarding'));

        $this->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee('id="teacher-onboarding-student-name"', false)
            ->assertDontSee('id="teacher-onboarding-student-names"', false);

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'dashboard',
        ])->assertRedirect(route('teacher.dashboard'));

        $teacher = $teacher->fresh();
        $this->assertSame('dashboard', $teacher->teacher_onboarding['preferences']['migration_method']);
        $this->assertSame('independent', $teacher->teacher_onboarding['preferences']['teaching_environment']);
        $this->assertNull($teacher->organisation_id);
        $this->assertSame(0, TeacherAssignment::query()->where('teacher_id', $teacher->id)->count());
    }

    public function test_obsolete_preferences_and_student_assignments_are_preserved(): void
    {
        $teacher = User::factory()->create([
            'name' => 'Legacy Teacher',
            'account_role' => AccountRole::Teacher->value,
            'teacher_onboarding' => [
                'status' => 'in_progress',
                'step' => 'lesson',
                'preferences' => [
                    'classroom_name' => 'Evening hifz',
                    'teaching_focus' => 'both',
                    'student_bring' => 'invite',
                    'lesson_focus' => 'memorisation',
                    'lesson_title' => 'First juz',
                ],
                'skipped' => ['classroom'],
                'offered_at' => now()->toIso8601String(),
                'completed_at' => null,
                'dismissed_at' => null,
            ],
        ]);

        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'hifz_category' => 'sabqi',
            'activity' => 'hifz',
        ]);

        $this->actingAs($teacher)
            ->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_migration_title_names'))
            ->assertSee(__('ui.teacher_onboarding_migration_lede_default'))
            ->assertSee(__('ui.teacher_onboarding_names_simple_label'))
            ->assertDontSee('Your first lesson')
            ->assertDontSee('What should students do first?')
            ->assertDontSee('class="teacher-onboarding__badge"', false);

        $this->actingAs($teacher)->post(route('teacher.onboarding.update'), [
            'action' => 'continue',
            'migration_method' => 'dashboard',
            'teaching_focus' => 'recitation',
            'lesson_focus' => 'revision',
        ])->assertRedirect(route('teacher.dashboard'));

        $teacher = $teacher->fresh();
        $preferences = $teacher->teacher_onboarding['preferences'];
        $this->assertSame('completed', $teacher->teacher_onboarding['status']);
        $this->assertSame('migration', $teacher->teacher_onboarding['step']);
        $this->assertContains('classroom', $teacher->teacher_onboarding['skipped']);
        $this->assertSame('Evening hifz', $preferences['classroom_name']);
        $this->assertSame('both', $preferences['teaching_focus']);
        $this->assertSame('invite', $preferences['student_bring']);
        $this->assertSame('memorisation', $preferences['lesson_focus']);
        $this->assertSame('First juz', $preferences['lesson_title']);
        $this->assertSame('dashboard', $preferences['migration_method']);
        $this->assertNull($teacher->organisation_id);
        $this->assertSame(0, $teacher->organisationMemberships()->count());
        $this->assertSame(1, TeacherAssignment::query()->where('teacher_id', $teacher->id)->count());
        $this->assertSame('sabqi', $assignment->fresh()->hifz_category);
        $this->assertSame('hifz', $assignment->fresh()->activity);
    }

    public function test_small_classroom_previews_names_and_does_not_create_accounts(): void
    {
        Mail::fake();
        $teacher = $this->teacherOnMigration('1_10');

        $this->actingAs($teacher)
            ->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_migration_title_names'))
            ->assertSee(__('ui.teacher_onboarding_names_multiline_help'))
            ->assertSee(__('ui.teacher_onboarding_alternative_import'))
            ->assertSee('max-width: 640px', false)
            ->assertDontSee('<table', false)
            ->assertDontSee('hifz_category', false);

        $this->post(route('teacher.onboarding.update'), [
            'action' => 'preview',
            'student_names' => "Amina Yusuf\nAmina   Yusuf\n\nYusuf Ali\n",
        ])->assertRedirect(route('teacher.onboarding'));

        $this->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_names_duplicate'))
            ->assertSee('Yusuf Ali')
            ->assertDontSee('<table', false);

        $before = User::query()->count();
        $this->actingAs($teacher)
            ->from(route('teacher.onboarding'))
            ->post(route('teacher.onboarding.update'), [
                'action' => 'confirm',
                'names' => ['Amina Yusuf', 'Amina Yusuf', 'Yusuf Ali'],
            ])->assertRedirect(route('teacher.onboarding'))
            ->assertSessionHasErrors('names');

        $teacher = $teacher->fresh();
        $this->assertSame('in_progress', $teacher->teacher_onboarding['status']);
        $this->assertSame($before, User::query()->count());
        $this->assertSame(0, Organisation::query()->count());
        $this->assertSame(0, StudentImportBatch::query()->count());
        $this->assertSame(0, LearningGroupInvitation::query()->count());
        $this->assertSame(0, ParentInvitation::query()->count());
        $this->assertSame(0, TeacherAssignment::query()->count());
        $this->assertSame(0, LearningPlan::query()->count());
        Mail::assertNothingSent();
    }

    public function test_unknown_size_uses_simple_name_entry(): void
    {
        $teacher = $this->teacherOnMigration(null);

        $this->actingAs($teacher)
            ->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee('id="teacher-onboarding-student-name"', false)
            ->assertDontSee('id="teacher-onboarding-student-names"', false);
    }

    public function test_name_confirm_with_a_classroom_creates_a_practice_student_without_a_real_email(): void
    {
        Mail::fake();
        [$teacher, $group] = $this->managedClassroom('1_10');
        $student = User::factory()->create([
            'name' => 'Amina Yusuf',
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $group->organisation_id,
        ]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $student->id,
            'membership_role' => MembershipRole::Student->value,
            'status' => MembershipStatus::Approved->value,
            'analytics_consent_status' => AnalyticsConsentStatus::Granted->value,
            'analytics_consent_version' => GroupMembership::ANALYTICS_CONSENT_VERSION,
            'analytics_consent_user_id' => $student->id,
        ]);

        $this->actingAs($teacher)->post(route('teacher.onboarding.update'), [
            'action' => 'preview',
            'student_names' => "Amina Yusuf\n",
        ])->assertRedirect(route('teacher.onboarding'));

        $this->actingAs($teacher)
            ->get(route('teacher.onboarding'))
            ->assertSee(__('ui.teacher_onboarding_names_duplicate'));

        $before = User::query()->count();
        $this->actingAs($teacher)
            ->from(route('teacher.onboarding'))
            ->post(route('teacher.onboarding.update'), [
                'action' => 'confirm',
                'names' => ['Yusuf Ali'],
                'hifz_category' => 'sabqi',
            ])->assertRedirect(route('teacher.dashboard'));

        $created = User::query()->where('name', 'Yusuf Ali')->firstOrFail();
        $this->assertSame($before + 1, User::query()->count());
        $this->assertStringEndsWith('@students.beta.mutqin.test', (string) $created->email);
        $this->assertTrue($created->isStudent());
        $this->assertSame(0, LearningGroupInvitation::query()->count());
        $this->assertSame('completed', $teacher->fresh()->teacher_onboarding['status']);
        Mail::assertNothingSent();
    }

    public function test_large_classroom_imports_through_the_existing_roster_and_opens_the_dashboard(): void
    {
        Mail::fake();
        Storage::fake('student_imports');
        [$teacher, $group] = $this->managedClassroom('31_plus');
        $other = LearningGroup::factory()->create();

        $this->actingAs($teacher)
            ->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee(__('ui.teacher_onboarding_migration_title_import'))
            ->assertSee('name="files[]"', false)
            ->assertDontSee('<table', false);

        $this->actingAs($teacher)->post(route('teacher.onboarding.update'), [
            'action' => 'preview',
            'group_id' => $other->id,
            'pasted_text' => "email,name\nnew.student@example.test,New Student\n",
        ])->assertRedirect(route('teacher.onboarding'));

        $batch = StudentImportBatch::query()->firstOrFail();
        $this->assertSame($group->id, $batch->learning_group_id);
        $this->assertSame((int) $teacher->organisation_id, (int) $batch->organisation_id);

        $this->actingAs($teacher)
            ->get(route('teacher.onboarding'))
            ->assertOk()
            ->assertSee('new.student@example.test')
            ->assertDontSee('parent_email', false);

        $this->actingAs($teacher)->post(route('teacher.onboarding.update'), [
            'action' => 'confirm',
            'rows' => [
                StudentImportRow::query()->where('student_import_batch_id', $batch->id)->value('id') => [
                    'name' => 'New Student',
                    'email' => 'new.student@example.test',
                    'hifz_category' => 'sabqi',
                    'parent_email' => 'parent@example.test',
                ],
            ],
        ])->assertRedirect(route('teacher.dashboard'));

        $student = User::query()->where('email', 'new.student@example.test')->firstOrFail();
        $this->assertSame('completed', $teacher->fresh()->teacher_onboarding['status']);
        $this->assertSame('import', $teacher->fresh()->teacher_onboarding['preferences']['migration_method']);
        $this->assertDatabaseHas('group_memberships', [
            'learning_group_id' => $group->id,
            'user_id' => $student->id,
            'status' => MembershipStatus::Approved->value,
        ]);
        $this->assertSame(0, TeacherAssignment::query()->count());
        $this->assertSame(0, LearningPlan::query()->count());
        $this->assertSame(0, LearningGroupInvitation::query()->count());
        $this->assertSame(0, ParentInvitation::query()->count());
        Mail::assertNothingSent();

        $this->actingAs($teacher->fresh())->post(route('teacher.onboarding.update'), [
            'action' => 'confirm',
            'pasted_text' => "email,name\nanother.student@example.test,Another Student\n",
        ])->assertRedirect(route('teacher.dashboard'));

        $this->assertSame(0, User::query()->where('email', 'another.student@example.test')->count());
    }

    public function test_import_duplicate_and_failure_stay_on_the_screen_without_a_second_account(): void
    {
        Mail::fake();
        Storage::fake('student_imports');
        [$teacher, $group] = $this->managedClassroom('11_30');
        $foreignOrg = Organisation::factory()->create();
        $foreign = User::factory()->create([
            'email' => 'foreign@example.test',
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $foreignOrg->id,
        ]);

        $this->actingAs($teacher)->from(route('teacher.onboarding'))
            ->post(route('teacher.onboarding.update'), [
                'action' => 'preview',
            ])->assertRedirect(route('teacher.onboarding'))
            ->assertSessionHasErrors();

        $this->assertSame(0, StudentImportBatch::query()->count());

        $this->actingAs($teacher)->post(route('teacher.onboarding.update'), [
            'action' => 'preview',
            'pasted_text' => "email,name\nsame@example.test,One\nsame@example.test,Two\n",
        ])->assertRedirect(route('teacher.onboarding'));

        $this->actingAs($teacher)
            ->get(route('teacher.onboarding'))
            ->assertSee(__('ui.teacher_onboarding_import_duplicate'));

        $rows = StudentImportRow::query()->orderBy('id')->get();
        $this->actingAs($teacher)->from(route('teacher.onboarding'))
            ->post(route('teacher.onboarding.update'), [
                'action' => 'confirm',
                'rows' => [
                    $rows[0]->id => ['name' => 'One', 'email' => 'same@example.test'],
                    $rows[1]->id => ['name' => 'Two', 'email' => 'same@example.test'],
                ],
            ])->assertRedirect(route('teacher.onboarding'))
            ->assertSessionHasErrors('import');

        $this->assertSame(0, User::query()->where('email', 'same@example.test')->count());
        $this->assertSame('in_progress', $teacher->fresh()->teacher_onboarding['status']);

        $this->actingAs($teacher)->post(route('teacher.onboarding.update'), [
            'action' => 'clear',
        ]);

        $this->actingAs($teacher)->post(route('teacher.onboarding.update'), [
            'action' => 'preview',
            'pasted_text' => "email,name\nforeign@example.test,Foreign Student\n",
        ]);

        $this->actingAs($teacher)->from(route('teacher.onboarding'))
            ->post(route('teacher.onboarding.update'), [
                'action' => 'confirm',
            ])->assertRedirect(route('teacher.onboarding'))
            ->assertSessionHasErrors('import');

        $this->assertSame($foreignOrg->id, $foreign->fresh()->organisation_id);
        $this->assertSame(0, GroupMembership::query()->where('user_id', $foreign->id)->where('learning_group_id', $group->id)->count());
        $this->assertSame('in_progress', $teacher->fresh()->teacher_onboarding['status']);
        $this->assertSame(0, TeacherAssignment::query()->count());
        $this->assertSame(0, LearningGroupInvitation::query()->count());
        Mail::assertNothingSent();

        $imported = User::query()->where('email', 'foreign@example.test')->count();
        $this->actingAs($teacher)->from(route('teacher.onboarding'))
            ->post(route('teacher.onboarding.update'), [
                'action' => 'confirm',
            ])->assertRedirect(route('teacher.onboarding'))
            ->assertSessionHasErrors('import');
        $this->assertSame($imported, User::query()->where('email', 'foreign@example.test')->count());
    }

    public function test_import_over_the_sync_limit_queues_the_existing_commit_once(): void
    {
        Bus::fake([CommitStudentImportBatchJob::class]);
        Storage::fake('student_imports');
        [$teacher] = $this->managedClassroom('31_plus');

        $lines = ['email,name'];
        for ($i = 1; $i <= 51; $i++) {
            $lines[] = "queued{$i}@example.test,Student {$i}";
        }

        $this->actingAs($teacher)->post(route('teacher.onboarding.update'), [
            'action' => 'preview',
            'pasted_text' => implode("\n", $lines)."\n",
        ])->assertRedirect(route('teacher.onboarding'));

        $this->actingAs($teacher)->post(route('teacher.onboarding.update'), [
            'action' => 'confirm',
        ])->assertRedirect(route('teacher.dashboard'));

        Bus::assertDispatchedTimes(CommitStudentImportBatchJob::class, 1);
        $this->assertSame('completed', $teacher->fresh()->teacher_onboarding['status']);
        $this->assertSame(0, User::query()->where('email', 'queued1@example.test')->count());
        $this->assertSame(0, TeacherAssignment::query()->count());

        $this->actingAs($teacher->fresh())->post(route('teacher.onboarding.update'), [
            'action' => 'confirm',
        ])->assertRedirect(route('teacher.dashboard'));

        Bus::assertDispatchedTimes(CommitStudentImportBatchJob::class, 1);
    }

    public function test_allowlisted_teacher_enters_the_isolated_demo_without_a_tour(): void
    {
        $teacher = $this->teacherOnMigration('none');
        $teacher->forceFill(['email_verified_at' => now()])->save();
        $demoEmail = PlatformDemoCatalog::teachers()[0]['email'];
        $demo = User::factory()->create([
            'name' => 'Hana Yusuf',
            'email' => $demoEmail,
            'account_role' => AccountRole::Teacher->value,
            'email_verified_at' => now(),
            'stripe_customer_id' => PlatformDemoCatalog::markerFor($demoEmail),
        ]);

        config([
            'mutqin.landing_preview_enabled' => true,
            'mutqin.landing_preview_emails' => [strtolower($teacher->email)],
            'mutqin.preview_sandbox.enabled' => true,
            'mutqin.preview_sandbox.public_access_enabled' => false,
        ]);

        $this->actingAs($teacher)->post(route('teacher.onboarding.update'), [
            'action' => 'demo',
        ])->assertRedirect(route('teacher.dashboard'));

        $this->assertAuthenticatedAs($demo);
        $this->assertSame('completed', $teacher->fresh()->teacher_onboarding['status']);
        $this->assertSame('demo', $teacher->fresh()->teacher_onboarding['preferences']['migration_method']);
        $this->assertNull($teacher->fresh()->organisation_id);
        $this->assertSame(0, TeacherAssignment::query()->where('teacher_id', $teacher->id)->count());
        $this->assertSame(0, LearningGroupInvitation::query()->count());
        $responseSession = session();
        $this->assertFalse((bool) $responseSession->get(LandingPreviewDemo::GUIDED_SESSION_KEY));
        $this->assertNull($responseSession->get(LandingPreviewDemo::WALKTHROUGH_ID_SESSION_KEY));
    }

    /**
     * @return array{0: User, 1: LearningGroup}
     */
    private function managedClassroom(string $size): array
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
            'teacher_onboarding' => $this->migrationState($size),
        ]);
        OrganisationMembership::query()->create([
            'user_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $teacher->id,
            'decided_at' => now(),
        ]);
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $teacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        return [$teacher, $group];
    }

    private function teacherOnMigration(?string $size): User
    {
        return User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'teacher_onboarding' => $this->migrationState($size),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function migrationState(?string $size): array
    {
        return [
            'status' => 'in_progress',
            'step' => 'migration',
            'preferences' => [
                'teaching_environment' => 'masjid',
                'classroom_size' => $size,
                'migration_method' => null,
            ],
            'skipped' => [],
            'offered_at' => now()->toIso8601String(),
            'completed_at' => null,
            'dismissed_at' => null,
        ];
    }

    /**
     * @return array<string, string>
     */
    private function registration(string $name, string $email, ?string $role = null): array
    {
        $payload = [
            'name' => $name,
            'email' => $email,
            'password' => 'secret12',
            'password_confirmation' => 'secret12',
        ];

        if ($role !== null) {
            $payload['account_role'] = $role;
        }

        return $payload;
    }

    private function registerTeacher(): User
    {
        $this->post(route('register'), $this->registration('Classroom Teacher', 'classroom-setup@example.com', 'teacher'))
            ->assertRedirect(route('teacher.dashboard'));

        return User::where('email', 'classroom-setup@example.com')->firstOrFail();
    }
}
