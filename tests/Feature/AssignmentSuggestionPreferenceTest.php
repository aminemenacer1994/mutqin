<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\AiReciteAttempt;
use App\Models\AssignmentSuggestion;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\LearningPlanItem;
use App\Models\Organisation;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherRecitationAssessment;
use App\Models\User;
use App\Services\Teacher\AssignmentSuggestions\AssignmentSuggestionService;
use App\Support\AssignmentSuggestionPreferenceKeys;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AssignmentSuggestionPreferenceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        config(['mutqin.assignment_suggestions_enabled' => true]);
    }

    public function test_student_override_beats_teacher_default_for_repetitions(): void
    {
        [$teacher, $student] = $this->pair();
        $teacher->forceFill([
            'teacher_suggestion_defaults' => [
                AssignmentSuggestionPreferenceKeys::MEMORISATION_REPETITIONS => 3,
            ],
        ])->save();

        $this->actingAs($teacher)
            ->patchJson(route('api.teacher.students.assignment-suggestion-preferences.update', $student), [
                AssignmentSuggestionPreferenceKeys::MEMORISATION_REPETITIONS => 7,
                AssignmentSuggestionPreferenceKeys::ADAPT_TO_PERFORMANCE => false,
            ])
            ->assertOk()
            ->assertJsonPath('overrides.memorisation_repetitions', 7)
            ->assertJsonPath('effective.memorisation_repetitions', 7);

        $recipient = $this->approved($teacher, $student);
        $this->assessment($teacher, $student, $recipient);

        $row = app(AssignmentSuggestionService::class)->recordAfterApproval($teacher, $recipient);
        $this->assertNotNull($row);
        $this->assertSame(7, (int) $row->repetition_target);
    }

    public function test_completed_assignment_repetitions_beat_student_preferences(): void
    {
        [$teacher, $student] = $this->pair();
        $this->actingAs($teacher)
            ->patchJson(route('api.teacher.students.assignment-suggestion-preferences.update', $student), [
                AssignmentSuggestionPreferenceKeys::MEMORISATION_REPETITIONS => 8,
            ]);

        $recipient = $this->approved($teacher, $student, ['repetition_target' => 5]);
        $this->assessment($teacher, $student, $recipient);

        $row = app(AssignmentSuggestionService::class)->recordAfterApproval($teacher, $recipient);
        $this->assertNotNull($row);
        $this->assertSame(5, (int) $row->repetition_target);
    }

    public function test_student_preferences_do_not_leak_across_students(): void
    {
        [$teacher, $studentA, $studentB] = $this->trio();
        $this->actingAs($teacher)
            ->patchJson(route('api.teacher.students.assignment-suggestion-preferences.update', $studentA), [
                AssignmentSuggestionPreferenceKeys::ENABLED => false,
            ])
            ->assertOk();

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.assignment-suggestion-preferences.show', $studentB))
            ->assertOk()
            ->assertJsonPath('overrides', [])
            ->assertJsonPath('effective.enabled', true);

        $recipient = $this->approved($teacher, $studentB);
        $this->assessment($teacher, $studentB, $recipient);

        $this->assertNotNull(app(AssignmentSuggestionService::class)->recordAfterApproval($teacher, $recipient));
        $this->assertSame(0, AssignmentSuggestion::query()->where('student_id', $studentA->id)->count());
    }

    public function test_disabled_student_override_suppresses_suggestions(): void
    {
        [$teacher, $student] = $this->pair();
        $this->actingAs($teacher)
            ->patchJson(route('api.teacher.students.assignment-suggestion-preferences.update', $student), [
                AssignmentSuggestionPreferenceKeys::ENABLED => false,
            ]);

        $recipient = $this->approved($teacher, $student);
        $this->assessment($teacher, $student, $recipient);

        $this->assertNull(app(AssignmentSuggestionService::class)->recordAfterApproval($teacher, $recipient));

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.assignment-suggestions', $student))
            ->assertOk()
            ->assertJsonPath('enabled', false)
            ->assertJsonPath('suggestions', []);
    }

    public function test_teacher_default_disable_applies_to_all_students(): void
    {
        [$teacher, $student] = $this->pair();
        $this->actingAs($teacher)
            ->patchJson(route('api.teacher.assignment-suggestion-defaults.update'), [
                AssignmentSuggestionPreferenceKeys::ENABLED => false,
            ])
            ->assertOk();

        $recipient = $this->approved($teacher, $student);
        $this->assessment($teacher, $student, $recipient);

        $this->assertNull(app(AssignmentSuggestionService::class)->recordAfterApproval($teacher, $recipient));
    }

    public function test_quran_path_preference_skips_learning_plan_next_item(): void
    {
        [$teacher, $student] = $this->pair();
        $plan = new LearningPlan;
        $plan->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'organisation_id' => $teacher->organisation_id,
            'title' => 'Plan',
            'status' => 'active',
            'starts_on' => now()->toDateString(),
        ])->save();
        $item = new LearningPlanItem;
        $item->forceFill([
            'learning_plan_id' => $plan->id,
            'sort_order' => 1,
            'origin' => 'assigned',
            'item_status' => 'planned',
            'kind' => 'practice',
            'activity' => 'hifz',
            'hifz_category' => 'sabaq',
            'surah_number' => 36,
            'ayah_start' => 1,
            'ayah_end' => 3,
        ])->save();

        $this->actingAs($teacher)
            ->patchJson(route('api.teacher.students.assignment-suggestion-preferences.update', $student), [
                AssignmentSuggestionPreferenceKeys::SURAH_PROGRESSION => 'quran_path',
            ]);

        $recipient = $this->approved($teacher, $student, [
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
        ]);
        $this->assessment($teacher, $student, $recipient);

        $row = app(AssignmentSuggestionService::class)->recordAfterApproval($teacher, $recipient);
        $this->assertNotNull($row);
        $this->assertNotSame(36, (int) $row->surah_number);
        $this->assertSame(1, (int) $row->surah_number);
        $this->assertSame(4, (int) $row->ayah_start);
    }

    /**
     * @param  array<string, mixed>  $assignment
     */
    private function approved(User $teacher, User $student, array $assignment = []): TeacherAssignmentRecipient
    {
        $row = TeacherAssignment::factory()->create(array_merge([
            'teacher_id' => $teacher->id,
            'organisation_id' => $teacher->organisation_id,
            'kind' => AssignmentKind::Practice->value,
            'activity' => 'hifz',
            'hifz_category' => 'sabaq',
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
            'repetition_target' => null,
        ], $assignment));

        return TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $row->id,
            'student_id' => $student->id,
            'status' => AssignmentStatus::Completed->value,
            'student_completed_at' => now(),
            'completed_at' => now(),
        ]);
    }

    private function assessment(User $teacher, User $student, TeacherAssignmentRecipient $recipient): void
    {
        $attempt = new AiReciteAttempt;
        $attempt->forceFill([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipient->id,
            'attempt_number' => 1,
            'accuracy_percent' => 92,
            'band' => 'strong',
        ])->save();

        $row = new TeacherRecitationAssessment;
        $row->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'ai_recite_attempt_id' => $attempt->id,
            'tajweed_score' => 5,
            'observations' => [
                'memorisation' => ['rating' => 'strong', 'note' => null],
                'tajweed' => ['rating' => 'strong', 'note' => null],
                'pronunciation' => ['rating' => 'sound', 'note' => null],
                'fluency' => ['rating' => 'sound', 'note' => null],
            ],
        ])->save();
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function pair(): array
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
        ]);
        $student = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $organisation->id,
        ]);
        $this->link($teacher, $student, $organisation);

        return [$teacher, $student];
    }

    /**
     * @return array{0: User, 1: User, 2: User}
     */
    private function trio(): array
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
        ]);
        $studentA = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $organisation->id,
        ]);
        $studentB = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $organisation->id,
        ]);
        $this->link($teacher, $studentA, $organisation);
        $this->link($teacher, $studentB, $organisation);

        return [$teacher, $studentA, $studentB];
    }

    private function link(User $teacher, User $student, Organisation $organisation): void
    {
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $teacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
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
    }
}