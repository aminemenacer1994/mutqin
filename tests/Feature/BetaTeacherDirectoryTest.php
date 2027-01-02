<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Services\TeacherBeta\BetaTeacherDirectory;
use App\Services\TeacherBeta\TeacherActivity;
use App\Support\Demo\TeacherDemoCatalog;
use App\Support\PreviewSandbox;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class BetaTeacherDirectoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        config(['mutqin.teacher_beta.enabled' => false, 'mutqin.admin_emails' => ['admin@example.com']]);
        Queue::fake();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create(['email' => 'admin@example.com']);
    }

    private function teacher(array $attributes = []): User
    {
        return User::factory()->create(['account_role' => AccountRole::Teacher->value, ...$attributes]);
    }

    private function student(LearningGroup $group, array $attributes = [], array $membership = []): User
    {
        $student = User::factory()->create(['account_role' => 'student', 'organisation_id' => $group->organisation_id, ...$attributes]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id, 'user_id' => $student->id, 'membership_role' => 'student',
            'status' => 'approved', 'analytics_consent_status' => 'granted',
            'analytics_consent_version' => GroupMembership::ANALYTICS_CONSENT_VERSION,
            'analytics_consent_user_id' => $student->id, ...$membership,
        ]);

        return $student;
    }

    public function test_page_and_data_require_existing_admin_gate(): void
    {
        $this->get('/admin/beta-teachers')->assertRedirect('/login');
        $this->getJson('/admin/beta-teachers/data')->assertUnauthorized();
        foreach (['teacher', 'student', 'parent', 'individual'] as $role) {
            $this->actingAs(User::factory()->create(['account_role' => $role]));
            $this->get('/admin/beta-teachers')->assertForbidden();
            $this->getJson('/admin/beta-teachers/data')->assertForbidden();
        }
        $this->actingAs($this->admin())->get('/admin/beta-teachers')->assertOk()->assertSee('admin-beta-teachers', false);
        $this->getJson('/admin/beta-teachers/data')->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_registered_fallback_never_invents_invites_and_excludes_demo_deleted_and_non_teacher_accounts(): void
    {
        $teacher = $this->teacher(['name' => 'Real teacher', 'last_login_at' => null]);
        $this->teacher(['stripe_customer_id' => TeacherDemoCatalog::MARKER.'1']);
        $this->teacher()->delete();
        User::factory()->create(['account_role' => 'student']);
        // Duplicate role records cannot multiply an account (the scope uses EXISTS).
        $teacher->accountRoles()->create(['role' => 'teacher', 'granted_at' => now()]);
        $this->actingAs($this->admin());
        $this->getJson('/admin/beta-teachers/data')->assertOk()
            ->assertJsonPath('roster_available', false)->assertJsonPath('metrics.invited', null)
            ->assertJsonPath('metrics.registered', 1)->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $teacher->id)->assertJsonPath('data.0.last_active_at', null)
            ->assertJsonPath('data.0.last_login_at', null)->assertJsonPath('data.0.student_count', 0);
        $this->getJson('/admin/beta-teachers/data?filter=unregistered')->assertJsonCount(0, 'data')->assertJsonPath('metrics.registered', 1);
    }

    public function test_counts_use_shared_consented_groups_and_distinct_published_assignments(): void
    {
        $org = Organisation::factory()->create();
        $teacher = $this->teacher(['organisation_id' => $org->id]);
        $other = $this->teacher(['organisation_id' => $org->id]);
        $group = LearningGroup::factory()->create(['organisation_id' => $org->id]);
        GroupMembership::factory()->create(['learning_group_id' => $group->id, 'user_id' => $teacher->id, 'membership_role' => 'teacher', 'status' => 'approved']);
        $one = $this->student($group);
        $two = $this->student($group);
        $demo = $this->student($group, ['email' => 'sample@students.beta.mutqin.test']);
        $this->student($group, [], ['analytics_consent_status' => 'revoked']);
        $this->student($group, [], ['status' => 'revoked']);
        $this->student($group)->delete();
        $secondGroup = LearningGroup::factory()->create(['organisation_id' => $org->id]);
        GroupMembership::factory()->create(['learning_group_id' => $secondGroup->id, 'user_id' => $teacher->id, 'membership_role' => 'teacher', 'status' => 'approved']);
        GroupMembership::factory()->create(['learning_group_id' => $secondGroup->id, 'user_id' => $one->id, 'membership_role' => 'student', 'status' => 'approved', 'analytics_consent_status' => 'granted', 'analytics_consent_version' => GroupMembership::ANALYTICS_CONSENT_VERSION, 'analytics_consent_user_id' => $one->id]);
        $assignment = TeacherAssignment::factory()->create(['teacher_id' => $teacher->id, 'organisation_id' => $org->id]);
        foreach ([$one, $two] as $student) {
            TeacherAssignmentRecipient::factory()->create(['teacher_assignment_id' => $assignment->id, 'student_id' => $student->id]);
        }
        TeacherAssignment::factory()->create(['teacher_id' => $teacher->id]); // No recipients: not assigned.
        foreach ([['feedback' => 'Mutqin demo sample homework'], [], []] as $index => $attrs) {
            $excluded = TeacherAssignment::factory()->create(['teacher_id' => $teacher->id, ...$attrs]);
            TeacherAssignmentRecipient::factory()->create(['teacher_assignment_id' => $excluded->id, 'student_id' => $index === 1 ? $demo->id : $one->id, 'status' => $index === 2 ? 'cancelled' : 'pending']);
        }
        $this->actingAs($this->admin());
        $result = $this->getJson('/admin/beta-teachers/data')->assertOk()
            ->assertJsonPath('metrics.added_students', 1)->assertJsonPath('metrics.assigned_homework', 1)->json('data');
        $rows = collect($result)->keyBy('id');
        $this->assertSame(2, $rows[$teacher->id]['student_count']);
        $this->assertSame(1, $rows[$teacher->id]['homework_count']);
        $this->assertSame(0, $rows[$other->id]['student_count']);
        $this->assertSame(0, $rows[$other->id]['homework_count']);
        $this->getJson('/admin/beta-teachers/data?filter=homework')->assertJsonCount(1, 'data')->assertJsonPath('metrics.registered', 2);
        $assignment->delete();
        $this->getJson('/admin/beta-teachers/data?filter=no_homework')->assertJsonCount(1, 'data');
    }

    public function test_server_search_sort_pagination_nulls_and_validation(): void
    {
        $old = $this->teacher(['name' => 'Alpha 100%', 'email' => 'alpha@example.com', 'created_at' => now()->subDays(4), 'last_login_at' => now()->subDay(), 'last_active_at' => now()->subDays(4)]);
        $new = $this->teacher(['name' => 'Beta', 'created_at' => now(), 'last_login_at' => null]);
        $tie = $this->teacher(['name' => 'Tie', 'created_at' => $new->created_at, 'last_login_at' => now()->subDays(2), 'last_active_at' => now()->subDay()]);
        $this->actingAs($this->admin());
        $this->getJson('/admin/beta-teachers/data')->assertJsonPath('data.0.id', $new->id)->assertJsonPath('data.1.id', $tie->id);
        $this->getJson('/admin/beta-teachers/data?sort=last_login_at&direction=asc')->assertJsonPath('data.0.id', $tie->id)->assertJsonPath('data.2.id', $new->id);
        $this->getJson('/admin/beta-teachers/data?sort=last_login_at&direction=desc')->assertJsonPath('data.0.id', $old->id)->assertJsonPath('data.2.id', $new->id);
        $this->getJson('/admin/beta-teachers/data?sort=last_active_at&direction=desc')->assertJsonPath('data.0.id', $tie->id)->assertJsonPath('data.2.id', $new->id);
        $this->getJson('/admin/beta-teachers/data?sort=last_active_at&direction=asc')->assertJsonPath('data.0.id', $old->id)->assertJsonPath('data.2.id', $new->id);
        $this->getJson('/admin/beta-teachers/data?sort=registered_at&direction=asc')->assertJsonPath('data.0.id', $old->id);
        $this->getJson('/admin/beta-teachers/data?search=ALPHA')->assertJsonCount(1, 'data')->assertJsonPath('metrics.registered', 3);
        $this->getJson('/admin/beta-teachers/data?search=%25')->assertJsonCount(1, 'data');
        $this->getJson('/admin/beta-teachers/data?search=%27%20OR%201%3D1')->assertJsonCount(0, 'data');
        $this->getJson('/admin/beta-teachers/data?sort=email')->assertUnprocessable();
        $this->getJson('/admin/beta-teachers/data?direction=invalid')->assertUnprocessable();
        $this->getJson('/admin/beta-teachers/data?filter=no_students')->assertJsonCount(3, 'data');
        User::factory()->count(20)->create(['account_role' => 'teacher']);
        $this->getJson('/admin/beta-teachers/data?page=2')->assertJsonCount(3, 'data')->assertJsonPath('meta.total', 23);
    }

    public function test_successful_login_and_persistent_session_activity_are_independent(): void
    {
        $teacher = $this->teacher(['password' => 'StrongPassword123!']);
        $this->post('/login', ['email' => $teacher->email, 'password' => 'wrong'])->assertSessionHasErrors();
        $this->assertNull($teacher->fresh()->last_login_at);
        $this->post('/login', ['email' => $teacher->email, 'password' => 'StrongPassword123!'])->assertRedirect();
        $login = $teacher->fresh()->last_login_at;
        $this->assertNotNull($login);
        $this->assertNull($teacher->fresh()->last_active_at);
        $updated = $teacher->fresh()->updated_at;
        $this->travel(10)->minutes();
        $this->postJson('/teacher/activity', ['event' => 'navigation'])->assertNoContent();
        $active = $teacher->fresh()->last_active_at;
        $this->assertTrue($active->gt($login));
        $this->assertTrue($teacher->fresh()->last_login_at->eq($login));
        $this->assertTrue($teacher->fresh()->updated_at->eq($updated));
        $this->travel(4)->minutes();
        $this->postJson('/teacher/activity', ['event' => 'interaction'])->assertNoContent();
        $this->assertTrue($teacher->fresh()->last_active_at->eq($active));
        $this->travel(1)->minutes();
        $this->postJson('/teacher/activity', ['event' => 'interaction'])->assertNoContent();
        $this->assertTrue($teacher->fresh()->last_active_at->gt($active));
        $this->assertArrayNotHasKey('last_active_at', $teacher->fresh()->toArray());
    }

    public function test_password_reset_login_records_successful_authentication(): void
    {
        $teacher = $this->teacher();
        $token = Password::broker()->createToken($teacher);
        $this->post('/password/reset', ['email' => $teacher->email, 'token' => $token, 'password' => 'NewStrongPassword123!', 'password_confirmation' => 'NewStrongPassword123!'])->assertSessionHasNoErrors();
        $this->assertNotNull($teacher->fresh()->last_login_at);
        $this->assertNull($teacher->fresh()->last_active_at);
    }

    public function test_activity_denies_other_roles_admin_preview_and_client_identity(): void
    {
        $this->postJson('/teacher/activity', ['event' => 'navigation'])->assertUnauthorized();
        foreach (['student', 'parent', 'individual'] as $role) {
            $this->actingAs(User::factory()->create(['account_role' => $role]))->postJson('/teacher/activity', ['event' => 'navigation'])->assertForbidden();
        }
        $admin = $this->admin();
        $admin->forceFill(['account_role' => 'teacher'])->save();
        $this->actingAs($admin)->postJson('/teacher/activity', ['event' => 'navigation'])->assertForbidden();
        $teacher = $this->teacher();
        $this->actingAs($teacher)->postJson('/teacher/activity', ['event' => 'navigation', 'teacher_id' => $admin->id])->assertUnprocessable();
        $this->postJson('/teacher/activity', ['event' => 'interaction', 'timestamp' => '2030-01-01'])->assertUnprocessable();
        $this->postJson('/teacher/activity', ['event' => 'heartbeat'])->assertUnprocessable();
        $this->withSession([PreviewSandbox::OWNER_USER_ID_KEY => $admin->id])->postJson('/teacher/activity', ['event' => 'navigation'])->assertForbidden();
        $this->flushSession();
        $this->withSession(['impersonated_by' => $admin->id])->postJson('/teacher/activity', ['event' => 'navigation'])->assertForbidden();
        $this->assertNull($teacher->fresh()->last_active_at);
    }

    public function test_background_reads_dashboard_and_tracking_failures_do_not_change_activity(): void
    {
        $teacher = $this->teacher();
        $this->actingAs($teacher)->getJson('/api/teacher/overview');
        $this->get('/teacher/activity')->assertNotFound();
        $this->assertNull($teacher->fresh()->last_active_at);
        $this->actingAs($this->admin())->getJson('/admin/beta-teachers/data')->assertOk();
        $this->assertNull($teacher->fresh()->last_active_at);
        DB::shouldReceive('table')->with('users')->andThrow(new \RuntimeException('tracking unavailable'));
        $this->actingAs($teacher)->postJson('/teacher/activity', ['event' => 'interaction'])->assertNoContent();
        $teacher->touchLastLogin(); // Best effort also protects successful login flows.
    }

    public function test_stale_instances_cannot_overwrite_newer_activity_and_only_one_update_statement_is_used(): void
    {
        $teacher = $this->teacher();
        $stale = $teacher->fresh();
        $activity = app(TeacherActivity::class);
        $activity->record($teacher);
        $at = $teacher->fresh()->last_active_at;
        DB::enableQueryLog();
        $this->travel(1)->minutes();
        $activity->record($stale);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $this->assertCount(1, $queries);
        $this->assertStringContainsString('update "users"', $queries[0]['query']);
        $this->assertStringContainsString('"last_active_at" <=', $queries[0]['query']);
        $this->assertTrue($teacher->fresh()->last_active_at->eq($at));
        $this->travel(-10)->minutes();
        $activity->record($stale);
        $this->assertTrue($teacher->fresh()->last_active_at->eq($at));
    }

    public function test_activity_requires_csrf_and_is_rate_limited(): void
    {
        $teacher = $this->teacher();
        $this->app->bind(ValidateCsrfToken::class, function ($app) {
            return new class($app, $app['encrypter']) extends ValidateCsrfToken
            {
                protected function runningUnitTests()
                {
                    return false;
                }
            };
        });
        $this->actingAs($teacher)->postJson('/teacher/activity', ['event' => 'navigation'])->assertStatus(419);
        $this->withSession(['_token' => 'activity-csrf']);
        for ($i = 0; $i < 12; $i++) {
            $this->postJson('/teacher/activity', ['event' => 'navigation'], ['X-CSRF-TOKEN' => 'activity-csrf'])->assertNoContent();
        }
        $this->postJson('/teacher/activity', ['event' => 'navigation'], ['X-CSRF-TOKEN' => 'activity-csrf'])->assertStatus(429);
    }

    public function test_directory_queries_do_not_grow_per_teacher(): void
    {
        $this->teacher();
        DB::enableQueryLog();
        app(BetaTeacherDirectory::class)->listing([]);
        $single = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(3, $single);
        User::factory()->count(25)->create(['account_role' => 'teacher']);
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(BetaTeacherDirectory::class)->listing([]);
        $this->assertCount($single, DB::getQueryLog());
        DB::disableQueryLog();
    }
}
