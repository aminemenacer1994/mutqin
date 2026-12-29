<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\AiReciteAttempt;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherRecitationAssessment;
use App\Models\TeacherRecitationReview;
use App\Models\TeacherWordCoaching;
use App\Models\TeacherWordCoachingCorrection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TeacherStudentEvidenceProgressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_progress_uses_reviewed_comparable_results_and_hides_unreviewed_scores(): void
    {
        [$teacher, $student] = $this->classroom();
        $unreviewed = $this->attempt($student, 70, now()->subDays(4), [
            ['ayah_number' => 1, 'ayah_word_index' => 0, 'status' => 'wrong'],
        ]);
        $first = $this->attempt($student, 72, now()->subDays(3), [
            ['ayah_number' => 1, 'ayah_word_index' => 0, 'status' => 'wrong'],
        ]);
        $latest = $this->attempt($student, 88, now()->subDay(), [
            ['ayah_number' => 1, 'ayah_word_index' => 0, 'status' => 'correct'],
        ]);
        $this->review($teacher, $student, $first);
        $this->review($teacher, $student, $latest);

        $hifz = $this->actingAs($teacher)->getJson(route('api.teacher.students.report', [
            'student' => $student,
            'from' => now()->subDays(6)->toDateString(),
            'to' => now()->toDateString(),
        ]))->assertOk()->json('hifz');

        $this->assertTrue($hifz['wording']['teacher_reviewed_only']);
        $this->assertFalse($hifz['wording']['is_tajweed']);
        $this->assertSame(2, $hifz['wording']['sample_count']);
        $this->assertSame(1, $hifz['wording']['comparable_passages']);
        $this->assertSame(72.0, (float) $hifz['wording']['passages'][0]['first']);
        $this->assertSame(88.0, (float) $hifz['wording']['passages'][0]['latest']);
        $this->assertSame(88, $hifz['latest_reviewed_wording']['percent']);
        $this->assertSame($latest->id, $hifz['latest_reviewed_wording']['attempt_id']);
        $this->assertNotSame($unreviewed->id, $hifz['latest_reviewed_wording']['attempt_id']);
        $this->assertSame('ai_word_match', $hifz['latest_reviewed_wording']['source']);
        $this->assertNotEmpty($hifz['latest_reviewed_wording']['label']);
        $this->assertCount(2, $hifz['recent_assessments']);
        $this->assertSame($latest->id, $hifz['recent_assessments'][0]['attempt_id']);
        $this->assertSame(88, $hifz['recent_assessments'][0]['percent']);
        $this->assertFalse(collect($hifz['recent_assessments'])->contains(fn (array $row) => (int) $row['attempt_id'] === (int) $unreviewed->id));
    }

    public function test_retries_uncertain_results_and_single_mistakes_are_excluded_from_revision(): void
    {
        [$teacher, $student] = $this->classroom();
        $session = \App\Models\UserSession::query()->create([
            'user_id' => $student->id,
            'surah_number' => 112,
            'ayah_number' => 1,
            'status' => \App\Enums\UserSessionStatus::Completed,
            'is_onboarding_example' => false,
        ]);
        $retryA = $this->attempt($student, 60, now()->subDays(3), [
            ['ayah_number' => 1, 'ayah_word_index' => 0, 'status' => 'wrong'],
            ['ayah_number' => 1, 'ayah_word_index' => 1, 'status' => 'uncertain'],
        ], null, $session->id);
        $retryB = $this->attempt($student, 60, now()->subDays(3)->addMinutes(2), [
            ['ayah_number' => 1, 'ayah_word_index' => 0, 'status' => 'wrong'],
            ['ayah_number' => 1, 'ayah_word_index' => 1, 'status' => 'uncertain'],
        ], null, $session->id);
        $later = $this->attempt($student, 64, now()->subDay(), [
            ['ayah_number' => 1, 'ayah_word_index' => 0, 'status' => 'wrong'],
            ['ayah_number' => 1, 'ayah_word_index' => 1, 'status' => 'uncertain'],
        ]);
        $this->review($teacher, $student, $retryA);
        $this->review($teacher, $student, $retryB);
        $this->review($teacher, $student, $later);

        $hifz = $this->actingAs($teacher)->getJson(route('api.teacher.students.report', [
            'student' => $student,
            'from' => now()->subDays(6)->toDateString(),
            'to' => now()->toDateString(),
        ]))->assertOk()->json('hifz');

        $this->assertSame(2, $hifz['wording']['sample_count']);
        $this->assertNotEmpty($hifz['recurring_mistakes']);
        $this->assertSame(2, $hifz['recurring_mistakes'][0]['count']);
        $this->assertSame('mismatch', $hifz['recurring_mistakes'][0]['category']);
        $this->assertFalse(collect($hifz['recurring_mistakes'])->contains(fn (array $row) => ($row['category'] ?? '') === 'uncertain'));
        $this->assertFalse(collect($hifz['recurring_mistakes'])->contains(fn (array $row) => ($row['is_tajweed_assessment'] ?? false) && ($row['source'] ?? '') !== 'teacher'));
    }

    public function test_summary_counts_assignments_and_attendance_without_inventing_rates(): void
    {
        [$teacher, $student, $group] = $this->classroom();
        $this->task($teacher, $student, now()->subDay(), AssignmentStatus::Completed);
        $this->task($teacher, $student, now()->subDay(), AssignmentStatus::Pending);
        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => now()->toDateString(),
            'status' => 'present',
        ])->assertOk();
        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => now()->subDay()->toDateString(),
            'status' => 'late',
        ])->assertOk();

        $report = $this->actingAs($teacher)->getJson(route('api.teacher.students.report', [
            'student' => $student,
            'from' => now()->subDays(6)->toDateString(),
            'to' => now()->toDateString(),
        ]))->assertOk()->json();

        $this->assertSame(2, $report['hifz']['tasks']['due']);
        $this->assertSame(1, $report['hifz']['tasks']['completed']);
        $this->assertSame(1, $report['hifz']['summary']['completed']);
        $this->assertSame(2, $report['hifz']['summary']['assigned']);
        $this->assertSame(2, $report['attendance']['total']);
        $this->assertSame(1, $report['attendance']['present']);
        $this->assertSame(1, $report['attendance']['late']);
        $this->assertNull($report['hifz']['latest_reviewed_wording']['percent']);
        $this->assertTrue($report['hifz']['wording']['insufficient']);
    }

    public function test_teacher_timezone_includes_boundary_attempts_for_the_selected_day(): void
    {
        [$teacher, $student] = $this->classroom();
        $teacher->forceFill(['practice_preferences' => ['timezone' => 'Asia/Tokyo']])->save();
        $teacher->refresh();
        $this->assertSame('Asia/Tokyo', app(\App\Services\Achievements\PracticePreferences::class)->timezone($teacher));
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00', 'UTC'));

        $included = $this->attempt($student, 81, Carbon::parse('2026-12-09 16:30:00', 'UTC'));
        $excluded = $this->attempt($student, 90, Carbon::parse('2026-12-10 16:30:00', 'UTC'));
        $this->review($teacher, $student, $included);
        $this->review($teacher, $student, $excluded);

        $hifz = $this->actingAs($teacher)->getJson(route('api.teacher.students.report', [
            'student' => $student,
            'from' => '2026-12-10',
            'to' => '2026-12-10',
        ]))->assertOk()->json('hifz');

        $this->assertSame(1, $hifz['wording']['sample_count']);
        $this->assertSame(81, $hifz['latest_reviewed_wording']['percent']);
        $this->assertSame($included->id, $hifz['latest_reviewed_wording']['attempt_id']);
        Carbon::setTestNow();
    }

    public function test_other_teachers_cannot_read_progress_evidence(): void
    {
        [$teacher, $student] = $this->classroom();
        $outsider = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $teacher->organisation_id,
        ]);

        $this->actingAs($outsider)->getJson(route('api.teacher.students.report', $student))->assertNotFound();
        $this->actingAs($student)->getJson(route('api.teacher.students.report', $student))->assertForbidden();
        $this->actingAs($teacher)->getJson(route('api.teacher.students.report', $student))->assertOk();
    }

    public function test_teacher_confirmed_difficulty_needs_two_distinct_assessments(): void
    {
        [$teacher, $student] = $this->classroom();
        $first = $this->attempt($student, 70, now()->subDays(2));
        $second = $this->attempt($student, 74, now()->subDay());
        $this->review($teacher, $student, $first);
        $this->review($teacher, $student, $second);
        $this->difficulty($teacher, $student, $first, 0);
        $this->difficulty($teacher, $student, $second, 0);

        $once = $this->actingAs($teacher)->getJson(route('api.teacher.students.report', [
            'student' => $student,
            'from' => now()->subDays(6)->toDateString(),
            'to' => now()->toDateString(),
        ]))->assertOk()->json('hifz.recurring_mistakes');

        $this->assertNotEmpty($once);
        $this->assertGreaterThanOrEqual(2, $once[0]['count']);
        $this->assertNotNull($once[0]['last_attempt_id']);
    }

    public function test_passage_assessment_keeps_ayah_range_and_area(): void
    {
        [$teacher, $student] = $this->classroom();
        $first = $this->attempt($student, 70, now()->subDays(2), [], null, null, ['surah' => 1, 'from' => 1, 'to' => 7]);
        $second = $this->attempt($student, 74, now()->subDay(), [], null, null, ['surah' => 1, 'from' => 1, 'to' => 7]);
        $this->review($teacher, $student, $first);
        $this->review($teacher, $student, $second);
        $this->passageAssessment($teacher, $student, $first, ['memorisation', 'pronunciation']);
        $this->passageAssessment($teacher, $student, $second, ['memorisation', 'pronunciation']);

        $rows = $this->actingAs($teacher)->getJson(route('api.teacher.students.report', [
            'student' => $student,
            'from' => now()->subDays(6)->toDateString(),
            'to' => now()->toDateString(),
        ]))->assertOk()->json('hifz.recurring_mistakes');

        $this->assertCount(2, $rows);
        $this->assertEqualsCanonicalizing(['memorisation', 'pronunciation'], array_column($rows, 'category'));
        foreach ($rows as $row) {
            $this->assertSame(1, $row['ayah_start']);
            $this->assertSame(7, $row['ayah_end']);
            $this->assertGreaterThanOrEqual(2, $row['count']);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $words
     */
    private function attempt(User $student, int $accuracy, $at, array $words = [], ?int $assessmentId = null, ?int $sessionId = null, ?array $range = null): AiReciteAttempt
    {
        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'memorisation_assessment_id' => $assessmentId,
            'user_session_id' => $sessionId,
            'attempt_number' => 1,
            'ayah_range' => $range ?? ['surah' => 112, 'from' => 1, 'to' => 1],
            'accuracy_percent' => $accuracy,
            'band' => $accuracy >= 85 ? 'strong' : 'mixed',
            'word_statuses' => $words,
        ]);
        $attempt->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

        return $attempt->fresh();
    }

    private function review(User $teacher, User $student, AiReciteAttempt $attempt): void
    {
        $review = new TeacherRecitationReview;
        $review->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'ai_recite_attempt_id' => $attempt->id,
            'status' => TeacherRecitationReview::REVIEWED,
            'reviewed_at' => $attempt->created_at,
        ])->save();
    }

    private function difficulty(User $teacher, User $student, AiReciteAttempt $attempt, int $word): void
    {
        $coaching = new TeacherWordCoaching;
        $coaching->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'ai_recite_attempt_id' => $attempt->id,
            'surah_number' => 112,
            'ayah_number' => 1,
            'word_index' => $word,
            'ai_status' => 'mismatch',
            'review_status' => TeacherWordCoaching::OPEN,
        ])->save();

        $correction = new TeacherWordCoachingCorrection;
        $correction->forceFill([
            'teacher_word_coaching_id' => $coaching->id,
            'teacher_id' => $teacher->id,
            'body' => 'Hold the vowel.',
            'focus' => 'madd',
            'finding' => 'difficulty',
        ])->save();
        $correction->forceFill(['created_at' => $attempt->created_at, 'updated_at' => $attempt->created_at])->save();
    }

    /**
     * @param  list<string>  $areas
     */
    private function passageAssessment(User $teacher, User $student, AiReciteAttempt $attempt, array $areas): void
    {
        $observations = [];
        foreach ($areas as $area) {
            $observations[$area] = ['rating' => 'needs_work', 'note' => ''];
        }
        $row = new TeacherRecitationAssessment;
        $row->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'ai_recite_attempt_id' => $attempt->id,
            'observations' => $observations,
        ])->save();
        $row->forceFill(['created_at' => $attempt->created_at, 'updated_at' => $attempt->created_at])->save();
    }

    private function task(User $teacher, User $student, $due, AssignmentStatus $status): void
    {
        $assignment = new TeacherAssignment;
        $assignment->forceFill([
            'teacher_id' => $teacher->id,
            'organisation_id' => $teacher->organisation_id,
            'kind' => 'practice',
            'activity' => 'revision',
            'hifz_category' => 'sabqi',
            'surah_number' => 112,
            'ayah_start' => 1,
            'ayah_end' => 1,
            'due_at' => $due,
        ])->save();

        $recipient = new TeacherAssignmentRecipient;
        $recipient->forceFill([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $student->id,
            'status' => $status->value,
            'completed_at' => $status === AssignmentStatus::Completed ? now() : null,
        ])->save();
    }

    /**
     * @return array{0: User, 1: User, 2: LearningGroup}
     */
    private function classroom(): array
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

        return [$teacher, $student, $group];
    }
}
