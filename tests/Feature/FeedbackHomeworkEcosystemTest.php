<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\ParentGuardianPermission;
use App\Models\AiReciteAttempt;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\MemorisationAssessment;
use App\Models\MushafAnnotation;
use App\Models\Organisation;
use App\Models\ParentStudentLink;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherWordCoaching;
use App\Models\TeacherWordCoachingCorrection;
use App\Models\User;
use App\Services\Teacher\TeacherWordCoachingAudioService;
use App\Support\DemoRecitationAudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FeedbackHomeworkEcosystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        $this->enableParentFeatures();
        Storage::fake('user_files');
    }

    public function test_published_mushaf_audio_stays_private_and_uses_the_shared_store(): void
    {
        [$teacher, $student] = $this->classroom();
        $parent = $this->parentOf($student);
        $other = User::factory()->create(['account_role' => AccountRole::Student->value]);

        $published = $this->actingAs($teacher)->post('/api/teacher/students/'.$student->id.'/mushaf-annotations', [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 2,
            'word_index' => 1,
            'category' => 'tajweed',
            'guidance' => 'Hold the madd.',
            'publish' => 1,
            'audio' => UploadedFile::fake()->createWithContent('note.wav', DemoRecitationAudio::silentWavBytes(400)),
            'duration_ms' => 400,
        ])->assertCreated();

        $annotation = MushafAnnotation::query()->findOrFail($published->json('id'));
        $this->assertStringEndsWith('.wav', (string) $annotation->audio_path);
        $this->assertTrue((bool) $published->json('audio.available'));

        $url = $published->json('audio.url');
        $stream = $this->actingAs($student)->get($url)->assertOk();
        $cache = (string) $stream->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('no-store', $cache);
        $this->actingAs($parent)->get($url)->assertOk();
        $this->actingAs($teacher)->get($url)->assertOk();
        $this->actingAs($other)->get($url)->assertNotFound();

        Storage::disk('user_files')->delete((string) $annotation->audio_path);
        $this->actingAs($student)->get($url)->assertNotFound();

        $draft = $this->actingAs($teacher)->post('/api/teacher/students/'.$student->id.'/mushaf-annotations', [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 3,
            'word_index' => 0,
            'category' => 'memorisation',
            'guidance' => 'Still drafting.',
            'publish' => 0,
            'audio' => UploadedFile::fake()->createWithContent(
                'draft.m4a',
                hex2bin('0000001c6674797069736f6d0000020069736f6d69736f32'),
            ),
        ])->assertCreated();
        $draftRow = MushafAnnotation::query()->findOrFail($draft->json('id'));
        $this->assertStringEndsWith('.m4a', (string) $draftRow->audio_path);
        $this->actingAs($teacher)->get($draft->json('audio.url'))->assertOk();
        $this->actingAs($student)->get($draft->json('audio.url'))->assertNotFound();
        $this->actingAs($parent)->get($draft->json('audio.url'))->assertNotFound();

        $this->actingAs($teacher)->post('/api/teacher/students/'.$student->id.'/mushaf-annotations', [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 1,
            'word_index' => 0,
            'category' => 'other',
            'publish' => 1,
            'audio' => UploadedFile::fake()->create('note.png', 4, 'image/png'),
        ])->assertStatus(422);
        $this->assertSame(2, MushafAnnotation::query()->count());
    }

    public function test_playback_marks_and_mushaf_notes_reach_student_and_parent_together(): void
    {
        [$teacher, $student, $group] = $this->classroom();
        $parent = $this->parentOf($student);
        $limited = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $limited->id,
            'student_user_id' => $student->id,
            'permissions' => [ParentGuardianPermission::ViewAssignments->value],
        ]);

        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $teacher->organisation_id,
            'learning_group_id' => $group->id,
            'kind' => AssignmentKind::Practice->value,
            'activity' => 'hifz',
            'hifz_category' => 'sabqi',
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
            'repetition_target' => 1,
            'due_at' => now()->addDay(),
        ]);
        $recipient = TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $student->id,
            'status' => AssignmentStatus::Pending->value,
        ]);

        $this->actingAs($teacher)->postJson(route('api.teacher.students.mushaf-annotations.store', $student), [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 2,
            'word_index' => 0,
            'category' => 'memorisation',
            'guidance' => 'Review this word.',
            'publish' => 1,
        ])->assertCreated();
        $this->actingAs($teacher)->postJson(route('api.teacher.students.mushaf-annotations.store', $student), [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 4,
            'word_index' => 0,
            'category' => 'fluency',
            'guidance' => 'Outside this homework.',
            'publish' => 1,
        ])->assertCreated();
        $this->actingAs($teacher)->postJson(route('api.teacher.students.mushaf-annotations.store', $student), [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 1,
            'word_index' => 1,
            'category' => 'tajweed',
            'guidance' => 'Draft only.',
            'publish' => 0,
        ])->assertCreated();

        $attempt = $this->attempt($student);
        $coaching = new TeacherWordCoaching;
        $coaching->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'ai_recite_attempt_id' => $attempt->id,
            'surah_number' => 1,
            'ayah_number' => 2,
            'word_index' => 1,
            'ai_status' => 'unassessed',
            'review_status' => TeacherWordCoaching::OPEN,
        ])->save();
        $publishedCorrection = new TeacherWordCoachingCorrection;
        $publishedCorrection->forceFill([
            'teacher_word_coaching_id' => $coaching->id,
            'teacher_id' => $teacher->id,
            'body' => 'Stretch the madd.',
            'category' => 'tajweed',
            'is_published' => true,
            'is_draft' => false,
        ])->save();
        app(TeacherWordCoachingAudioService::class)->store(
            $publishedCorrection,
            UploadedFile::fake()->createWithContent('coach.wav', DemoRecitationAudio::silentWavBytes(300)),
            300,
        );
        $draftCorrection = new TeacherWordCoachingCorrection;
        $draftCorrection->forceFill([
            'teacher_word_coaching_id' => $coaching->id,
            'teacher_id' => $teacher->id,
            'body' => 'Private draft correction.',
            'category' => 'makharij',
            'is_published' => false,
            'is_draft' => true,
        ])->save();
        app(TeacherWordCoachingAudioService::class)->store(
            $draftCorrection,
            UploadedFile::fake()->createWithContent('draft-coach.wav', DemoRecitationAudio::silentWavBytes(200)),
            200,
        );

        $studentRow = $this->actingAs($student)
            ->getJson(route('api.me.assignments.show', $recipient))
            ->assertOk()
            ->json('assignment.mushaf_annotations');
        $parentRow = collect($this->actingAs($parent)
            ->getJson(route('api.parent.children.assignments', $student))
            ->assertOk()
            ->json('assignments'))
            ->firstWhere('id', $recipient->id)['mushaf_annotations'];

        $labels = fn (array $rows) => array_values(array_map(
            fn (array $row) => $row['guidance'],
            $rows,
        ));
        $this->assertSame($labels($studentRow), $labels($parentRow));
        $this->assertEqualsCanonicalizing(
            ['Review this word.', 'Stretch the madd.'],
            $labels($studentRow),
        );
        $this->assertNotContains('Draft only.', $labels($studentRow));
        $this->assertNotContains('Outside this homework.', $labels($studentRow));
        $this->assertNotContains('Private draft correction.', $labels($studentRow));

        $audio = collect($parentRow)->firstWhere('guidance', 'Stretch the madd.')['audio'];
        $this->assertTrue($audio['available']);
        $this->actingAs($parent)->get($audio['url'])->assertOk();
        $this->actingAs($student)->get($audio['url'])->assertOk();
        $this->actingAs($limited)->get($audio['url'])->assertNotFound();
        $this->actingAs($student)
            ->get('/api/teacher/word-coaching-corrections/'.$draftCorrection->id.'/audio')
            ->assertNotFound();

        $hidden = collect($this->actingAs($limited)
            ->getJson(route('api.parent.children.assignments', $student))
            ->assertOk()
            ->json('assignments'))
            ->firstWhere('id', $recipient->id);
        $this->assertSame([], $hidden['mushaf_annotations']);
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

    private function parentOf(User $student): User
    {
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $student->id,
        ]);

        return $parent;
    }

    private function attempt(User $student): AiReciteAttempt
    {
        $assessment = MemorisationAssessment::query()->create([
            'user_id' => $student->id,
            'idempotency_key' => 'feedback-homework-'.$student->id,
            'surah_number' => 1,
            'start_ayah' => 1,
            'end_ayah' => 3,
            'assessment_type' => 'memorisation_detection',
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'recognition_data' => ['alignment' => ['word_results' => []]],
        ]);

        return AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'memorisation_assessment_id' => $assessment->id,
            'attempt_number' => 1,
            'accuracy_percent' => 80,
            'band' => 'mixed',
            'duration_ms' => 1200,
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
    }
}
