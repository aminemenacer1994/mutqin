<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\AiReciteAttempt;
use App\Models\Feedback;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherBetaSetting;
use App\Models\User;
use App\Support\DemoRecitationAudio;
use App\Support\TeacherBeta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesBetaTeachers;
use Tests\TestCase;

/**
 * Release-gate checks for the teacher-only private beta.
 * Uses the in-memory test database. External mail and storage are faked.
 */
class BetaReleaseRegressionTest extends TestCase
{
    use CreatesBetaTeachers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useBeta();
        Storage::fake('user_files');
    }

    public function test_registration_login_logout_password_reset_and_verification_gate(): void
    {
        $this->post('/register', [
            'name' => 'Gate Teacher',
            'email' => 'gate.teacher@school.test',
            'password' => 'Secret-pass-123',
            'password_confirmation' => 'Secret-pass-123',
            'account_role' => 'student',
        ])->assertRedirect(route('teacher.dashboard'));

        $teacher = User::query()->where('email', 'gate.teacher@school.test')->firstOrFail();
        $this->assertTrue($teacher->isTeacher());
        $this->assertFalse($teacher->isStudent());
        $this->assertNotNull($teacher->email_verified_at);
        $this->assertAuthenticatedAs($teacher);

        $this->getJson(route('api.teacher.overview'))->assertOk();
        // An API request switches the default guard inside this process. Production
        // boots a new process per request; reset it before the web logout.
        auth()->shouldUse('web');
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
        $this->get('/teacher')->assertRedirect(route('login'));
        $this->app['auth']->forgetGuards();
        $this->getJson(route('api.teacher.overview'))->assertUnauthorized();

        $this->post('/login', [
            'email' => 'gate.teacher@school.test',
            'password' => 'Secret-pass-123',
        ])->assertRedirect(route('teacher.dashboard'));
        $this->assertAuthenticatedAs($teacher);
        $this->post(route('logout'));

        $this->post(route('password.email'), ['email' => 'gate.teacher@school.test'])
            ->assertSessionHas('status');
        $token = Password::broker()->createToken($teacher);
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'gate.teacher@school.test',
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
        ])->assertRedirect(route('teacher.dashboard'));
        $this->assertTrue(Hash::check('brand-new-password', $teacher->fresh()->password));

        $this->post(route('logout'));
        $this->post('/login', [
            'email' => 'gate.teacher@school.test',
            'password' => 'brand-new-password',
        ])->assertRedirect(route('teacher.dashboard'));

        $this->post('/login', [
            'email' => '<script>alert(1)</script>@school.test',
            'password' => 'brand-new-password',
        ]);
        $this->get('/login')->assertDontSee('<script>alert(1)</script>', false);

        $this->requireEmailVerification();
        $unverified = $this->betaTeacher('unverified.teacher@school.test')['user'];
        $unverified->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($unverified->fresh())->get('/teacher')->assertRedirect(route('verification.notice'));

        $unverified->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($unverified->fresh())->get('/teacher')->assertOk();
    }

    public function test_beta_blocks_other_platforms_and_isolates_two_teachers(): void
    {
        [$owner, $ownerStudent, $group] = $this->classroom('owner.teacher@school.test', 'Owner Student');
        [$other, $otherStudent] = $this->classroom('other.teacher@school.test', 'Other Student');

        $this->actingAs($owner)->get('/memorisation')->assertNotFound();
        $this->actingAs($owner)->get('/parent')->assertNotFound();
        $this->actingAs($owner)->getJson('/api/me/assignments')->assertNotFound();
        $this->actingAs($owner)->getJson('/api/parent/shell')->assertNotFound();
        $this->actingAs($ownerStudent)->get('/memorisation')->assertRedirect(route('login'));
        $this->post('/login', [
            'email' => $ownerStudent->email,
            'password' => 'password',
        ])->assertRedirect(route('login'))->assertSessionHasErrors('email');
        $this->assertGuest();

        $assignment = $this->actingAs($owner)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'nazra',
            'recording_required' => false,
            'hifz_category' => 'sabqi',
            'student_id' => $ownerStudent->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 2,
            'feedback' => '<script>alert(1)</script>',
            'due_at' => today()->addDays(3)->toDateString(),
        ])->assertCreated();
        $assignment->assertHeader('content-type', 'application/json');
        $this->assertSame('<script>alert(1)</script>', $assignment->json('assignment.feedback'));
        $assignmentId = (int) $assignment->json('assignment.id');
        $recipientId = (int) $assignment->json('recipients.0.id');

        $plan = $this->actingAs($owner)->postJson(route('api.teacher.learning-plans.store'), [
            'student_id' => $ownerStudent->id,
            'title' => 'Owner plan',
            'cadence' => 'weekly',
            'activate' => true,
            'items' => [[
                'kind' => 'practice',
                'activity' => 'revision',
                'hifz_category' => 'manzil',
                'surah_number' => 1,
                'ayah_start' => 6,
                'ayah_end' => 7,
                'due_on' => today()->addDays(4)->toDateString(),
                'origin' => 'assigned',
            ]],
        ])->assertCreated();
        $planId = (int) $plan->json('plan.id');

        $this->actingAs($owner)->putJson(route('api.teacher.attendance.set', [$group, $ownerStudent]), [
            'date' => today()->toDateString(),
            'status' => 'present',
        ])->assertOk();

        $this->actingAs($owner)->postJson(route('api.teacher.students.messages.store', $ownerStudent), [
            'body' => 'Private note for the owner class only.',
        ])->assertCreated();

        $audio = $this->actingAs($owner)->post(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'revision',
            'recording_required' => false,
            'hifz_category' => 'sabaq',
            'student_id' => $ownerStudent->id,
            'surah_number' => 112,
            'ayah_start' => 1,
            'ayah_end' => 4,
            'due_at' => today()->addDays(2)->toDateString(),
            'instruction_audio' => UploadedFile::fake()->createWithContent('instruction.wav', DemoRecitationAudio::silentWavBytes(700)),
            'instruction_audio_duration_ms' => 700,
        ])->assertCreated();
        $audioUrl = (string) $audio->json('assignment.voice_instructions.instruction.url');
        $this->assertNotSame('', $audioUrl);

        foreach ([
            [fn () => $this->getJson(route('api.teacher.students.show', $ownerStudent)), 'student'],
            [fn () => $this->putJson(route('api.teacher.assignments.update', $assignmentId), $this->taskPayload($ownerStudent->id)), 'assignment update'],
            [fn () => $this->putJson(route('api.teacher.learning-plans.update', $planId), ['title' => 'Stolen plan']), 'plan'],
            [fn () => $this->putJson(route('api.teacher.attendance.set', [$group, $ownerStudent]), ['date' => today()->toDateString(), 'status' => 'absent']), 'attendance write'],
            [fn () => $this->getJson(route('api.teacher.students.messages', $ownerStudent)), 'messages'],
            [fn () => $this->get($audioUrl), 'audio'],
            [fn () => $this->postJson(route('api.teacher.assignment-recipients.approve', $recipientId)), 'approval'],
        ] as [$call, $label]) {
            $this->actingAs($other);
            $call()->assertNotFound("{$label} leaked across teachers");
        }

        $otherAssignments = $this->actingAs($other)->getJson(route('api.teacher.assignments'))->assertOk()->json('data');
        $this->assertNotContains($assignmentId, array_column(array_column($otherAssignments, 'assignment'), 'id'));
        $otherAttendance = $this->actingAs($other)->getJson(route('api.teacher.attendance'))->assertOk()->json();
        $this->assertNotContains($ownerStudent->id, array_column($otherAttendance['students'] ?? [], 'id'));

        $roster = $this->actingAs($other)->getJson(route('api.teacher.students'))->assertOk()->json('data');
        $this->assertSame([$otherStudent->id], array_column($roster, 'id'));
        $this->assertNotContains($ownerStudent->id, array_column($roster, 'id'));

        $ownerRoster = $this->actingAs($owner)->getJson(route('api.teacher.students'))->assertOk()->json('data');
        $this->assertContains($ownerStudent->id, array_column($ownerRoster, 'id'));
        $this->assertNotContains($otherStudent->id, array_column($ownerRoster, 'id'));

        $this->actingAs($owner)->get($audioUrl)->assertOk();
    }

    public function test_assignment_lifecycle_for_nazra_hifz_tajweed_and_revision(): void
    {
        [$teacher, $student, $group] = $this->classroom('lifecycle.teacher@school.test', 'Lifecycle Student');
        $second = $this->enrol($teacher, 'Second Student');

        $nazra = $this->storeTask($teacher, $student, 'nazra', 1, 1, 2, ['recording_required' => false]);
        $this->assertFalse($nazra['assignment']['recording_required']);
        $this->assertSame('practice', $nazra['assignment']['kind']);

        $hifz = $this->storeTask($teacher, $student, 'hifz', 1, 3, 4);
        $this->assertTrue($hifz['assignment']['recording_required']);
        $this->assertSame('ai_recite', $hifz['assignment']['kind']);

        $tajweed = $this->storeTask($teacher, $student, 'tajweed', 1, 5, 5, ['recording_required' => false]);
        $this->assertTrue($tajweed['assignment']['recording_required']);

        $revision = $this->storeTask($teacher, $student, 'revision', 1, 6, 7, ['recording_required' => false]);
        $this->assertFalse($revision['assignment']['recording_required']);
        $this->assertSame('practice', $revision['assignment']['kind']);

        $hifzRecipient = (int) $hifz['recipients'][0]['id'];
        $this->scoreAttempt($student, $hifzRecipient, 1, 3, 4, 80);
        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $hifzRecipient))->assertForbidden();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $hifzRecipient))
            ->assertUnprocessable();
        $this->actingAs($student)->postJson(route('api.teacher.assignment-recipients.approve', $hifzRecipient))
            ->assertForbidden();

        $nazraRecipient = (int) $nazra['recipients'][0]['id'];
        $other = $this->betaTeacher('lifecycle.other@school.test')['user'];
        $this->actingAs($other)->post(route('api.teacher.assignment-recipients.submission', $nazraRecipient))
            ->assertNotFound();
        $recordedNazra = $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.submission', $nazraRecipient))
            ->assertOk()
            ->assertJsonPath('recipient.status', AssignmentStatus::AwaitingConfirmation->value);
        $this->assertNotSame(AssignmentStatus::Completed->value, $recordedNazra->json('recipient.status'));
        $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.submission', $nazraRecipient))->assertOk();
        $this->assertSame(1, count(TeacherAssignmentRecipient::query()->findOrFail($nazraRecipient)->completion_evidence['submissions']));
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $nazraRecipient))
            ->assertOk()
            ->assertJsonPath('recipient.status', AssignmentStatus::Completed->value);
        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $nazraRecipient))->assertForbidden();

        $tajweedRecipient = (int) $tajweed['recipients'][0]['id'];
        $this->actingAs($student)->post(route('api.teacher.assignment-recipients.submission', $tajweedRecipient))
            ->assertForbidden();
        $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.submission', $tajweedRecipient))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('audio');
        $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.submission', $tajweedRecipient), [
            'audio' => UploadedFile::fake()->create('notes.php', 40, 'application/x-php'),
        ])->assertUnprocessable()->assertJsonValidationErrors('audio');
        Storage::fake('local');
        $recordedTajweed = $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.submission', $tajweedRecipient), [
            'audio' => UploadedFile::fake()->createWithContent('recitation.wav', DemoRecitationAudio::silentWavBytes(800)),
        ])->assertOk()->assertJsonPath('recipient.status', AssignmentStatus::AwaitingConfirmation->value);
        $this->assertNotSame(AssignmentStatus::Completed->value, $recordedTajweed->json('recipient.status'));
        $this->assertNotNull(AiReciteAttempt::query()->where('teacher_assignment_recipient_id', $tajweedRecipient)->whereNotNull('audio_path')->first());
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $tajweedRecipient))
            ->assertOk()
            ->assertJsonPath('recipient.status', AssignmentStatus::Completed->value);

        config(['mutqin.teacher_beta.enabled' => false]);

        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $hifzRecipient))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('audio');

        $attempt = AiReciteAttempt::query()->where('teacher_assignment_recipient_id', $hifzRecipient)->firstOrFail();
        $bytes = DemoRecitationAudio::silentWavBytes(800);
        Storage::disk('user_files')->put('hifz.wav', $bytes);
        $attempt->forceFill([
            'audio_disk' => 'user_files',
            'audio_path' => 'hifz.wav',
            'audio_mime' => 'audio/wav',
            'audio_bytes' => strlen($bytes),
            'audio_duration_ms' => 800,
            'audio_expires_at' => now()->addDay(),
        ])->save();

        $submitted = $this->actingAs($student)->postJson(route('api.me.assignments.complete', $hifzRecipient))->assertOk();
        $submittedRow = collect($submitted->json('assignments'))->firstWhere('id', $hifzRecipient);
        $this->assertNotNull($submittedRow);
        $this->assertSame(AssignmentStatus::AwaitingConfirmation->value, $submittedRow['status']);
        $this->assertNotSame(AssignmentStatus::Completed->value, $submittedRow['status']);
        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $hifzRecipient))->assertOk();
        $this->assertSame(1, count(TeacherAssignmentRecipient::query()->findOrFail($hifzRecipient)->completion_evidence['submissions']));

        $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.notes.store', $hifzRecipient), [
            'body' => 'Lengthen the madd.',
            'audio' => UploadedFile::fake()->createWithContent('feedback.wav', DemoRecitationAudio::silentWavBytes(600)),
            'duration_ms' => 600,
        ])->assertCreated();
        $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.notes.store', $hifzRecipient), [
            'body' => 'This file is not audio.',
            'audio' => UploadedFile::fake()->create('notes.php', 40, 'application/x-php'),
            'duration_ms' => 600,
        ])->assertUnprocessable()->assertJsonValidationErrors('audio');

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.correction', $hifzRecipient), [
            'note' => 'Record the passage again.',
        ])->assertOk()->assertJsonPath('recipient.review_state', 'needs_correction');
        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $hifzRecipient))->assertUnprocessable();
        $this->scoreAttempt($student, $hifzRecipient, 2, 3, 4, 92);
        $resubmittedAttempt = AiReciteAttempt::query()->where('teacher_assignment_recipient_id', $hifzRecipient)->where('attempt_number', 2)->firstOrFail();
        $resubmittedAttempt->forceFill([
            'audio_disk' => 'user_files',
            'audio_path' => 'hifz.wav',
            'audio_mime' => 'audio/wav',
            'audio_bytes' => strlen($bytes),
            'audio_duration_ms' => 800,
            'audio_expires_at' => now()->addDay(),
        ])->save();
        $resubmitted = $this->actingAs($student)->postJson(route('api.me.assignments.complete', $hifzRecipient))->assertOk();
        $resubmittedRow = collect($resubmitted->json('assignments'))->firstWhere('id', $hifzRecipient);
        $this->assertSame('submitted', $resubmittedRow['review_state'] ?? null);

        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $hifzRecipient))
            ->assertOk()
            ->assertJsonPath('recipient.status', AssignmentStatus::Completed->value);
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.correction', $hifzRecipient))
            ->assertUnprocessable();

        $reopen = $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.reopen', $hifzRecipient), [
            'note' => 'One more recording.',
            'review_version' => 2,
            'client_request_id' => (string) Str::uuid(),
        ])->assertOk();
        $this->assertSame('needs_correction', $reopen->json('recipient.review_state'));
        $this->assertNull($reopen->json('recipient.completed_at'));

        $editable = $this->storeTask($teacher, $student, 'nazra', 2, 1, 2, ['recording_required' => false]);
        $editableId = (int) $editable['assignment']['id'];
        $extended = today()->addDays(9)->toDateString();
        $updated = $this->actingAs($teacher)->putJson(route('api.teacher.assignments.update', $editableId), $this->taskPayload($student->id, [
            'activity' => 'nazra',
            'recording_required' => false,
            'surah_number' => 2,
            'ayah_start' => 1,
            'ayah_end' => 2,
            'due_at' => $extended,
            'feedback' => 'Read before memorising.',
        ]))->assertOk();
        $this->assertStringContainsString($extended, (string) $updated->json('assignment.due_at'));
        $this->actingAs($student)->postJson(route('api.me.assignments.start', $editable['recipients'][0]['id']))->assertOk();
        $this->actingAs($teacher)->putJson(route('api.teacher.assignments.update', $editableId), $this->taskPayload($student->id, [
            'activity' => 'nazra',
            'surah_number' => 2,
            'ayah_start' => 1,
            'ayah_end' => 2,
            'due_at' => today()->addDays(12)->toDateString(),
        ]))->assertUnprocessable();

        $groupTask = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'revision',
            'recording_required' => false,
            'hifz_category' => 'manzil',
            'learning_group_id' => $group->id,
            'surah_number' => 113,
            'ayah_start' => 1,
            'ayah_end' => 5,
            'due_at' => today()->addDays(2)->toDateString(),
        ])->assertCreated()->json();
        $this->assertCount(2, $groupTask['recipients']);
        $this->assertEqualsCanonicalizing(
            [$student->id, $second->id],
            array_column($groupTask['recipients'], 'student_id'),
        );

        $overdue = $this->storeTask($teacher, $student, 'revision', 114, 1, 6, [
            'recording_required' => false,
            'hifz_category' => 'manzil',
            'due_at' => today()->subDay()->toDateString(),
        ]);
        $this->assertTrue($overdue['recipients'][0]['task_overdue_overlay'] ?? $overdue['recipients'][0]['overdue'] ?? false);
        cache()->flush();
        $attention = $this->actingAs($teacher)->getJson(route('api.teacher.students', ['attention' => '1']))->assertOk()->json('data');
        $this->assertContains($student->id, array_column($attention, 'id'));
    }

    public function test_overdue_homework_is_counted_on_the_overview(): void
    {
        [$teacher, $student] = $this->classroom('overdue.teacher@school.test', 'Overdue Student');
        $this->storeTask($teacher, $student, 'hifz', 1, 1, 2, [
            'due_at' => today()->subDay()->toDateString(),
        ]);
        cache()->flush();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $overview = $this->actingAs($teacher)->getJson(route('api.teacher.overview'))->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        $overview->assertJsonPath('kpis.needs_attention', 1);
        $this->assertLessThan(180, $queries, 'Teacher overview issued '.$queries.' queries for one overdue student.');
    }

    public function test_sample_students_stay_inside_the_owning_classroom_and_real_import_stays_locked(): void
    {
        $owner = $this->betaTeacher('sample.owner@school.test')['user'];
        $this->actingAs($owner)->get('/teacher')->assertOk();
        $samples = User::query()->where('email', 'like', '%@students.beta.mutqin.test')->pluck('id');
        $this->assertCount(10, $samples);

        $other = $this->betaTeacher('sample.other@school.test')['user'];
        $visible = $this->actingAs($other)->getJson(route('api.teacher.students'))->assertOk()->json('data');
        $this->assertSame([], array_values(array_intersect($samples->all(), array_column($visible, 'id'))));

        $sample = User::query()->where('email', 'like', '%@students.beta.mutqin.test')->firstOrFail();
        $this->actingAs($sample)->get('/memorisation')->assertRedirect(route('login'));
        $this->actingAs($owner)->getJson(route('api.teacher.students.show', $sample))->assertOk();
        $this->actingAs($other)->getJson(route('api.teacher.students.show', $sample))->assertNotFound();

        $group = LearningGroup::query()->where('organisation_id', $owner->organisation_id)->firstOrFail();
        $this->actingAs($owner)->postJson(route('api.teacher.groups.imports.store', $group), [
            'files' => [UploadedFile::fake()->createWithContent('roster.csv', "email,name\nsara@example.test,Sara Ahmed\n")],
        ])->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->assertDatabaseMissing('users', ['email' => 'sara@example.test']);
        $this->assertFalse(TeacherBeta::realStudentImportsEnabled());
    }

    public function test_mutqin_ai_and_localhost_beta_hosts_split_homework_and_import_rules(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'app.url' => 'https://mutqin.ai',
            'mutqin.teacher_features_enabled' => true,
            'mutqin.learner_teacher_section_enabled' => true,
        ]);
        URL::forceRootUrl('https://mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'mutqin.ai']);

        $this->assertFalse(TeacherBeta::enforced());

        [$teacher, $student, $group] = $this->classroom('host.public.teacher@school.test', 'Host Public Student');
        $nazra = $this->storeTask($teacher, $student, 'nazra', 1, 1, 2, ['recording_required' => false]);
        $recipientId = (int) $nazra['recipients'][0]['id'];

        $this->actingAs($teacher)->postJson(route('api.teacher.groups.imports.store', $group), [
            'files' => [UploadedFile::fake()->createWithContent('roster.csv', "email,name\nmutqin.import@example.test,Mutqin Import\n")],
        ])->assertCreated();

        $learnerComplete = $this->actingAs($student)->postJson(route('api.me.assignments.complete', $recipientId));
        $this->assertNotSame(403, $learnerComplete->status(), 'mutqin.ai must not apply beta learner blocks');

        config([
            'mutqin.teacher_beta.host' => '127.0.0.1',
            'app.url' => 'http://127.0.0.1:8126',
        ]);
        URL::forceRootUrl('http://127.0.0.1:8126');
        $this->withServerVariables(['HTTP_HOST' => '127.0.0.1', 'SERVER_NAME' => '127.0.0.1']);

        $this->assertTrue(TeacherBeta::enforced(Request::create('http://127.0.0.1:8126/teacher')));

        [$localTeacher, $localStudent, $localGroup] = $this->classroom('host.local.teacher@school.test', 'Host Local Student');
        $localNazra = $this->storeTask($localTeacher, $localStudent, 'nazra', 1, 3, 4, ['recording_required' => false]);
        $localRecipientId = (int) $localNazra['recipients'][0]['id'];

        $this->actingAs($localStudent)->postJson(route('api.me.assignments.complete', $localRecipientId))->assertForbidden();
        $this->actingAs($localTeacher)->postJson(route('api.teacher.groups.imports.store', $localGroup), [
            'files' => [UploadedFile::fake()->createWithContent('roster.csv', "email,name\nblocked@example.test,Blocked\n")],
        ])->assertUnprocessable()->assertJsonValidationErrors('files');

        $recorded = $this->actingAs($localTeacher)->post(route('api.teacher.assignment-recipients.submission', $localRecipientId))
            ->assertOk()
            ->assertJsonPath('recipient.status', AssignmentStatus::AwaitingConfirmation->value);
        $this->assertNotSame(AssignmentStatus::Completed->value, $recorded->json('recipient.status'));

        $this->actingAs($localTeacher)->postJson(route('api.teacher.assignment-recipients.approve', $localRecipientId))
            ->assertOk()
            ->assertJsonPath('recipient.status', AssignmentStatus::Completed->value);
    }

    public function test_feedback_validation_rate_limit_and_teacher_cap_behaviour(): void
    {
        $teacher = $this->betaTeacher('feedback.teacher@school.test')['user'];

        $this->actingAs($teacher)->postJson('/api/feedback', [
            'type' => 'bug',
            'message' => 'The attendance date picker overlaps the save button on a phone.',
            'context' => ['route' => '/teacher?view=attendance', 'theme' => 'dark'],
        ])->assertCreated()->assertJsonPath('data.status', 'new');
        $this->assertDatabaseHas('feedbacks', [
            'user_id' => $teacher->id,
            'type' => 'bug',
            'status' => 'new',
        ]);

        $this->actingAs($teacher)->postJson('/api/feedback', [
            'type' => 'bug',
            'message' => 'no',
            'user_id' => 1,
            'status' => 'resolved',
        ])->assertUnprocessable();
        $this->assertSame(1, Feedback::query()->where('user_id', $teacher->id)->count());

        $limited = null;
        for ($i = 0; $i < 12; $i++) {
            $limited = $this->actingAs($teacher)->postJson('/api/feedback', [
                'type' => 'suggestion',
                'message' => 'Rate limit probe '.$i.' for the beta feedback form.',
            ]);
            if ($limited->status() === 429) {
                break;
            }
        }
        $this->assertSame(429, $limited->status());

        auth()->shouldUse('web');
        $this->post(route('logout'));
        config(['mutqin.teacher_beta.max_teachers' => 1]);
        TeacherBetaSetting::query()->create(['max_teachers' => 1, 'active' => true]);
        $this->post('/register', [
            'name' => 'Second Open Teacher',
            'email' => 'second.open@school.test',
            'password' => 'Secret-pass-123',
            'password_confirmation' => 'Secret-pass-123',
        ])->assertSessionHasErrors('email');
        $this->assertDatabaseMissing('users', ['email' => 'second.open@school.test']);
    }

    private function useBeta(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'app.url' => 'https://beta.mutqin.ai',
            'mutqin.teacher_features_enabled' => true,
            'mutqin.learner_teacher_section_enabled' => true,
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'beta.mutqin.ai']);
    }

    /**
     * @return array{0: User, 1: User, 2: LearningGroup}
     */
    private function classroom(string $email, string $studentName): array
    {
        $teacher = $this->betaTeacher($email)['user']->fresh();
        $student = $this->enrol($teacher, $studentName);
        $group = LearningGroup::query()->where('organisation_id', $teacher->organisation_id)->firstOrFail();

        return [$teacher, $student, $group];
    }

    private function enrol(User $teacher, string $name): User
    {
        $student = User::factory()->create([
            'name' => $name,
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $teacher->organisation_id,
        ]);
        $group = LearningGroup::query()->where('organisation_id', $teacher->organisation_id)->firstOrFail();
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $student->id,
            'membership_role' => MembershipRole::Student->value,
            'status' => MembershipStatus::Approved->value,
            'analytics_consent_status' => AnalyticsConsentStatus::Granted->value,
            'analytics_consent_version' => GroupMembership::ANALYTICS_CONSENT_VERSION,
            'analytics_consent_user_id' => $student->id,
        ]);

        return $student;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function storeTask(User $teacher, User $student, string $activity, int $surah, int $start, int $end, array $extra = []): array
    {
        return $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), array_merge([
            'kind' => 'practice',
            'activity' => $activity,
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => $surah,
            'ayah_start' => $start,
            'ayah_end' => $end,
            'due_at' => today()->addDays(4)->toDateString(),
        ], $extra))->assertCreated()->json();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function taskPayload(int $studentId, array $extra = []): array
    {
        return array_merge([
            'kind' => 'practice',
            'activity' => 'nazra',
            'recording_required' => false,
            'hifz_category' => 'sabqi',
            'student_id' => $studentId,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 2,
            'due_at' => today()->addDays(3)->toDateString(),
        ], $extra);
    }

    private function scoreAttempt(User $student, int $recipientId, int $number, int $start, int $end, int $accuracy): void
    {
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipientId,
            'attempt_number' => $number,
            'accuracy_percent' => $accuracy,
            'band' => 'mixed',
            'ayah_range' => ['surah' => 1, 'from' => $start, 'to' => $end],
        ]);
    }
}
