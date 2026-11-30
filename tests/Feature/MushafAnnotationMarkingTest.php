<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentKind;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\ParentGuardianPermission;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\MushafAnnotation;
use App\Models\Organisation;
use App\Models\ParentStudentLink;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Support\DemoRecitationAudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MushafAnnotationMarkingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_teacher_can_store_and_list_manual_mushaf_annotation(): void
    {
        [$teacher, $student] = $this->classroom();

        $this->actingAs($teacher)->postJson(route('api.teacher.students.mushaf-annotations.store', $student), [
            'context_type' => 'manual_live',
            'context_id' => 0,
            'surah' => 1,
            'ayah' => 4,
            'word_index' => 2,
            'category' => 'memorisation',
            'guidance' => 'Review this word.',
            'publish' => true,
        ])->assertCreated()
            ->assertJsonPath('category', 'memorisation')
            ->assertJsonPath('is_published', true);

        $this->actingAs($teacher)->getJson(route('api.teacher.students.mushaf-annotations.index', [
            'student' => $student,
            'context_type' => 'manual_live',
            'context_id' => 0,
        ]))->assertOk()
            ->assertJsonCount(1, 'annotations')
            ->assertJsonPath('annotations.0.guidance', 'Review this word.');
    }

    public function test_lesson_marks_stay_on_that_lesson(): void
    {
        [$teacher, $student] = $this->classroom();

        $this->actingAs($teacher)->postJson(route('api.teacher.students.mushaf-annotations.store', $student), [
            'context_type' => 'teacher_lesson',
            'context_id' => 15,
            'surah' => 113,
            'ayah' => 1,
            'word_index' => 0,
            'letter_index' => 0,
            'letter_text' => 'قُ',
            'category' => 'tajweed',
            'guidance' => 'Hold the qaf.',
            'publish' => true,
        ])->assertCreated()
            ->assertJsonPath('context_type', 'teacher_lesson')
            ->assertJsonPath('context_id', 15)
            ->assertJsonPath('letter_text', 'قُ');

        $this->actingAs($teacher)->getJson(route('api.teacher.students.mushaf-annotations.index', [
            'student' => $student,
            'context_type' => 'manual_live',
            'context_id' => 0,
        ]))->assertOk()->assertJsonCount(0, 'annotations');

        $this->actingAs($teacher)->getJson(route('api.teacher.students.mushaf-annotations.index', [
            'student' => $student,
            'context_type' => 'teacher_lesson',
            'context_id' => 15,
        ]))->assertOk()->assertJsonCount(1, 'annotations');
    }

    public function test_published_mushaf_audio_stays_with_the_teacher_student_and_linked_parent(): void
    {
        Storage::fake('user_files');
        $this->enableParentFeatures();
        [$teacher, $student] = $this->classroom();
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        $assignmentsOnly = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        $stranger = User::factory()->create(['account_role' => AccountRole::Student->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $student->id,
            'permissions' => [ParentGuardianPermission::ViewProgress->value],
        ]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $assignmentsOnly->id,
            'student_user_id' => $student->id,
            'permissions' => [ParentGuardianPermission::ViewAssignments->value],
        ]);

        $published = $this->actingAs($teacher)->post(route('api.teacher.students.mushaf-annotations.store', $student), [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 2,
            'word_index' => 1,
            'letter_index' => 0,
            'letter_text' => 'م',
            'category' => 'tajweed',
            'guidance' => 'Lengthen the madd.',
            'publish' => true,
            'audio' => UploadedFile::fake()->createWithContent('note.wav', DemoRecitationAudio::silentWavBytes(400)),
            'duration_ms' => 400,
        ], ['Accept' => 'application/json'])->assertCreated();
        $draft = $this->actingAs($teacher)->post(route('api.teacher.students.mushaf-annotations.store', $student), [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 3,
            'word_index' => 0,
            'category' => 'memorisation',
            'guidance' => 'Still drafting.',
            'publish' => false,
            'audio' => UploadedFile::fake()->createWithContent('draft.wav', DemoRecitationAudio::silentWavBytes(400)),
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->actingAs($teacher)->post(route('api.teacher.students.mushaf-annotations.store', $student), [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 4,
            'word_index' => 0,
            'category' => 'fluency',
            'publish' => true,
            'audio' => UploadedFile::fake()->createWithContent('notes.bin', 'not-audio'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $publishedUrl = $published->json('audio.url');
        $draftUrl = $draft->json('audio.url');
        $this->assertNotEmpty($publishedUrl);
        $this->assertNotEmpty($draftUrl);
        $this->assertSame(2, MushafAnnotation::query()->count());

        $this->actingAs($teacher)->get($publishedUrl)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($student)->get($publishedUrl)->assertOk();
        $this->actingAs($parent)->get($publishedUrl)->assertOk();
        $this->actingAs($assignmentsOnly)->get($publishedUrl)->assertNotFound();
        $this->actingAs($stranger)->get($publishedUrl)->assertNotFound();
        $this->actingAs($student)->get($draftUrl)->assertNotFound();
        $this->actingAs($parent)->get($draftUrl)->assertNotFound();
        $this->actingAs($teacher)->get($draftUrl)->assertOk();

        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $teacher->organisation_id,
            'kind' => AssignmentKind::Practice->value,
            'activity' => 'hifz',
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
        ]);
        $recipient = TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $student->id,
            'status' => AssignmentStatus::Pending->value,
        ]);
        MushafAnnotation::query()->forceCreate([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'context_type' => 'manual_live',
            'context_id' => 0,
            'surah_number' => 1,
            'ayah_number' => 7,
            'word_index' => 0,
            'granularity' => 'word',
            'category' => 'other',
            'guidance' => 'Outside the passage.',
            'is_published' => true,
            'is_draft' => false,
        ]);

        $row = $this->actingAs($student)->getJson(route('api.me.assignments.show', $recipient))
            ->assertOk()
            ->json('assignment');
        $this->assertCount(1, $row['mushaf_annotations']);
        $this->assertSame('tajweed', $row['mushaf_annotations'][0]['category']);
        $this->assertSame('Lengthen the madd.', $row['mushaf_annotations'][0]['guidance']);
        $this->assertSame(0, $row['mushaf_annotations'][0]['letter_index']);
        $this->assertSame('م', $row['mushaf_annotations'][0]['letter_text']);
        $this->assertTrue($row['mushaf_annotations'][0]['audio']['available']);

        $this->actingAs($teacher)->post(route('api.teacher.students.mushaf-annotations.store', $student), [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 4,
            'word_index' => 0,
            'letter_index' => 1,
            'granularity' => 'word',
            'category' => 'fluency',
            'guidance' => 'Missing the letter itself.',
            'publish' => true,
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $ayahOnly = $this->actingAs($teacher)->post(route('api.teacher.students.mushaf-annotations.store', $student), [
            'context_type' => 'manual_live',
            'surah' => 1,
            'ayah' => 5,
            'granularity' => 'ayah',
            'letter_index' => 0,
            'letter_text' => 'ب',
            'category' => 'fluency',
            'guidance' => 'The whole ayah.',
            'publish' => true,
        ], ['Accept' => 'application/json'])->assertCreated();
        $this->assertNull($ayahOnly->json('letter_index'));
        $this->assertNull($ayahOnly->json('letter_text'));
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