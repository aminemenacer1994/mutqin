<?php

namespace Tests\Feature;

use App\Models\AiReciteAttempt;
use App\Models\LearningGroup;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Services\Teacher\BetaDemoClassroomPlanter;
use App\Services\Teacher\TeacherOnboardingMigration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesBetaTeachers;
use Tests\TestCase;

class BetaDemoClassroomPlanterTest extends TestCase
{
    use CreatesBetaTeachers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_demo_homework_seeds_each_bucket_once_with_scored_checks(): void
    {
        ['user' => $teacher] = $this->betaTeacher(Str::uuid().'@school.test', 'Demo Planter');
        $student = User::factory()->create([
            'organisation_id' => $teacher->organisation_id,
        ]);
        $group = LearningGroup::where('organisation_id', $teacher->organisation_id)->firstOrFail();
        $planter = app(BetaDemoClassroomPlanter::class);

        $planter->plant($teacher, $student, $group, 2);
        $planter->plant($teacher, $student, $group, 2);

        $feedbacks = TeacherAssignment::query()
            ->where('teacher_id', $teacher->id)
            ->where('feedback', 'like', TeacherOnboardingMigration::DEMO_MARKER.' · homework · 2 ·%')
            ->pluck('feedback');

        $this->assertCount(BetaDemoClassroomPlanter::MIN_HOMEWORK, $feedbacks);
        $this->assertSame(1, $feedbacks->filter(fn (string $row) => str_contains($row, ' · pending-'))->count());
        $this->assertSame(1, $feedbacks->filter(fn (string $row) => str_contains($row, ' · inprogress-'))->count());
        $this->assertSame(1, $feedbacks->filter(fn (string $row) => str_contains($row, ' · submitted-'))->count());
        $this->assertSame(1, $feedbacks->filter(fn (string $row) => str_contains($row, ' · completed-'))->count());
        $this->assertSame(1, $feedbacks->filter(fn (string $row) => str_contains($row, ' · overdue-'))->count());

        $recipientIds = TeacherAssignmentRecipient::query()
            ->where('student_id', $student->id)
            ->whereIn('teacher_assignment_id', TeacherAssignment::query()
                ->where('teacher_id', $teacher->id)
                ->where('feedback', 'like', TeacherOnboardingMigration::DEMO_MARKER.' · homework · 2 ·%')
                ->select('id'))
            ->pluck('id');

        $scored = AiReciteAttempt::query()
            ->whereIn('teacher_assignment_recipient_id', $recipientIds)
            ->whereNotNull('accuracy_percent')
            ->get();

        $this->assertGreaterThanOrEqual(2, $scored->count());
        foreach ($scored as $attempt) {
            $this->assertNull($attempt->audio_path);
            $this->assertIsArray($attempt->color_counts);
            $this->assertNotEmpty($attempt->color_counts);
            $this->assertIsArray($attempt->word_statuses);
            $this->assertNotEmpty($attempt->word_statuses);
        }
    }
}