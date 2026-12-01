<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AssignmentStatus;
use App\Models\Organisation;
use App\Models\ParentStudentLink;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Models\UserSession;
use App\Models\WidgetDevice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WidgetApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['widgets.enabled' => true]);
    }

    public function test_widget_routes_are_hidden_when_feature_disabled(): void
    {
        config(['widgets.enabled' => false]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson(route('api.v1.widgets.snapshot'))
            ->assertNotFound();
    }

    public function test_enrollment_issues_widget_scoped_token_and_lists_devices(): void
    {
        $user = User::factory()->create();
        $deviceUuid = (string) Str::uuid();

        $response = $this->actingAs($user)->postJson(route('api.v1.widgets.devices.store'), [
            'device_uuid' => $deviceUuid,
            'platform' => 'ios',
            'label' => 'Home screen',
        ]);

        $response->assertCreated()
            ->assertJsonPath('device.device_uuid', $deviceUuid)
            ->assertJsonPath('abilities.0', 'widget:read');

        $plain = (string) $response->json('plain_text_token');
        $this->assertNotSame('', $plain);

        $this->actingAs($user)
            ->getJson(route('api.v1.widgets.devices.index'))
            ->assertOk()
            ->assertJsonPath('devices.0.device_uuid', $deviceUuid);

        $this->flushSession();
        $this->withToken($plain)
            ->getJson(route('api.v1.widgets.snapshot'))
            ->assertOk()
            ->assertJsonPath('api_version', '1')
            ->assertJsonStructure([
                'snapshot_id',
                'generated_at',
                'ttl_seconds',
                'sync',
                'offline',
                'widgets' => [
                    'continue_learning',
                    'todays_learning',
                    'smart_revision',
                    'student_shortcuts',
                    'last_memorisation_session',
                    'last_played_recitation',
                ],
            ])
            ->assertJsonPath('offline.ai_recite_requires_network', true)
            ->assertJsonPath('offline.tajweed_detection_available', false)
            ->assertJsonPath('offline.offline_ai_assessment_simulated', false);
    }

    public function test_widget_token_cannot_enroll_additional_devices(): void
    {
        $user = User::factory()->create();
        $deviceUuid = (string) Str::uuid();

        $issued = $this->actingAs($user)->postJson(route('api.v1.widgets.devices.store'), [
            'device_uuid' => $deviceUuid,
            'platform' => 'android',
        ]);

        $plain = (string) $issued->json('plain_text_token');

        $this->flushSession();
        $this->withToken($plain)->postJson(route('api.v1.widgets.devices.store'), [
            'device_uuid' => (string) Str::uuid(),
            'platform' => 'android',
        ])->assertForbidden();
    }

    public function test_revoke_device_invalidates_token(): void
    {
        $user = User::factory()->create();
        $deviceUuid = (string) Str::uuid();

        $issued = $this->actingAs($user)->postJson(route('api.v1.widgets.devices.store'), [
            'device_uuid' => $deviceUuid,
            'platform' => 'macos',
        ]);

        $plain = (string) $issued->json('plain_text_token');

        $this->actingAs($user)
            ->deleteJson(route('api.v1.widgets.devices.destroy', ['deviceUuid' => $deviceUuid]))
            ->assertOk()
            ->assertJsonPath('revoked', true);

        $this->assertNotNull(WidgetDevice::query()->where('device_uuid', $deviceUuid)->value('revoked_at'));
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->flushSession();
        $this->withToken($plain)
            ->getJson(route('api.v1.widgets.snapshot'))
            ->assertForbidden();
    }

    public function test_snapshot_includes_privacy_safe_teacher_overview_when_enabled(): void
    {
        $this->enableTeacherFeatures();

        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
        ]);

        Sanctum::actingAs($teacher, ['widget:read']);

        $this->getJson(route('api.v1.widgets.snapshot'))
            ->assertOk()
            ->assertJsonPath('widgets.teacher_daily_overview.authorised_students', 0)
            ->assertJsonMissing(['student_name'])
            ->assertJsonMissing(['children']);
    }

    public function test_teacher_action_widgets_expose_actionable_fields(): void
    {
        $this->enableTeacherFeatures();

        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
        ]);

        Sanctum::actingAs($teacher, ['widget:read']);

        $this->getJson(route('api.v1.widgets.snapshot', [
            'widgets' => 'teacher_todays_teaching,teacher_attendance,teacher_students_needing_attention',
        ]))
            ->assertOk()
            ->assertJsonStructure([
                'generated_at',
                'widgets' => [
                    'teacher_todays_teaching' => [
                        'pending_recitation_reviews',
                        'overdue_assignments',
                        'unread_messages',
                        'is_empty',
                        'empty_state',
                        'last_updated_at',
                        'deep_link',
                        'classes',
                        'links',
                    ],
                    'teacher_attendance' => [
                        'attendance_date',
                        'roster_total',
                        'unmarked_total',
                        'unregistered_students',
                        'complete',
                        'last_updated_at',
                        'deep_link',
                        'classes',
                    ],
                    'teacher_students_needing_attention' => [
                        'total',
                        'students',
                        'is_empty',
                        'empty_state',
                        'last_updated_at',
                        'deep_link',
                        'classes',
                    ],
                ],
            ])
            ->assertJsonPath('widgets.teacher_todays_teaching.is_empty', true)
            ->assertJsonPath('widgets.teacher_todays_teaching.empty_state', 'all_clear')
            ->assertJsonPath('widgets.teacher_students_needing_attention.is_empty', true);
    }

    public function test_parent_widgets_are_privacy_safe_and_expose_actionable_counts(): void
    {
        $this->enableParentFeatures();

        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
            'name' => 'Teacher Hana',
        ]);
        $parent = User::factory()->create([
            'account_role' => AccountRole::Parent->value,
            'name' => 'Guardian Sara',
        ]);
        $child = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'name' => 'Child Adam',
        ]);

        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $child->id,
        ]);

        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'activity' => 'nazra',
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 4,
            'due_at' => now()->subDay(),
            'feedback' => 'Sensitive feedback must not leak.',
        ]);
        TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $child->id,
            'status' => AssignmentStatus::Pending->value,
        ]);

        Sanctum::actingAs($parent, ['widget:read']);

        $this->getJson(route('api.v1.widgets.snapshot', [
            'widgets' => 'parent_children_overview,parent_todays_homework,parent_teacher_updates',
        ]))
            ->assertOk()
            ->assertJsonStructure([
                'widgets' => [
                    'parent_children_overview' => [
                        'scope',
                        'linked_children',
                        'weekly_assignments_completed',
                        'weekly_assignments_due',
                        'progress_completions' => [
                            'teacher_checked',
                            'app_assisted',
                            'student_reported',
                        ],
                        'deep_link',
                        'last_updated_at',
                    ],
                    'parent_todays_homework' => [
                        'due_today_count',
                        'overdue_count',
                        'items',
                        'deep_link',
                    ],
                    'parent_teacher_updates' => [
                        'unread_total',
                        'attendance_alert_count',
                        'deep_link',
                    ],
                ],
            ])
            ->assertJsonPath('widgets.parent_children_overview.linked_children', 1)
            ->assertJsonPath('widgets.parent_todays_homework.overdue_count', 1)
            ->assertJsonMissing([
                'child_name',
                'teacher_name',
                'excerpt',
                'audio',
                'Guardian Sara',
                'Child Adam',
                'Teacher Hana',
                'Sensitive feedback must not leak.',
            ]);
    }

    public function test_last_memorisation_session_widget_reflects_latest_activity(): void
    {
        $user = User::factory()->create();

        UserSession::query()->create([
            'user_id' => $user->id,
            'surah_number' => 1,
            'ayah_number' => 3,
            'status' => 'completed',
            'is_onboarding_example' => false,
            'last_activity_at' => now()->subHour(),
            'memorisation_mode' => 'memorise',
            'metadata' => ['config' => ['goal' => 'memorise', 'rangeEnd' => 7]],
        ]);

        $this->actingAs($user)
            ->getJson(route('api.v1.widgets.snapshot'))
            ->assertOk()
            ->assertJsonPath('widgets.last_memorisation_session.has_session', true)
            ->assertJsonPath('widgets.last_memorisation_session.surah_number', 1)
            ->assertJsonPath('widgets.last_memorisation_session.ayah_number', 3)
            ->assertJsonPath('widgets.continue_learning.has_session', true)
            ->assertJsonPath('widgets.continue_learning.surah_number', 1)
            ->assertJsonPath('widgets.continue_learning.ayah_number', 3)
            ->assertJsonPath('widgets.continue_learning.learning_mode', 'memorise')
            ->assertJsonPath('widgets.continue_learning.page_number', 1);
    }

    public function test_student_shortcuts_default_to_mushaf_hide_recite_listen(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->getJson(route('api.v1.widgets.snapshot', ['widgets' => 'student_shortcuts']))
            ->assertOk()
            ->assertJsonPath('widgets.student_shortcuts.shortcut_ids', ['mushaf', 'hide', 'recite', 'listen'])
            ->assertJsonCount(4, 'widgets.student_shortcuts.shortcuts');
    }
}