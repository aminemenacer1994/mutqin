<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\ParentGuardianPermission;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\ParentStudentLink;
use App\Models\User;
use App\Support\DemoRecitationAudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesBetaTeachers;
use Tests\TestCase;

class HomeworkVoiceAudioAccessTest extends TestCase
{
    use CreatesBetaTeachers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        $this->enableParentFeatures();
        Storage::fake('user_files');
    }

    public function test_teacher_student_and_linked_parent_can_play_authorised_voice_notes(): void
    {
        [$teacher, $student, $parent] = $this->classroom();
        $voice = $this->storeVoiceFeedback($teacher, $student);

        $this->actingAs($teacher)
            ->get($voice['audio']['url'])
            ->assertOk()
            ->assertHeader('content-type', 'audio/wav');
        $this->actingAs($student)->get($voice['audio']['url'])->assertOk();
        $this->actingAs($parent)->get($voice['audio']['url'])->assertOk();
    }

    public function test_unrelated_accounts_cannot_play_another_classroom_voice_note(): void
    {
        [$teacher, $student] = $this->classroom();
        $voice = $this->storeVoiceFeedback($teacher, $student);

        $otherTeacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => Organisation::factory()->create()->id,
        ]);
        $otherStudent = User::factory()->create([
            'account_role' => AccountRole::Student->value,
        ]);
        $limitedParent = User::factory()->create([
            'account_role' => AccountRole::Parent->value,
        ]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $limitedParent->id,
            'student_user_id' => $student->id,
            'permissions' => [ParentGuardianPermission::ViewAssignments->value],
        ]);

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->getJson($voice['audio']['url'])->assertUnauthorized();
        $this->actingAs($otherTeacher)->get($voice['audio']['url'])->assertNotFound();
        $this->actingAs($otherStudent)->get($voice['audio']['url'])->assertNotFound();
        $this->actingAs($limitedParent)->get($voice['audio']['url'])->assertNotFound();
    }

    public function test_direct_teacher_voice_note_stays_playable_for_the_teacher_and_student(): void
    {
        [$teacher, $student] = $this->classroom();

        $message = $this->actingAs($teacher)->postJson(route('api.teacher.students.messages.store', $student), [
            'body' => 'Listen to this note.',
            'audio' => UploadedFile::fake()->createWithContent(
                'voice.wav',
                DemoRecitationAudio::silentWavBytes(800),
            ),
            'duration_ms' => 800,
        ])->assertCreated()->json('message');

        $this->actingAs($teacher)->get($message['audio']['url'])->assertOk();
        $this->actingAs($student)->get($message['audio']['url'])->assertOk();
    }

    public function test_beta_host_teacher_can_play_a_recorded_voice_note(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'app.url' => 'https://beta.mutqin.ai',
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'beta.mutqin.ai']);

        $teacher = $this->betaTeacher('voice.beta.teacher@school.test')['user'];
        $studentId = $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'Beta Voice Student',
            'request_id' => (string) Str::uuid(),
        ])->assertCreated()->json('student.id');
        $student = User::query()->findOrFail($studentId);

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'hifz',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 1,
            'due_at' => today()->addDays(2)->toDateString(),
            'recording_required' => true,
        ])->assertCreated()->json();
        $recipientId = $created['recipients'][0]['id'];

        $voice = $this->actingAs($teacher)
            ->post(route('api.teacher.assignment-recipients.notes.store', $recipientId), [
                'audio' => UploadedFile::fake()->createWithContent(
                    'feedback.wav',
                    DemoRecitationAudio::silentWavBytes(700),
                ),
                'duration_ms' => 700,
            ])
            ->assertCreated()
            ->json('message');

        $this->actingAs($teacher)->get($voice['audio']['url'])->assertOk();
        $this->actingAs($student)->get($voice['audio']['url'])->assertForbidden();
    }

    public function test_voice_notes_stay_playable_when_the_learner_dashboard_section_is_off(): void
    {
        [$teacher, $student, $parent] = $this->classroom();
        $voice = $this->storeVoiceFeedback($teacher, $student);

        config(['mutqin.learner_teacher_section_enabled' => false]);

        $this->actingAs($teacher)->get($voice['audio']['url'])->assertOk();
        $this->actingAs($student)->get($voice['audio']['url'])->assertOk();
        $this->actingAs($parent)->get($voice['audio']['url'])->assertOk();
        $this->actingAs($student)->getJson(route('api.me.assignments.index'))->assertNotFound();
    }

    public function test_voice_notes_stay_hidden_when_teacher_and_parent_platforms_are_off(): void
    {
        [$teacher, $student] = $this->classroom();
        $voice = $this->storeVoiceFeedback($teacher, $student);

        config([
            'mutqin.teacher_features_enabled' => false,
            'mutqin.parent_features_enabled' => false,
            'mutqin.learner_teacher_section_enabled' => false,
        ]);

        $this->actingAs($teacher)->get($voice['audio']['url'])->assertNotFound();
        $this->actingAs($student)->get($voice['audio']['url'])->assertNotFound();
    }

    /**
     * @return array{0: User, 1: User, 2: User}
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
        $parent = User::factory()->create([
            'account_role' => AccountRole::Parent->value,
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
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $student->id,
        ]);

        return [$teacher, $student, $parent];
    }

    /**
     * @return array<string, mixed>
     */
    private function storeVoiceFeedback(User $teacher, User $student): array
    {
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();

        return $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.notes.store', $created['recipients'][0]['id']), [
                'audio' => UploadedFile::fake()->createWithContent(
                    'feedback.wav',
                    DemoRecitationAudio::silentWavBytes(900),
                ),
                'duration_ms' => 900,
            ])
            ->assertCreated()
            ->json('message');
    }
}
