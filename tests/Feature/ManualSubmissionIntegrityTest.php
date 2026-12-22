<?php

namespace Tests\Feature;

use App\Enums\AssignmentStatus;
use App\Models\AiReciteAttempt;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Services\Teacher\TeacherAssignmentService;
use App\Support\DemoRecitationAudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesBetaTeachers;
use Tests\TestCase;

class ManualSubmissionIntegrityTest extends TestCase
{
    use CreatesBetaTeachers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'app.url' => 'https://beta.mutqin.ai',
            'mutqin.teacher_features_enabled' => true,
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'beta.mutqin.ai']);
        Storage::fake('user_files');
    }

    public function test_teacher_recorded_revision_preserves_zero_practice_and_provenance(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'revision',
            'hifz_category' => 'manzil',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 2,
            'repetition_target' => 3,
            'recording_required' => false,
            'due_at' => today()->addDays(2)->toDateString(),
        ])->assertCreated()->json();

        $recipientId = (int) $created['recipients'][0]['id'];
        $row = TeacherAssignmentRecipient::query()->findOrFail($recipientId);
        $this->assertNull($row->started_at);

        $recorded = $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.submission', $recipientId))
            ->assertOk()
            ->assertJsonPath('recipient.status', AssignmentStatus::AwaitingConfirmation->value)
            ->assertJsonPath('recipient.submission_provenance', 'teacher_recorded')
            ->assertJsonPath('recipient.started_at', null)
            ->assertJsonPath('recipient.progress.activity_count', 0)
            ->assertJsonPath('recipient.progress.completed', 0)
            ->assertJsonPath('recipient.progress.target', 3)
            ->json('recipient');

        $this->assertSame('teacher_recorded', $recorded['submission_provenance']);
        $this->assertSame(0, $recorded['progress']['completed']);

        $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.submission', $recipientId))->assertOk();
        $evidence = TeacherAssignmentRecipient::query()->findOrFail($recipientId)->completion_evidence;
        $this->assertIsArray($evidence);
        $this->assertCount(1, $evidence['submissions'] ?? []);
        $this->assertSame(0, (int) ($evidence['activity_count'] ?? -1));

        $assignments = app(TeacherAssignmentService::class);
        $fresh = TeacherAssignmentRecipient::query()->with('assignment')->findOrFail($recipientId);
        $progress = $assignments->progressForRecipient($fresh);
        $this->assertSame(0, $progress['activity_count']);
        $this->assertSame(0, $progress['completed']);
        $this->assertSame('teacher_recorded', $assignments->submissionProvenance($fresh));
    }

    public function test_teacher_recorded_submission_denies_recording_when_required(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'tajweed',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 3,
            'ayah_end' => 4,
            'recording_required' => true,
            'due_at' => today()->addDays(2)->toDateString(),
        ])->assertCreated()->json();

        $recipientId = (int) $created['recipients'][0]['id'];

        $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.submission', $recipientId))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('audio');
    }

    public function test_genuine_student_submission_still_requires_practice_before_hand_in(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'revision',
            'hifz_category' => 'manzil',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 5,
            'ayah_end' => 6,
            'repetition_target' => 3,
            'recording_required' => false,
            'due_at' => today()->addDays(2)->toDateString(),
        ])->assertCreated()->json();

        $recipientId = (int) $created['recipients'][0]['id'];

        $recipient = TeacherAssignmentRecipient::query()->with('assignment')->findOrFail($recipientId);

        try {
            app(TeacherAssignmentService::class)->completeByStudent($student, $recipient);
            $this->fail('Expected practice requirement to block student completion.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('assignment', $exception->errors());
        }
    }

    public function test_teacher_recorded_audio_is_stored_without_scored_check(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'tajweed',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 7,
            'ayah_end' => 7,
            'recording_required' => true,
            'due_at' => today()->addDays(2)->toDateString(),
        ])->assertCreated()->json();

        $recipientId = (int) $created['recipients'][0]['id'];

        $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.submission', $recipientId), [
            'audio' => UploadedFile::fake()->createWithContent('recitation.wav', DemoRecitationAudio::silentWavBytes(800)),
        ])->assertOk()
            ->assertJsonPath('recipient.submission_provenance', 'teacher_recorded')
            ->assertJsonPath('recipient.progress.activity_count', 0);

        $attempt = AiReciteAttempt::query()->where('teacher_assignment_recipient_id', $recipientId)->first();
        $this->assertNotNull($attempt);
        $this->assertNotNull($attempt->audio_path);
        $this->assertNull($attempt->accuracy_percent);
    }

    public function test_reopen_preserves_submission_history(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'revision',
            'hifz_category' => 'manzil',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 1,
            'repetition_target' => 3,
            'recording_required' => false,
            'due_at' => today()->addDays(2)->toDateString(),
        ])->assertCreated()->json();

        $recipientId = (int) $created['recipients'][0]['id'];

        $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.submission', $recipientId))->assertOk();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))->assertOk();

        $before = TeacherAssignmentRecipient::query()->findOrFail($recipientId)->completion_evidence;
        $this->assertCount(1, $before['submissions'] ?? []);

        $recipient = TeacherAssignmentRecipient::query()->findOrFail($recipientId);
        $reviewVersion = count(is_array($recipient->completion_evidence) ? ($recipient->completion_evidence['reviews'] ?? []) : []);

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.reopen', $recipientId), [
            'note' => 'Practice once more in class.',
            'review_version' => $reviewVersion,
            'client_request_id' => (string) Str::uuid(),
        ])->assertOk();

        $after = TeacherAssignmentRecipient::query()->findOrFail($recipientId)->completion_evidence;
        $this->assertGreaterThanOrEqual(1, count($after['submissions'] ?? []));
        $this->assertSame($before['submissions'], $after['submissions']);
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function classroom(): array
    {
        $teacher = $this->betaTeacher('manual.submission@school.test')['user']->fresh();
        $student = User::factory()->create([
            'name' => 'Manual Submission Student',
            'account_role' => 'student',
            'organisation_id' => $teacher->organisation_id,
        ]);
        $group = \App\Models\LearningGroup::query()->where('organisation_id', $teacher->organisation_id)->firstOrFail();
        \App\Models\GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $student->id,
            'membership_role' => 'student',
            'status' => 'approved',
            'analytics_consent_status' => 'granted',
            'analytics_consent_version' => \App\Models\GroupMembership::ANALYTICS_CONSENT_VERSION,
            'analytics_consent_user_id' => $student->id,
        ]);

        return [$teacher, $student];
    }
}