<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\MushafAnnotationCategory;
use App\Models\AiReciteAttempt;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\MushafAnnotation;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherRecitationAssessment;
use App\Models\User;
use App\Services\Performance\StudentPerformanceEngine;
use App\Services\Performance\StudentPerformancePeriod;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StudentPerformanceEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        Carbon::setTestNow('2026-11-20 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_snapshot_deduplicates_wording_and_maps_generic_hifz_to_sabaq(): void
    {
        [$teacher, $student] = $this->classroom();

        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $teacher->organisation_id,
            'activity' => 'hifz',
            'hifz_category' => null,
            'created_at' => '2026-11-10 10:00:00',
            'due_at' => '2026-11-12 10:00:00',
        ]);
        $recipient = TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $student->id,
            'status' => AssignmentStatus::Completed->value,
        ]);

        foreach (['2026-11-11 10:00:00', '2026-11-11 10:05:00'] as $at) {
            $row = new AiReciteAttempt;
            $row->forceFill([
                'user_id' => $student->id,
                'teacher_assignment_recipient_id' => $recipient->id,
                'accuracy_percent' => 90,
                'band' => 'strong',
                'attempt_number' => 1,
                'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 7],
                'created_at' => $at,
                'updated_at' => $at,
            ])->save();
        }

        $period = StudentPerformancePeriod::inclusive(
            Carbon::parse('2026-11-01')->startOfDay(),
            Carbon::parse('2026-11-19')->endOfDay(),
            'custom',
        );

        $snapshot = app(StudentPerformanceEngine::class)->snapshot($teacher, $student, $period);

        $this->assertSame(1, (int) $snapshot['summary']['scored_checks']);
        $this->assertSame(90.0, $snapshot['summary']['ai_word_match_average']);
        $this->assertSame(1, (int) $snapshot['categories']['sabaq']['completed']);
        $this->assertArrayHasKey('metric_definitions', $snapshot);
        $this->assertFalse($snapshot['summary']['missing_data']['wording']);
    }

    public function test_teacher_tajweed_uses_manual_scores_only(): void
    {
        [$teacher, $student] = $this->classroom();

        $attempt = new AiReciteAttempt;
        $attempt->forceFill([
            'user_id' => $student->id,
            'accuracy_percent' => 80,
            'band' => 'mixed',
            'attempt_number' => 1,
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 1],
            'created_at' => '2026-11-11 10:00:00',
            'updated_at' => '2026-11-11 10:00:00',
        ])->save();

        TeacherRecitationAssessment::query()->forceCreate([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'ai_recite_attempt_id' => $attempt->id,
            'tajweed_score' => 4,
            'annotation' => 'Clear ghunnah.',
        ]);

        $period = StudentPerformancePeriod::inclusive(
            Carbon::parse('2026-11-01')->startOfDay(),
            Carbon::parse('2026-11-19')->endOfDay(),
            'custom',
        );

        $snapshot = app(StudentPerformanceEngine::class)->snapshot($teacher, $student, $period);

        $this->assertSame(4.0, $snapshot['categories']['tajweed']['teacher_tajweed_average']);
        $this->assertSame('teacher_verified', $snapshot['categories']['tajweed']['evidence']);
    }

    public function test_counts_published_makharij_teacher_marks(): void
    {
        [$teacher, $student] = $this->classroom();

        foreach ([
            ['word_index' => 1, 'is_draft' => false, 'is_published' => true],
            ['word_index' => 2, 'is_draft' => true, 'is_published' => false],
        ] as $row) {
            $mark = new MushafAnnotation;
            $mark->forceFill([
                'teacher_id' => $teacher->id,
                'student_id' => $student->id,
                'context_type' => 'assignment',
                'context_id' => 0,
                'surah_number' => 1,
                'ayah_number' => 3,
                'word_index' => $row['word_index'],
                'category' => MushafAnnotationCategory::Makharij->value,
                'is_draft' => $row['is_draft'],
                'is_published' => $row['is_published'],
                'created_at' => '2026-11-11 10:00:00',
                'updated_at' => '2026-11-11 10:00:00',
            ])->save();
        }

        $period = StudentPerformancePeriod::inclusive(
            Carbon::parse('2026-11-01')->startOfDay(),
            Carbon::parse('2026-11-19')->endOfDay(),
            'custom',
        );

        $snapshot = app(StudentPerformanceEngine::class)->snapshot($teacher, $student, $period);

        $this->assertSame(1, (int) $snapshot['coaching']['makharij_mark_count']);
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function classroom(): array
    {
        $organisation = Organisation::factory()->create();
        $teacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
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