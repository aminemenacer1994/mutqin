<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\LearningPlanItemStatus;
use App\Enums\LearningPlanStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\AiReciteAttempt;
use App\Models\AssignmentSuggestion;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\LearningPlanItem;
use App\Models\MemorisationWeakSpot;
use App\Models\Organisation;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherRecitationAssessment;
use App\Models\User;
use App\Services\Teacher\AssignmentSuggestions\AssignmentSuggestionEngine;
use App\Services\Teacher\AssignmentSuggestions\AssignmentSuggestionService;
use App\Services\Teacher\TeacherAssignmentService;
use App\Support\QuranMetadata;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AssignmentSuggestionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        config(['mutqin.assignment_suggestions_enabled' => true]);
    }

    public function test_a_reviewed_full_surah_suggests_the_path_surah_without_creating_homework(): void
    {
        [$teacher, $student] = $this->pair();
        $recipient = $this->approved($teacher, $student, [
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'activity' => 'revision',
            'hifz_category' => 'manzil',
        ]);
        $this->assessment($teacher, $student, $recipient, 'strong', 5, 94);

        $before = TeacherAssignment::query()->count();
        $service = app(AssignmentSuggestionService::class);
        $first = $service->recordAfterApproval($teacher, $recipient);
        $second = $service->recordAfterApproval($teacher, $recipient);

        $this->assertNotNull($first);
        $this->assertSame($first->id, $second?->id);
        $this->assertSame(1, AssignmentSuggestion::query()->count());
        $this->assertSame($before, TeacherAssignment::query()->count());
        $this->assertSame(114, (int) $first->surah_number);
        $this->assertSame(1, (int) $first->ayah_start);
        $this->assertLessThanOrEqual(QuranMetadata::ayahCount(114), (int) $first->ayah_end);
        $this->assertNotSame(2, (int) $first->surah_number);
        $this->assertFalse($first->evidence['creates_assignment']);
    }

    public function test_incomplete_assessment_and_an_open_duplicate_store_nothing(): void
    {
        [$teacher, $student] = $this->pair();
        $incomplete = $this->approved($teacher, $student, [
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
        ]);

        $this->assertNull(app(AssignmentSuggestionService::class)->recordAfterApproval($teacher, $incomplete));
        $this->assertSame(0, AssignmentSuggestion::query()->count());

        $recipient = $this->approved($teacher, $student, [
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
        ]);
        $this->assessment($teacher, $student, $recipient, 'strong', 5, 90);
        $open = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $teacher->organisation_id,
            'kind' => AssignmentKind::Practice->value,
            'activity' => 'hifz',
            'hifz_category' => 'sabaq',
            'surah_number' => 1,
            'ayah_start' => 4,
            'ayah_end' => 6,
        ]);
        $pending = new TeacherAssignmentRecipient;
        $pending->forceFill([
            'teacher_assignment_id' => $open->id,
            'student_id' => $student->id,
            'status' => AssignmentStatus::Pending->value,
        ])->save();

        $this->assertNull(app(AssignmentSuggestionService::class)->recordAfterApproval($teacher, $recipient));
        $this->assertSame(0, AssignmentSuggestion::query()->count());
    }

    public function test_teacher_needs_work_beats_a_high_wording_match(): void
    {
        [$teacher, $student] = $this->pair();
        $recipient = $this->approved($teacher, $student, [
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
        ]);
        $this->assessment($teacher, $student, $recipient, 'needs_work', 2, 95);
        MemorisationWeakSpot::query()->create([
            'user_id' => $student->id,
            'surah_number' => 1,
            'ayah_number' => 2,
            'spot_type' => MemorisationWeakSpot::TYPE_AYAH,
            'verse_key' => '1:2',
            'spot_key' => MemorisationWeakSpot::buildSpotKey(MemorisationWeakSpot::TYPE_AYAH, 1, 2),
            'status' => MemorisationWeakSpot::STATUS_ACTIVE,
            'teacher_review_status' => MemorisationWeakSpot::REVIEW_CONFIRMED,
            'severity' => 'high',
            'affected_attempt_count' => 4,
            'last_identified_at' => now(),
        ]);

        $row = app(AssignmentSuggestionService::class)->recordAfterApproval($teacher, $recipient);

        $this->assertNotNull($row);
        $this->assertSame('targeted_revision', $row->intent->value);
        $this->assertSame(2, (int) $row->ayah_start);
        $this->assertSame(2, (int) $row->ayah_end);
        $this->assertNotSame('progression', $row->intent->value);
        $this->assertSame(1, TeacherAssignment::query()->where('teacher_id', $teacher->id)->count());
    }

    public function test_the_learning_plan_sets_the_next_passage_and_deadline(): void
    {
        Carbon::setTestNow('2026-12-01 09:00:00');
        try {
            [$teacher, $student] = $this->pair();
            $plan = new LearningPlan;
            $plan->forceFill([
                'teacher_id' => $teacher->id,
                'student_id' => $student->id,
                'organisation_id' => $teacher->organisation_id,
                'title' => 'Term plan',
                'cadence' => 'weekly',
                'status' => LearningPlanStatus::Active->value,
                'starts_on' => '2026-12-01',
            ])->save();
            $item = new LearningPlanItem;
            $item->forceFill([
                'learning_plan_id' => $plan->id,
                'sort_order' => 1,
                'origin' => 'assigned',
                'item_status' => LearningPlanItemStatus::Planned->value,
                'kind' => 'ai_recite',
                'activity' => 'hifz',
                'hifz_category' => 'sabaq',
                'surah_number' => 36,
                'ayah_start' => 1,
                'ayah_end' => 3,
                'repetition_target' => 4,
                'due_on' => '2026-12-10',
            ])->save();

            $recipient = $this->approved($teacher, $student, [
                'surah_number' => 2,
                'ayah_start' => 1,
                'ayah_end' => 5,
                'kind' => AssignmentKind::AiRecite->value,
            ]);
            $this->assessment($teacher, $student, $recipient, 'strong', 5, 91);

            $row = app(AssignmentSuggestionService::class)->recordAfterApproval($teacher, $recipient);
        } finally {
            Carbon::setTestNow();
        }

        $this->assertNotNull($row);
        $this->assertSame(36, (int) $row->surah_number);
        $this->assertSame(1, (int) $row->ayah_start);
        $this->assertSame(3, (int) $row->ayah_end);
        $this->assertSame('2026-12-10', $row->suggested_due_on?->toDateString());
        $this->assertNotSame(3, (int) $row->surah_number);
        $this->assertLessThanOrEqual(QuranMetadata::ayahCount(36), (int) $row->ayah_end);
    }

    public function test_approval_records_a_suggestion_and_never_creates_the_next_assignment(): void
    {
        [$teacher, $student] = $this->pair();
        $recipient = $this->approved($teacher, $student, [
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
        ], AssignmentStatus::AwaitingConfirmation);
        $recipient->forceFill([
            'completed_at' => null,
            'student_completed_at' => now(),
        ])->save();
        $this->assessment($teacher, $student, $recipient, 'strong', 5, 93);

        $before = TeacherAssignment::query()->count();
        app(TeacherAssignmentService::class)->approveByTeacher($teacher, $recipient->fresh());

        $this->assertSame($before, TeacherAssignment::query()->count());
        $this->assertSame(1, AssignmentSuggestion::query()->count());
        $this->assertSame(AssignmentStatus::Completed->value, $recipient->fresh()->status->value);

        $listed = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.assignment-suggestions', $student))
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('suggestions.0.assigns_homework', false)
            ->assertJsonPath('suggestions.0.surah_number', 1)
            ->assertJsonPath('suggestions.0.ayah_start', 4)
            ->assertJsonPath('suggestions.0.ayah_end', 6);

        $id = (int) $listed->json('suggestions.0.id');
        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-suggestions.dismiss', $id))
            ->assertOk()
            ->assertJsonPath('suggestion.status', 'dismissed');
        $this->assertSame($before, TeacherAssignment::query()->count());
        $this->assertSame(0, AssignmentSuggestion::query()->where('status', 'suggested')->count());
    }

    public function test_approval_succeeds_when_suggestion_generation_fails(): void
    {
        $this->bindFailingSuggestionEngine();
        [$teacher, $student] = $this->pair();
        $recipient = $this->approved($teacher, $student, [
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
        ], AssignmentStatus::AwaitingConfirmation);
        $recipient->forceFill([
            'completed_at' => null,
            'student_completed_at' => now(),
        ])->save();

        $before = TeacherAssignment::query()->count();
        $fresh = app(TeacherAssignmentService::class)->approveByTeacher($teacher, $recipient->fresh());

        $this->assertSame($before, TeacherAssignment::query()->count());
        $this->assertSame(0, AssignmentSuggestion::query()->count());
        $this->assertSame(AssignmentStatus::Completed->value, $fresh->status->value);
        $this->assertNotNull($fresh->completed_at);
    }

    public function test_listing_survives_a_failed_suggestion_refresh(): void
    {
        $this->bindFailingSuggestionEngine();
        [$teacher, $student] = $this->pair();
        $this->approved($teacher, $student, [
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
        ]);

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.assignment-suggestions', $student))
            ->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('suggestions', []);
        $this->assertSame(0, AssignmentSuggestion::query()->count());
    }

    public function test_suggestions_stay_off_until_the_option_is_enabled(): void
    {
        config(['mutqin.assignment_suggestions_enabled' => false]);
        [$teacher, $student] = $this->pair();
        $recipient = $this->approved($teacher, $student, [
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
        ], AssignmentStatus::AwaitingConfirmation);
        $recipient->forceFill([
            'completed_at' => null,
            'student_completed_at' => now(),
        ])->save();
        $this->assessment($teacher, $student, $recipient, 'strong', 5, 93);

        app(TeacherAssignmentService::class)->approveByTeacher($teacher, $recipient->fresh());

        $this->assertSame(0, AssignmentSuggestion::query()->count());
        $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.assignment-suggestions', $student))
            ->assertOk()
            ->assertJsonPath('enabled', false)
            ->assertJsonPath('suggestions', []);
    }

    private function bindFailingSuggestionEngine(): void
    {
        $this->app->bind(AssignmentSuggestionEngine::class, fn () => new class implements AssignmentSuggestionEngine
        {
            public function suggest(array $signals): ?array
            {
                throw new \RuntimeException('suggestion generation failed');
            }
        });
    }

    /**
     * @param  array<string, mixed>  $assignment
     */
    private function approved(User $teacher, User $student, array $assignment, AssignmentStatus $status = AssignmentStatus::Completed): TeacherAssignmentRecipient
    {
        $row = TeacherAssignment::factory()->create(array_merge([
            'teacher_id' => $teacher->id,
            'organisation_id' => $teacher->organisation_id,
            'kind' => AssignmentKind::Practice->value,
            'activity' => 'hifz',
            'hifz_category' => 'sabaq',
            'repetition_target' => 3,
        ], $assignment));

        return TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $row->id,
            'student_id' => $student->id,
            'status' => $status->value,
            'student_completed_at' => now(),
            'completed_at' => $status === AssignmentStatus::Completed ? now() : null,
        ]);
    }

    private function assessment(
        User $teacher,
        User $student,
        TeacherAssignmentRecipient $recipient,
        string $memorisation,
        int $stars,
        int $wordMatch,
    ): void {
        $attempt = new AiReciteAttempt;
        $attempt->forceFill([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipient->id,
            'attempt_number' => 1,
            'accuracy_percent' => $wordMatch,
            'band' => 'strong',
        ])->save();

        $row = new TeacherRecitationAssessment;
        $row->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'ai_recite_attempt_id' => $attempt->id,
            'tajweed_score' => $stars,
            'observations' => [
                'memorisation' => ['rating' => $memorisation, 'note' => null],
                'tajweed' => ['rating' => $stars <= 2 ? 'needs_work' : 'strong', 'note' => null],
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

        return [$teacher, $student];
    }
}
