<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\LearningPlanItem;
use App\Models\MemorisationProgress;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Support\TeacherDashboardGuidance;
use App\Support\TeacherOnboarding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeacherDashboardGuidanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_step_follows_real_classroom_signals_and_hides_when_established(): void
    {
        $this->assertSame('add_student', TeacherDashboardGuidance::step([
            'student_count' => 0,
            'environment' => 'masjid',
            'classroom_size' => '31_plus',
        ])['step']);

        $this->assertSame('setup_student', TeacherDashboardGuidance::step([
            'student_count' => 2,
            'has_lesson' => false,
            'connected_count' => 0,
            'unconnected_count' => 2,
        ])['step']);

        $this->assertSame('invite_students', TeacherDashboardGuidance::step([
            'student_count' => 2,
            'has_lesson' => true,
            'connected_count' => 0,
            'unconnected_count' => 2,
        ])['step']);

        $this->assertSame('review_recitation', TeacherDashboardGuidance::step([
            'student_count' => 1,
            'has_lesson' => true,
            'connected_count' => 1,
            'pending_reviews' => 1,
            'reviewed_count' => 0,
            'review_student_id' => 9,
        ])['step']);

        $this->assertNull(TeacherDashboardGuidance::step([
            'student_count' => 4,
            'has_lesson' => true,
            'connected_count' => 3,
            'unconnected_count' => 1,
            'pending_reviews' => 2,
            'reviewed_count' => 1,
        ]));

        $this->assertNull(TeacherDashboardGuidance::step([
            'student_count' => 0,
            'dismissed' => true,
        ]));
    }

    public function test_empty_classroom_uses_environment_and_size_without_a_shared_lesson(): void
    {
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'teacher_onboarding' => [
                'status' => 'completed',
                'step' => 'migration',
                'preferences' => [
                    'teaching_environment' => 'masjid',
                    'classroom_size' => '31_plus',
                    'migration_method' => 'dashboard',
                    'lesson_focus' => 'memorisation',
                ],
                'skipped' => [],
                'offered_at' => now()->toIso8601String(),
                'completed_at' => now()->toIso8601String(),
                'dismissed_at' => null,
            ],
        ]);

        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('guidance.step', 'add_student')
            ->assertJsonPath('guidance.environment', 'masjid')
            ->assertJsonPath('guidance.classroom_size', '31_plus')
            ->assertJsonPath('guidance.student_id', null)
            ->assertJsonMissing(['lesson_focus' => 'memorisation']);

        $this->assertSame(0, TeacherAssignment::query()->count());
        $this->assertSame(0, LearningPlan::query()->count());

        $plain = User::factory()->create(['account_role' => AccountRole::Teacher->value]);
        TeacherDashboardGuidance::dismiss($plain);
        TeacherOnboarding::offer($plain->fresh());
        $state = $plain->fresh()->teacher_onboarding;
        $this->assertSame('pending', $state['status']);
        $this->assertNotNull($state['guidance_dismissed_at']);
    }

    public function test_dashboard_guidance_updates_with_records_and_stays_dismissed(): void
    {
        [$teacher, $student] = $this->classroom('Yusuf Ali');
        $student->forceFill(['password_set_at' => null, 'last_login_at' => null])->save();

        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('guidance.step', 'setup_student')
            ->assertJsonPath('guidance.student_id', $student->id);

        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'nazra',
            'hifz_category' => 'sabqi',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 4,
            'due_at' => today()->addDays(3)->toDateString(),
            'lesson_focus' => 'memorisation',
        ])->assertCreated();

        $stored = TeacherAssignment::query()->where('teacher_id', $teacher->id)->firstOrFail();
        $this->assertSame('nazra', $stored->activity);
        $this->assertSame('sabqi', $stored->hifz_category);

        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('guidance.step', 'invite_students')
            ->assertJsonPath('guidance.student_id', $student->id);

        $student->forceFill(['password_set_at' => now(), 'last_login_at' => now()])->save();
        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('guidance', null);

        $recipient = TeacherAssignmentRecipient::query()->where('student_id', $student->id)->firstOrFail();
        $recipient->forceFill([
            'status' => AssignmentStatus::AwaitingConfirmation,
            'student_completed_at' => now(),
        ])->save();
        cache()->flush();

        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('guidance.step', 'review_recitation')
            ->assertJsonPath('guidance.student_id', $student->id);

        $this->actingAs($teacher)->postJson(route('api.teacher.guidance.dismiss'))
            ->assertOk()
            ->assertJsonPath('guidance', null);

        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('guidance', null);

        TeacherOnboarding::offer($teacher->fresh());
        $this->assertNotNull($teacher->fresh()->teacher_onboarding['guidance_dismissed_at']);
        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('guidance', null);
    }

    public function test_lesson_context_stays_with_each_student_and_ignores_classroom_lesson_focus(): void
    {
        [$teacher, $hifzStudent, $revisionStudent] = $this->classroom('Amina Yusuf', 'Bilal Karim', [
            'lesson_focus' => 'memorisation',
            'teaching_focus' => 'both',
        ]);

        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'hifz',
            'hifz_category' => 'sabqi',
            'student_id' => $hifzStudent->id,
            'surah_number' => 2,
            'ayah_start' => 1,
            'ayah_end' => 5,
            'due_at' => today()->addDays(3)->toDateString(),
        ])->assertCreated();

        MemorisationProgress::query()->create([
            'user_id' => $hifzStudent->id,
            'surah_number' => 36,
            'ayah_number' => 1,
            'status' => 'memorised',
        ]);

        $plan = new LearningPlan;
        $plan->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $revisionStudent->id,
            'organisation_id' => $teacher->organisation_id,
            'title' => 'Bilal revision',
            'cadence' => 'weekly',
            'status' => 'active',
            'starts_on' => today()->toDateString(),
        ])->save();
        $item = new LearningPlanItem;
        $item->forceFill([
            'learning_plan_id' => $plan->id,
            'sort_order' => 1,
            'origin' => 'assigned',
            'item_status' => 'planned',
            'kind' => 'practice',
            'activity' => 'revision',
            'hifz_category' => 'manzil',
            'surah_number' => 67,
            'ayah_start' => 1,
            'ayah_end' => 4,
        ])->save();

        $rows = collect($this->actingAs($teacher)->getJson(route('api.teacher.students'))
            ->assertOk()
            ->assertJsonMissing(['lesson_focus' => 'memorisation'])
            ->json('data'))->keyBy('id');

        $hifz = $rows[$hifzStudent->id]['lesson_context'];
        $revision = $rows[$revisionStudent->id]['lesson_context'];
        $this->assertSame('hifz', $hifz['task_type']);
        $this->assertSame('sabqi', $hifz['hifz_category']);
        $this->assertSame(36, $hifz['surah_number']);
        $this->assertSame(2, $hifz['ayah_start']);
        $this->assertSame('revision', $revision['task_type']);
        $this->assertSame('manzil', $revision['hifz_category']);
        $this->assertSame(67, $revision['surah_number']);
        $this->assertSame(1, $revision['ayah_start']);
        $this->assertNotSame($hifz['hifz_category'], $revision['hifz_category']);

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'revision',
            'hifz_category' => 'manzil',
            'student_id' => $revisionStudent->id,
            'surah_number' => 67,
            'ayah_start' => 1,
            'ayah_end' => 4,
            'due_at' => today()->addDays(2)->toDateString(),
            'lesson_focus' => 'memorisation',
            'teaching_focus' => 'both',
        ])->assertCreated()->json();

        $assignment = TeacherAssignment::query()->findOrFail($created['assignment']['id']);
        $this->assertSame('revision', $assignment->activity);
        $this->assertSame('manzil', $assignment->hifz_category);
        $this->assertSame(67, (int) $assignment->surah_number);
        $this->assertSame(1, TeacherAssignmentRecipient::query()->where('teacher_assignment_id', $assignment->id)->count());
    }

    /**
     * @param  array<string, string>  $extraPreferences
     * @return array{0: User, 1: User, 2?: User}
     */
    private function classroom(string $firstName, ?string $secondName = null, array $extraPreferences = []): array
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
            'teacher_onboarding' => [
                'status' => 'completed',
                'step' => 'migration',
                'preferences' => array_merge([
                    'teaching_environment' => 'academy',
                    'classroom_size' => '1_10',
                    'migration_method' => 'dashboard',
                ], $extraPreferences),
                'skipped' => [],
                'offered_at' => now()->toIso8601String(),
                'completed_at' => now()->toIso8601String(),
                'dismissed_at' => null,
            ],
        ]);
        OrganisationMembership::query()->create([
            'user_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $teacher->id,
            'decided_at' => now(),
            'is_institution_admin' => true,
        ]);
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $teacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        $students = [];
        foreach (array_filter([$firstName, $secondName]) as $name) {
            $student = User::factory()->create([
                'name' => $name,
                'account_role' => AccountRole::Student->value,
                'organisation_id' => $organisation->id,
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
            $students[] = $student;
        }

        return [$teacher, ...$students];
    }
}
