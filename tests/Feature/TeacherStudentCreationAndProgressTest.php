<?php

namespace Tests\Feature;

use App\Enums\AssignmentStatus;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\User;
use App\Support\TeacherOverviewCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesBetaTeachers;
use Tests\TestCase;

class TeacherStudentCreationAndProgressTest extends TestCase
{
    use CreatesBetaTeachers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.teacher_beta.real_student_imports' => false,
            'app.url' => 'https://beta.mutqin.ai',
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'beta.mutqin.ai']);
    }

    public function test_name_only_student_is_created_once_and_appears_on_the_roster(): void
    {
        $teacher = $this->betaTeacher('roster.teacher@school.test')['user'];
        $requestId = (string) Str::uuid();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'Yusuf Ali',
            'request_id' => $requestId,
        ])->assertCreated()
            ->assertJsonPath('created', true)
            ->assertJsonPath('student.name', 'Yusuf Ali');

        $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'Yusuf Ali',
            'request_id' => $requestId,
        ])->assertOk()
            ->assertJsonPath('student.id', $created->json('student.id'));

        $this->assertSame(1, User::query()->where('name', 'Yusuf Ali')->count());

        $this->actingAs($teacher)->getJson(route('api.teacher.students'))
            ->assertOk()
            ->assertJsonFragment(['name' => 'Yusuf Ali']);

        $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'Yusuf Ali',
            'request_id' => (string) Str::uuid(),
        ])->assertStatus(422);

        $this->assertSame(1, User::query()->where('name', 'Yusuf Ali')->count());
    }

    public function test_beta_rejects_a_real_email_and_explains_a_student_limit(): void
    {
        $teacher = $this->betaTeacher('limit.teacher@school.test')['user'];

        $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'Real Email',
            'email' => 'real.student@school.test',
            'request_id' => (string) Str::uuid(),
        ])->assertStatus(422);

        $this->assertDatabaseMissing('users', ['email' => 'real.student@school.test']);

        config(['mutqin.teacher_max_students' => 1]);
        $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'First Seat',
            'request_id' => (string) Str::uuid(),
        ])->assertCreated();

        $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'Second Seat',
            'request_id' => (string) Str::uuid(),
        ])->assertStatus(422)
            ->assertJsonFragment(['This classroom can hold 1 students. Archive a student before adding another.']);
    }

    public function test_name_only_student_can_be_created_on_the_public_host(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => false,
            'app.url' => 'https://mutqin.ai',
        ]);
        URL::forceRootUrl('https://mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'mutqin.ai']);

        $teacher = $this->betaTeacher('public.teacher@school.test')['user'];
        $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'Public Host Student',
            'request_id' => (string) Str::uuid(),
        ])->assertCreated()
            ->assertJsonPath('student.name', 'Public Host Student');
    }

    public function test_teachers_cannot_see_each_others_students(): void
    {
        $owner = $this->betaTeacher('owner.isolation@school.test')['user'];
        $other = $this->betaTeacher('other.isolation@school.test')['user'];

        $this->actingAs($owner)->postJson(route('api.teacher.students.store'), [
            'name' => 'Owner Only Student',
            'request_id' => (string) Str::uuid(),
        ])->assertCreated();

        $this->actingAs($other)->getJson(route('api.teacher.students'))
            ->assertOk()
            ->assertJsonMissing(['name' => 'Owner Only Student']);
    }

    public function test_class_progress_uses_the_latest_teacher_judgement_and_filters_students(): void
    {
        $teacher = $this->betaTeacher('progress.teacher@school.test')['user'];
        $improving = $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'Improving Student',
            'request_id' => (string) Str::uuid(),
        ])->assertCreated()->json('student.id');
        $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'Unassessed Student',
            'request_id' => (string) Str::uuid(),
        ])->assertCreated();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'nazra',
            'hifz_category' => 'sabaq',
            'student_id' => $improving,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 2,
            'due_at' => today()->addDays(3)->toDateString(),
            'recording_required' => false,
        ])->assertCreated()->json();
        $recipient = TeacherAssignmentRecipient::query()->findOrFail($created['recipients'][0]['id']);
        $recipient->forceFill([
            'status' => AssignmentStatus::AwaitingConfirmation->value,
            'started_at' => now(),
            'student_completed_at' => now(),
        ])->save();

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $recipient), [
            'student_progress' => 'improving',
        ])->assertOk()
            ->assertJsonPath('recipient.student_progress_assessment.status', 'improving');

        TeacherOverviewCache::forget((int) $teacher->id);
        Cache::flush();

        $overview = $this->actingAs($teacher)->getJson(route('api.teacher.overview', ['days' => 30]))
            ->assertOk()
            ->json('class_progress');
        $this->assertSame(1, $overview['improving']);
        $this->assertSame(0, $overview['on_track']);
        $this->assertSame(0, $overview['requires_support']);
        $this->assertSame(1, $overview['not_assessed']);

        $filtered = $this->actingAs($teacher)->getJson(route('api.teacher.students', [
            'progress_judgement' => 'improving',
            'days' => 30,
        ]))->assertOk()->json('data');
        $this->assertSame(['Improving Student'], array_column($filtered, 'name'));
    }

    public function test_teacher_cannot_complete_homework_that_still_needs_a_recording(): void
    {
        $teacher = $this->betaTeacher('recording.teacher@school.test')['user'];
        $studentId = $this->actingAs($teacher)->postJson(route('api.teacher.students.store'), [
            'name' => 'Recording Student',
            'request_id' => (string) Str::uuid(),
        ])->assertCreated()->json('student.id');

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'hifz',
            'hifz_category' => 'sabaq',
            'student_id' => $studentId,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 1,
            'due_at' => today()->addDays(2)->toDateString(),
            'recording_required' => true,
        ])->assertCreated()->json();
        $recipient = TeacherAssignmentRecipient::query()->findOrFail($created['recipients'][0]['id']);
        $recipient->forceFill([
            'status' => AssignmentStatus::AwaitingConfirmation->value,
            'started_at' => now(),
            'student_completed_at' => now(),
        ])->save();

        $student = User::query()->findOrFail($studentId);
        $this->actingAs($student)->postJson(route('api.teacher.assignment-recipients.approve', $recipient))
            ->assertForbidden();

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $recipient))
            ->assertStatus(422)
            ->assertJsonFragment(['Submit a recording before completing this task.']);

        $this->assertNotSame(
            AssignmentStatus::Completed,
            $recipient->fresh()->status,
        );
        $this->assertTrue((bool) TeacherAssignment::query()->findOrFail($recipient->teacher_assignment_id)->recording_required);
    }
}
