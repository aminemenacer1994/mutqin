<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\AssignmentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Enums\TeacherNoteKind;
use App\Models\AiReciteAttempt;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\LearningPlan;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationPracticePlan;
use App\Models\MemorisationWeakSpot;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\ParentStudentLink;
use App\Models\RevisionReminder;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherAttendanceRecord;
use App\Models\TeacherNote;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Organisations\GroupMembershipService;
use App\Services\RevisionReminders\RevisionReminderSyncService;
use App\Services\Teacher\TeacherAssignmentService;
use App\Support\DemoRecitationAudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TeacherDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_submitted_work_keeps_an_active_student_in_the_attention_queue_until_reviewed(): void
    {
        [$teacher, $student] = $this->classroom();
        UserSession::query()->create([
            'user_id' => $student->id,
            'surah_number' => 1,
            'ayah_number' => 1,
            'status' => 'completed',
            'last_activity_at' => now(),
        ]);
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();
        $recipient = TeacherAssignmentRecipient::query()->findOrFail($created['recipients'][0]['id']);
        $recipient->forceFill([
            'status' => AssignmentStatus::AwaitingConfirmation,
            'student_completed_at' => now(),
        ])->save();
        cache()->flush();

        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))
            ->assertOk()->assertJsonPath('kpis.needs_attention', 1);
        $this->actingAs($teacher)->getJson(route('api.teacher.students', ['attention' => '1']))
            ->assertOk()->assertJsonPath('data.0.id', $student->id)
            ->assertJsonPath('data.0.assignments.awaiting_confirmation', 1);

        $recipient->forceFill(['status' => AssignmentStatus::Completed, 'completed_at' => now()])->save();
        cache()->flush();
        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))
            ->assertOk()->assertJsonPath('kpis.needs_attention', 0);
    }

    public function test_teacher_can_assess_recitation_separately_from_ai_score(): void
    {
        [$teacher, $student, $hidden] = $this->classroom();
        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'attempt_number' => 1,
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 7],
            'accuracy_percent' => 84,
            'band' => 'mixed',
        ]);

        $beforeAssessment = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student]))
            ->assertOk()
            ->json('payload.metrics.recommendation');
        $this->assertSame('insufficient_data', $beforeAssessment['type']);
        $this->assertFalse($beforeAssessment['ai_word_match_is_tajweed']);

        $this->actingAs($teacher)->putJson(route('api.teacher.students.attempts.assess', [$hidden, $attempt]), [
            'tajweed_score' => 4,
        ])->assertNotFound();
        $this->actingAs($teacher)->putJson(route('api.teacher.students.attempts.assess', [$student, $attempt]), [
            'tajweed_score' => 6,
        ])->assertUnprocessable();
        $this->actingAs($teacher)->putJson(route('api.teacher.students.attempts.assess', [$student, $attempt]), [
            'tajweed_score' => 4,
            'annotation' => 'Review madd length.',
        ])->assertOk()->assertJsonPath('assessment.score', 4);

        $profile = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'ai']))->assertOk()->json();
        $this->assertSame(84, $profile['payload']['attempts'][0]['accuracy_percent']);
        $this->assertSame(4, $profile['payload']['attempts'][0]['teacher_assessment']['score']);
        $this->assertSame('Review madd length.', $profile['payload']['attempts'][0]['teacher_assessment']['annotation']);
        $recommendation = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student]))
            ->assertOk()
            ->json('payload.metrics.recommendation');
        $this->assertSame('ready_next', $recommendation['type']);
        $this->assertTrue($recommendation['requires_teacher_approval']);
    }

    public function test_progress_report_is_scoped_to_student_and_period(): void
    {
        [$teacher, $student, $hidden] = $this->classroom();
        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'attempt_number' => 1,
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 7],
            'accuracy_percent' => 80,
            'band' => 'mixed',
        ]);
        $this->actingAs($teacher)->putJson(route('api.teacher.students.attempts.assess', [$student, $attempt]), [
            'tajweed_score' => 3,
        ])->assertOk();
        $this->actingAs($teacher)->getJson(route('api.teacher.students.report', $hidden))->assertNotFound();
        $summary = $this->actingAs($teacher)->getJson(route('api.teacher.students.report', $student))->assertOk()->json();
        $this->assertSame(1, $summary['scored_checks']);
        $this->assertSame(80, $summary['ai_word_match_average']);
        $this->assertSame(3, $summary['teacher_tajweed_average']);
        $this->actingAs($teacher)->getJson(route('api.teacher.students.report', ['student' => $student, 'from' => now()->addDay()->toDateString()]))
            ->assertOk()->assertJsonPath('scored_checks', 0)->assertJsonPath('teacher_tajweed_average', null);
    }

    public function test_student_and_teacher_can_use_a_general_message_thread(): void
    {
        [$teacher, $student, $hidden] = $this->classroom();
        $this->actingAs($teacher)->postJson(route('api.teacher.students.messages.store', $hidden), ['body' => 'Private'])->assertNotFound();
        $this->actingAs($teacher)->postJson(route('api.teacher.students.messages.store', $student), ['body' => 'Please practise slowly.'])->assertCreated();
        $this->actingAs($student)->postJson(route('api.me.teachers.messages.store', $teacher), ['body' => 'I will.'])->assertCreated();

        $messages = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'messages']))->assertOk()->json('payload.messages');
        $this->assertSame(['teacher', 'student'], array_column($messages, 'sender'));
        $this->assertSame(['Please practise slowly.', 'I will.'], array_column($messages, 'body'));
    }

    public function test_teacher_can_send_direct_message_voice_note(): void
    {
        Storage::fake('user_files');
        [$teacher, $student] = $this->classroom();

        $message = $this->actingAs($teacher)->postJson(route('api.teacher.students.messages.store', $student), [
            'body' => 'Listen to this note.',
            'audio' => UploadedFile::fake()->createWithContent(
                'voice.wav',
                DemoRecitationAudio::silentWavBytes(800),
            ),
            'duration_ms' => 800,
        ])->assertCreated()
            ->assertJsonPath('message.audio.available', true)
            ->assertJsonPath('message.audio.duration_ms', 800)
            ->json('message');

        $this->actingAs($teacher)
            ->get($message['audio']['url'])
            ->assertOk()
            ->assertHeader('content-type', 'audio/wav');
    }

    public function test_general_messages_are_idempotent_and_track_unread_and_read_state(): void
    {
        [$teacher, $student, $hidden] = $this->classroom();
        $clientMessageId = '4ed40d18-cacc-4b75-903f-bf399d558f98';

        $first = $this->actingAs($teacher)->postJson(route('api.teacher.students.messages.store', $student), [
            'body' => 'Please review ayah four.',
            'client_message_id' => $clientMessageId,
        ])->assertCreated()->assertJsonPath('message.delivery_status', 'sent')->json('message');
        $second = $this->actingAs($teacher)->postJson(route('api.teacher.students.messages.store', $student), [
            'body' => 'Please review ayah four.',
            'client_message_id' => $clientMessageId,
        ])->assertCreated()->json('message');

        $this->assertSame($first['id'], $second['id']);
        $this->assertSame(1, TeacherNote::query()->where('client_message_id', $clientMessageId)->count());

        $supportThread = collect($this->actingAs($student)
            ->getJson(route('api.me.support'))
            ->assertOk()
            ->json('direct_threads'))
            ->firstWhere('teacher_id', $teacher->id);
        $this->assertSame(['Morning Halaqa'], $supportThread['class_names']);
        $this->assertSame($teacher->organisation->name, $supportThread['institution_name']);
        $this->assertTrue($supportThread['messages'][0]['unread']);

        $studentThread = $this->actingAs($student)
            ->getJson(route('api.me.teachers.messages.index', $teacher))
            ->assertOk()
            ->json('messages');
        $this->assertFalse($studentThread[0]['unread']);
        $this->assertSame('read', $studentThread[0]['delivery_status']);

        $studentThreadAgain = $this->actingAs($student)
            ->getJson(route('api.me.teachers.messages.index', $teacher))
            ->assertOk()
            ->json('messages');
        $this->assertFalse($studentThreadAgain[0]['unread']);
        $this->assertSame('read', $studentThreadAgain[0]['delivery_status']);

        $teacherThread = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.messages', $student))
            ->assertOk()
            ->json('messages');
        $this->assertSame('read', $teacherThread[0]['delivery_status']);
        $this->actingAs($teacher)->getJson(route('api.teacher.students.messages', $hidden))->assertNotFound();

        $studentMessageId = 'ae920a0d-f5b2-4426-a0c2-c97311e3508d';
        $firstReply = $this->actingAs($student)->postJson(route('api.me.teachers.messages.store', $teacher), [
            'body' => 'I will review it.',
            'client_message_id' => $studentMessageId,
        ])->assertCreated()->assertJsonPath('message.client_message_id', $studentMessageId)->json('message');
        $retryReply = $this->actingAs($student)->postJson(route('api.me.teachers.messages.store', $teacher), [
            'body' => 'I will review it.',
            'client_message_id' => $studentMessageId,
        ])->assertCreated()->json('message');
        $this->assertSame($firstReply['id'], $retryReply['id']);
        $this->assertSame(1, TeacherNote::query()->where('client_message_id', $studentMessageId)->count());
    }

    public function test_teacher_can_archive_and_restore_student_without_deleting_account(): void
    {
        [$teacher, $student] = $this->classroom();
        $attendance = new TeacherAttendanceRecord;
        $attendance->forceFill([
            'teacher_id' => $teacher->id,
            'learning_group_id' => GroupMembership::query()->where('user_id', $student->id)->value('learning_group_id'),
            'student_id' => $student->id,
            'attendance_date' => today(),
            'status' => 'present',
        ])->save();

        $this->actingAs($teacher)->postJson(route('api.teacher.students.archive', $student))->assertOk();

        $activeIds = collect($this->actingAs($teacher)->getJson(route('api.teacher.students'))->json('data'))->pluck('id');
        $this->assertFalse($activeIds->contains($student->id));
        $this->actingAs($teacher)->getJson(route('api.teacher.students', ['archived' => 1]))
            ->assertOk()
            ->assertJsonPath('data.0.id', $student->id);
        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('kpis.authorised_students', 0);

        $this->assertNotNull(User::query()->find($student->id));
        $this->assertNotNull(TeacherAttendanceRecord::query()->find($attendance->id));

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student->id, 'section' => 'overview']))
            ->assertOk()
            ->assertJsonPath('student.is_archived', true);

        $this->actingAs($teacher)->postJson(route('api.teacher.students.restore', $student))->assertOk();

        $this->actingAs($teacher)->getJson(route('api.teacher.students'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $student->id);
        $archivedIds = collect($this->actingAs($teacher)->getJson(route('api.teacher.students', ['archived' => 1]))->json('data'))->pluck('id');
        $this->assertFalse($archivedIds->contains($student->id));
    }

    public function test_teacher_can_permanently_delete_only_own_student_after_email_confirmation(): void
    {
        [$teacher, $student, $hidden] = $this->classroom();
        $this->actingAs($teacher)->deleteJson(route('api.teacher.students.destroy', $hidden), ['confirmation' => $hidden->email])->assertNotFound();
        $this->actingAs($teacher)->deleteJson(route('api.teacher.students.destroy', $student), ['confirmation' => 'wrong@example.test'])->assertStatus(422);
        $this->assertNotNull(User::query()->find($student->id));
        $this->actingAs($teacher)->deleteJson(route('api.teacher.students.destroy', $student), ['confirmation' => $student->email])->assertOk();
        $this->assertNull(User::withTrashed()->find($student->id));
    }

    public function test_teacher_cannot_delete_student_shared_with_another_teacher(): void
    {
        [$teacher, $student] = $this->classroom();
        $otherTeacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $teacher->organisation_id,
        ]);
        $groupId = GroupMembership::query()->where('user_id', $teacher->id)->where('membership_role', MembershipRole::Teacher->value)->value('learning_group_id');
        (new GroupMembership)->forceFill([
            'learning_group_id' => $groupId,
            'user_id' => $otherTeacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
            'analytics_consent_status' => AnalyticsConsentStatus::None->value,
        ])->save();

        $this->actingAs($teacher)->deleteJson(route('api.teacher.students.destroy', $student), ['confirmation' => $student->email])->assertStatus(409);
        $this->assertNotNull(User::query()->find($student->id));
    }

    public function test_task_creation_requires_a_single_student_or_group(): void
    {
        [$teacher, $student] = $this->classroom();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'student_ids' => [$student->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('student_id');
    }

    public function test_teacher_can_complete_only_an_authorised_students_active_review(): void
    {
        [$teacher, $student, $hidden] = $this->classroom();
        $assessment = MemorisationAssessment::query()->create([
            'user_id' => $student->id,
            'surah_number' => 1,
            'start_ayah' => 1,
            'end_ayah' => 7,
        ]);
        $plan = MemorisationPracticePlan::query()->create([
            'user_id' => $student->id,
            'assessment_id' => $assessment->id,
            'title' => 'Review Al-Fatihah',
            'status' => MemorisationPracticePlan::STATUS_ACTIVE,
            'surah_number' => 1,
            'start_ayah' => 1,
            'end_ayah' => 7,
            'recommended_review_at' => now()->addDay(),
        ]);

        $this->actingAs($teacher)->postJson(route('api.teacher.students.reviews.complete', [$hidden, $plan]))->assertNotFound();
        $sibling = MemorisationPracticePlan::query()->create([
            'user_id' => $student->id,
            'assessment_id' => $assessment->id,
            'title' => 'Same window, different plan',
            'status' => MemorisationPracticePlan::STATUS_ACTIVE,
            'surah_number' => 1,
            'start_ayah' => 1,
            'end_ayah' => 7,
            'practice_scope' => $plan->practice_scope,
            'recommended_review_at' => now()->addDays(3),
        ]);

        $this->actingAs($teacher)->postJson(route('api.teacher.students.reviews.complete', [$student, $plan]))
            ->assertOk()->assertJsonPath('status', MemorisationPracticePlan::STATUS_COMPLETED);
        $this->assertSame('teacher_reviewed', $plan->fresh()->completion_outcome);
        $this->assertSame(MemorisationPracticePlan::STATUS_ACTIVE, $sibling->fresh()->status);
        $this->actingAs($teacher)->postJson(route('api.teacher.students.reviews.complete', [$student, $plan]))->assertStatus(409);
    }

    public function test_duplicate_scheduled_reviews_match_the_roster_and_focus_counts(): void
    {
        [$teacher, $student] = $this->classroom();
        $assessment = MemorisationAssessment::query()->create([
            'user_id' => $student->id,
            'surah_number' => 1,
            'start_ayah' => 1,
            'end_ayah' => 7,
        ]);
        $reviewAt = now()->subDay()->startOfSecond();
        foreach ([1, 2] as $attempt) {
            MemorisationPracticePlan::query()->create([
                'user_id' => $student->id,
                'assessment_id' => $assessment->id,
                'title' => 'Review Al-Fatihah',
                'status' => MemorisationPracticePlan::STATUS_ACTIVE,
                'surah_number' => 1,
                'start_ayah' => 1,
                'end_ayah' => 7,
                'recommended_review_at' => $reviewAt,
            ]);
        }

        $roster = $this->actingAs($teacher)->getJson(route('api.teacher.students'))->assertOk()->json('data');
        $focus = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'focus']))->assertOk()->json('payload');
        $this->assertSame(1, $roster[0]['revision_overdue']);
        $this->assertCount(1, $focus['plans']);
        $this->actingAs($teacher)->postJson(route('api.teacher.students.reviews.complete', [$student, $focus['plans'][0]['id']]))->assertOk();
        $this->assertSame(0, MemorisationPracticePlan::query()->where('user_id', $student->id)->where('status', MemorisationPracticePlan::STATUS_ACTIVE)->count());
    }

    public function test_unscored_recitation_still_updates_last_seen_without_changing_the_score(): void
    {
        [$teacher, $student] = $this->classroom();
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'attempt_number' => 1,
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 7],
            'accuracy_percent' => null,
            'band' => 'unscored',
        ]);

        $row = $this->actingAs($teacher)->getJson(route('api.teacher.students'))->assertOk()->json('data.0');
        $this->assertTrue($row['active_7']);
        $this->assertNotNull($row['last_activity_at']);
        $this->assertNull($row['ai_success_rate']);
        $this->assertSame(0, $row['ai_attempts']);
    }

    public function test_only_teachers_can_open_the_dashboard(): void
    {
        $student = User::factory()->create(['account_role' => AccountRole::Student->value, 'email_verified_at' => now()]);

        $this->actingAs($student)->get(route('teacher.dashboard'))->assertRedirect(route('memorisation'));
        $this->actingAs($student)->getJson(route('api.teacher.overview'))->assertForbidden();

        $teacher = User::factory()->create(['account_role' => AccountRole::Teacher->value, 'email_verified_at' => now()]);
        $this->actingAs($teacher)->get(route('teacher.dashboard'))
            ->assertOk()
            ->assertSee('teacher-dashboard', false)
            ->assertSee('teacher-dashboard.css', false)
            ->assertSee('href="'.route('teacher.dashboard').'"', false);
    }

    public function test_overview_uses_authorised_records_only(): void
    {
        [$teacher, $student, $hidden] = $this->classroom();
        $organisation = $teacher->organisation;

        UserSession::query()->create([
            'user_id' => $student->id,
            'surah_number' => 1,
            'ayah_number' => 7,
            'status' => 'completed',
            'session_duration_seconds' => 120,
            'last_activity_at' => now(),
            'ended_at' => now(),
            'metadata' => ['range_start' => 1, 'range_end' => 7],
        ]);
        UserSession::query()->create([
            'user_id' => $hidden->id,
            'surah_number' => 2,
            'ayah_number' => 1,
            'status' => 'completed',
            'last_activity_at' => now(),
        ]);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'attempt_number' => 1,
            'accuracy_percent' => 80,
            'band' => 'mixed',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 7],
            'color_counts' => ['red' => 1, 'black' => 2, 'gray' => 0],
        ]);
        MemorisationWeakSpot::query()->create([
            'user_id' => $student->id,
            'spot_type' => 'ayah',
            'surah_number' => 1,
            'ayah_number' => 2,
            'spot_key' => 'ayah:1:2:ayah',
            'affected_attempt_count' => 1,
            'status' => 'active',
        ]);

        $overview = $this->actingAs($teacher)->getJson(route('api.teacher.overview', ['days' => 7]))->assertOk()->json();

        $this->assertSame(1, $overview['kpis']['authorised_students']);
        $this->assertSame(1, $overview['kpis']['active_7_days']);
        $this->assertEquals(80, $overview['kpis']['ai_success_rate']);
        $this->assertSame(1, $overview['chart']['total']);
        $this->assertSame(7, $overview['insights']['wording']['days']);
        $this->assertSame(1, $overview['insights']['wording']['samples']);
        $this->assertEquals(80, $overview['insights']['wording']['average']);
        $this->assertFalse($overview['insights']['wording']['comparable_passages']);
        $this->assertSame(0, $overview['insights']['completions']['total']);
        $this->assertSame($student->name, $overview['recent_ai'][0]['student_name']);
        $this->assertSame(80, $overview['recent_ai'][0]['accuracy_percent']);
        $this->assertSame($organisation->name, $overview['roster']['organisation']['name']);
        $this->assertCount(1, $overview['roster']['teachers']);
        $this->assertTrue($overview['roster']['teachers'][0]['is_you']);
        $this->assertCount(1, $overview['roster']['students']);
        $this->assertSame($student->name, $overview['roster']['students'][0]['name']);
        $this->assertSame('Hidden Student', $hidden->name);
        $this->assertNotContains($hidden->name, array_column($overview['roster']['students'], 'name'));

        $students = $this->actingAs($teacher)->getJson(route('api.teacher.students'))->assertOk()->json('data');
        $this->assertCount(1, $students);
        $this->assertSame($student->id, $students[0]['id']);
        $this->assertSame(1, $students[0]['sessions']);
        $this->assertSame(1, $students[0]['ai_attempts']);
        $this->assertSame(0, $students[0]['weak_count']);
        $this->assertEquals(80, $students[0]['ai_success_rate']);

        $this->actingAs($teacher)->getJson(route('api.teacher.students.show', $hidden))->assertNotFound();
        $profile = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'ai']))->assertOk()->json();
        $this->assertSame(80, $profile['payload']['success_rate']);
        $this->assertSame(1, $profile['payload']['attempts'][0]['issues']['wrong']);
        $this->assertSame(2, $profile['payload']['attempts'][0]['issues']['skipped']);

        $overview = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'overview']))->assertOk()->json('payload');
        $this->assertArrayHasKey('latest_saved', $overview);
        $this->assertArrayHasKey('needs_attention', $overview['metrics']);
        $this->assertArrayHasKey('active_7', $overview['metrics']);
        $this->assertSame(1, $overview['metrics']['ai_attempts']);
        $this->assertArrayHasKey('assignments', $overview['metrics']);
        $this->assertArrayHasKey('profile_summary', $overview);
        $this->assertFalse($overview['profile_summary']['homework_is_memorisation']);
        $this->assertSame('teacher_recorded', $overview['profile_summary']['attendance_source']);
        $this->assertNull($overview['profile_summary']['teacher_stars']);

        $tasks = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'tasks']))->assertOk()->json('payload');
        $this->assertArrayHasKey('assignments', $tasks);

        $analytics = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'analytics']))->assertOk()->json('payload');
        $this->assertSame(80, $analytics['success_rate']);
        $this->assertArrayHasKey('sessions', $analytics);
        $this->assertArrayHasKey('weak', $analytics);
        $this->assertArrayHasKey('attempts', $analytics);
        $this->assertArrayHasKey('calendar', $analytics);
    }

    public function test_overview_assignment_trends_reconcile_authorised_assignment_recipients(): void
    {
        [$teacher, $student, $hidden, $group] = $this->classroom();
        $organisation = $teacher->organisation;

        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'learning_group_id' => $group->id,
            'due_at' => now()->subDays(3)->setTime(9, 0),
            'activity' => 'practice',
        ]);
        TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $student->id,
            'status' => AssignmentStatus::Completed->value,
            'completed_at' => now()->subDays(2)->setTime(10, 0),
        ]);

        $revision = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'learning_group_id' => $group->id,
            'due_at' => now()->subDay()->setTime(9, 0),
            'activity' => 'revision',
        ]);
        TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $revision->id,
            'student_id' => $student->id,
            'status' => AssignmentStatus::Completed->value,
            'completed_at' => now()->setTime(10, 0),
        ]);

        $hiddenRevision = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'organisation_id' => $organisation->id,
            'due_at' => now()->subDay()->setTime(9, 0),
            'activity' => 'revision',
        ]);
        TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $hiddenRevision->id,
            'student_id' => $hidden->id,
            'status' => AssignmentStatus::Completed->value,
            'completed_at' => now()->setTime(10, 0),
        ]);

        $overview = $this->actingAs($teacher)
            ->getJson(route('api.teacher.overview', ['days' => 7]))
            ->assertOk()
            ->json();

        $assignmentTrend = $overview['trends']['assignment_completion'];
        $revisionTrend = $overview['trends']['revision_consistency'];
        $this->assertSame(7, $assignmentTrend['days']);
        $this->assertSame('assignment_recipients', $assignmentTrend['unit']);
        $this->assertSame(2, $assignmentTrend['completed_sample_size']);
        $this->assertSame(2, $assignmentTrend['scheduled_sample_size']);
        $this->assertSame(1, $revisionTrend['completed_sample_size']);
        $this->assertSame(1, $revisionTrend['scheduled_sample_size']);

        $assignmentPoints = collect($assignmentTrend['points'])->keyBy('date');
        $revisionPoints = collect($revisionTrend['points'])->keyBy('date');
        $this->assertSame(1, $assignmentPoints[now()->subDays(3)->toDateString()]['scheduled']);
        $this->assertSame(1, $assignmentPoints[now()->subDays(2)->toDateString()]['completed']);
        $this->assertSame(1, $revisionPoints[now()->subDay()->toDateString()]['scheduled']);
        $this->assertSame(1, $revisionPoints[now()->toDateString()]['completed']);

        foreach ([30, 90] as $days) {
            $filtered = $this->actingAs($teacher)
                ->getJson(route('api.teacher.overview', ['days' => $days]))
                ->assertOk()
                ->json('trends');
            $this->assertSame($days, $filtered['assignment_completion']['days']);
            $this->assertCount($days, $filtered['assignment_completion']['points']);
            $this->assertSame($days, $filtered['revision_consistency']['days']);
            $this->assertCount($days, $filtered['revision_consistency']['points']);
        }
    }

    public function test_duplicate_weak_rows_are_collapsed_without_hiding_distinct_word_findings(): void
    {
        [$teacher, $student] = $this->classroom();

        foreach ([1, 2] as $wordIndex) {
            MemorisationWeakSpot::query()->create([
                'user_id' => $student->id,
                'spot_type' => 'word',
                'surah_number' => 114,
                'ayah_number' => 1,
                'word_index' => $wordIndex,
                'spot_key' => 'word:114:1:'.$wordIndex,
                'affected_attempt_count' => 2,
                'status' => MemorisationWeakSpot::STATUS_ACTIVE,
            ]);
        }
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'accuracy_percent' => 40,
            'band' => 'weak',
            'ayah_range' => ['surah' => 114, 'from' => 1, 'to' => 1],
        ]);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'accuracy_percent' => 80,
            'band' => 'mixed',
            'ayah_range' => ['surah' => 114, 'from' => 1, 'to' => 1],
        ]);

        $students = $this->actingAs($teacher)->getJson(route('api.teacher.students'))->assertOk()->json('data');
        $this->assertSame(1, $students[0]['weak_count']);
        $this->assertSame(60, $students[0]['ai_success_rate']);

        $weak = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'weak']))
            ->assertOk()->json('payload.items');
        $this->assertCount(2, $weak);

        $focus = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'focus']))
            ->assertOk()->json('payload');
        $this->assertCount(2, $focus['items']);
        $this->assertSame([], $focus['plans']);

        $ai = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'ai']))
            ->assertOk()->json('payload');
        $this->assertSame(60, $ai['success_rate']);
        $this->assertSame(2, $ai['score_count']);
        $this->assertNotNull($ai['score_window_start']);
        $this->assertNotNull($ai['score_window_end']);
    }

    public function test_teacher_sees_structured_recording_and_transcript_evidence_with_consent(): void
    {
        Storage::fake('local');
        config(['mutqin.audio_privacy.raw_recording_retention' => 'retain']);
        [$teacher, $student, $hidden] = $this->classroom();

        $session = UserSession::query()->create([
            'user_id' => $student->id,
            'surah_number' => 114,
            'ayah_number' => 1,
            'status' => 'completed',
            'session_duration_seconds' => 42,
            'last_activity_at' => now(),
            'ended_at' => now(),
            'metadata' => ['range_start' => 1, 'range_end' => 1],
        ]);
        $assessment = MemorisationAssessment::query()->create([
            'user_id' => $student->id,
            'user_session_id' => $session->id,
            'idempotency_key' => 'teacher-evidence-test',
            'surah_number' => 114,
            'start_ayah' => 1,
            'end_ayah' => 1,
            'assessment_type' => 'memorisation_detection',
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'recognition_data' => ['raw' => ['transcript' => 'قُلْ أَعُوذُ بِرَبِّ ٱلنَّاسِ']],
            'overall_accuracy' => 82,
        ]);
        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'user_session_id' => $session->id,
            'memorisation_assessment_id' => $assessment->id,
            'attempt_number' => 1,
            'accuracy_percent' => 82,
            'band' => 'mixed',
            'ayah_range' => ['surah' => 114, 'from' => 1, 'to' => 1, 'surah_name' => 'An-Nas'],
        ]);
        $path = 'ai-recite-audio/'.$student->id.'/'.$attempt->id.'.webm';
        Storage::disk('local')->put($path, str_repeat('R', 256));
        $attempt->forceFill([
            'audio_disk' => 'local',
            'audio_path' => $path,
            'audio_mime' => 'audio/webm',
            'audio_bytes' => 256,
            'audio_duration_ms' => 4200,
        ])->save();
        MemorisationWeakSpot::query()->create([
            'user_id' => $student->id,
            'spot_type' => 'ayah',
            'surah_number' => 114,
            'ayah_number' => 1,
            'spot_key' => 'ayah:114:1:ayah',
            'affected_attempt_count' => 2,
            'status' => MemorisationWeakSpot::STATUS_ACTIVE,
            'source_assessment_id' => $assessment->id,
            'last_assessment_id' => $assessment->id,
            'last_identified_at' => now(),
        ]);

        $ai = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'ai']))
            ->assertOk();
        $ai->assertJsonPath('payload.attempts.0.evidence.audio.available', true)
            ->assertJsonPath('payload.attempts.0.evidence.transcript', 'قُلْ أَعُوذُ بِرَبِّ ٱلنَّاسِ');

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'practice']))
            ->assertOk()
            ->assertJsonPath('payload.sessions.0.evidence.audio.available', true)
            ->assertJsonPath('payload.sessions.0.evidence.transcript', 'قُلْ أَعُوذُ بِرَبِّ ٱلنَّاسِ');

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'weak']))
            ->assertOk()
            ->assertJsonPath('payload.items.0.evidence.audio.available', true)
            ->assertJsonPath('payload.items.0.evidence.transcript', 'قُلْ أَعُوذُ بِرَبِّ ٱلنَّاسِ');

        $task = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'ai_recite', 'hifz_category' => 'sabqi', 'student_id' => $student->id,
            'surah_number' => 114, 'ayah_start' => 1, 'ayah_end' => 1,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();
        $attempt->forceFill(['teacher_assignment_recipient_id' => $task['recipients'][0]['id']])->save();
        $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'ai']))
            ->assertOk()
            ->assertJsonPath('payload.attempts.0.evidence.assigned_range.surah', 114)
            ->assertJsonPath('payload.attempts.0.evidence.assigned_range.from', 1)
            ->assertJsonPath('payload.attempts.0.evidence.assigned_range.to', 1);
        $this->actingAs($teacher)->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'tasks']))
            ->assertOk()->assertJsonPath('payload.assignments.0.evidence.audio.available', true)
            ->assertJsonPath('payload.assignments.0.evidence.transcript', 'قُلْ أَعُوذُ بِرَبِّ ٱلنَّاسِ');
        $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))
            ->assertOk()->assertJsonPath('data.0.recipients.0.evidence.audio.available', true);

        $this->actingAs($teacher)
            ->get('/api/ai-recite-attempts/'.$attempt->id.'/audio')
            ->assertOk()
            ->assertHeader('content-type', 'audio/webm');
        $this->actingAs($hidden)
            ->get('/api/ai-recite-attempts/'.$attempt->id.'/audio')
            ->assertNotFound();
    }

    public function test_attempt_evidence_keeps_word_statuses_without_placeholder_text(): void
    {
        [$teacher, $student] = $this->classroom();
        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'attempt_number' => 1,
            'ayah_range' => ['surah' => 114, 'from' => 1, 'to' => 1, 'surah_name' => 'An-Nas'],
            'accuracy_percent' => 72,
            'band' => 'mixed',
            'word_statuses' => [
                ['ayah' => 1, 'word_index' => 0, 'status' => 'skipped'],
                ['text' => 'word', 'ayah' => 1, 'word_index' => 1, 'status' => 'incorrect'],
                ['text' => 'قُلْ', 'ayah' => 1, 'word_index' => 2, 'status' => 'correct'],
            ],
        ]);

        $words = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'ai']))
            ->assertOk()
            ->json('payload.attempts.0.evidence.words');

        $this->assertCount(3, $words);
        $this->assertSame(0, $words[0]['word_index']);
        $this->assertSame('skipped', $words[0]['status']);
        $this->assertArrayNotHasKey('text', $words[0]);
        $this->assertSame(1, $words[1]['word_index']);
        $this->assertSame('incorrect', $words[1]['status']);
        $this->assertArrayNotHasKey('text', $words[1]);
        $this->assertSame(2, $words[2]['word_index']);
        $this->assertSame('قُلْ', $words[2]['text']);
    }

    public function test_hard_ayahs_exclude_resolved_history_and_keep_distinct_words(): void
    {
        [$teacher, $student] = $this->classroom();

        foreach ([0, 1] as $wordIndex) {
            MemorisationWeakSpot::query()->create([
                'user_id' => $student->id,
                'spot_type' => 'word',
                'surah_number' => 114,
                'ayah_number' => 1,
                'word_index' => $wordIndex,
                'spot_key' => 'word:114:1:'.$wordIndex,
                'affected_attempt_count' => 2,
                'status' => MemorisationWeakSpot::STATUS_ACTIVE,
            ]);
        }
        MemorisationWeakSpot::query()->create([
            'user_id' => $student->id,
            'spot_type' => 'word',
            'surah_number' => 114,
            'ayah_number' => 1,
            'word_index' => 2,
            'spot_key' => 'word:114:1:2',
            'affected_attempt_count' => 5,
            'status' => MemorisationWeakSpot::STATUS_RESOLVED,
        ]);
        MemorisationWeakSpot::query()->create([
            'user_id' => $student->id,
            'spot_type' => 'ayah',
            'surah_number' => 114,
            'ayah_number' => 2,
            'spot_key' => 'ayah:114:2:ayah',
            'affected_attempt_count' => 1,
            'status' => MemorisationWeakSpot::STATUS_ACTIVE,
        ]);

        $items = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'weak']))
            ->assertOk()
            ->json('payload.items');

        $this->assertCount(2, $items);
        $this->assertEqualsCanonicalizing([0, 1], array_column($items, 'word_index'));
    }

    public function test_revoked_consent_removes_access_immediately(): void
    {
        [$teacher, $student] = $this->classroom();
        $membership = GroupMembership::query()->where('user_id', $student->id)->firstOrFail();

        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated();
        $this->assertCount(1, $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data'));

        app(GroupMembershipService::class)->revokeAnalyticsConsent($student, $membership);

        $this->actingAs($teacher)->getJson(route('api.teacher.students.show', $student))->assertNotFound();
        $this->assertSame(0, $this->actingAs($teacher)->getJson(route('api.teacher.overview'))->json('kpis.authorised_students'));
        $this->assertSame([], $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data'));
    }

    public function test_teacher_approval_requires_student_consent_and_removal_revokes_access(): void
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
        $service = app(GroupMembershipService::class);
        $service->joinAsTeacher($teacher, $group);
        $membership = $service->requestJoin($student, $group);

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.memberships.approve', $membership))
            ->assertStatus(422);

        $service->grantAnalyticsConsent($student, $membership->fresh());

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.memberships.approve', $membership))
            ->assertOk()
            ->assertJsonPath('status', MembershipStatus::Approved->value);

        $this->assertSame(1, $this->actingAs($teacher)->getJson(route('api.teacher.overview'))->json('kpis.authorised_students'));

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.memberships.remove', $membership))
            ->assertOk();

        $this->actingAs($teacher)->getJson(route('api.teacher.students.show', $student))->assertNotFound();
        $this->assertSame(MembershipStatus::Rejected, $membership->fresh()->status);
    }

    public function test_assignments_link_only_authorised_students_and_compare_equivalent_ranges(): void
    {
        [$teacher, $student, $hidden, $group] = $this->classroom();

        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $hidden->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
        ])->assertStatus(422);

        $before = AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'attempt_number' => 1,
            'accuracy_percent' => 60,
            'band' => 'weak',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
        $before->forceFill([
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
        ])->save();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'ai_recite',
            'hifz_category' => 'sabqi',
            'learning_group_id' => $group->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
            'due_at' => today()->addDays(7)->toDateString(),
            'repetition_target' => 1,
            'feedback' => 'Recite slowly.',
        ])->assertCreated()->json();

        $this->assertCount(1, $created['recipients']);
        $this->assertSame($student->id, $created['recipients'][0]['student_id']);

        $recipientId = $created['recipients'][0]['id'];
        $started = $this->actingAs($student)
            ->postJson(route('api.me.assignments.start', $recipientId))
            ->assertOk()
            ->json();
        $this->assertStringContainsString('assignment_recipient='.$recipientId, $started['href']);

        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipientId,
            'attempt_number' => 2,
            'accuracy_percent' => 90,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'attempt_number' => 3,
            'accuracy_percent' => 100,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 4, 'to' => 5],
        ]);

        $rows = $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data');
        $comparison = $rows[0]['recipients'][0]['comparison'];
        $this->assertTrue($comparison['available']);
        $this->assertSame(60, $comparison['before']['accuracy_percent']);
        $this->assertSame(90, $comparison['after']['accuracy_percent']);
        $this->assertSame(30, $comparison['accuracy_delta']);
        $this->assertSame(AssignmentStatus::InProgress->value, $rows[0]['recipients'][0]['status']);

        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipientId,
            'attempt_number' => 5,
            'accuracy_percent' => null,
            'band' => 'unavailable',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);

        $support = $this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json();
        $this->assertArrayHasKey('learning', $support);
        $this->assertArrayHasKey('feedback_inbox', $support['learning']);
        $this->assertArrayHasKey('submissions', $support['learning']);
        $this->assertArrayHasKey('overview', $support);
        $this->assertArrayHasKey('weekly_completed', $support['overview']);
        $this->assertArrayHasKey('weekly_goal', $support['overview']);
        $this->assertArrayHasKey('active_days_this_week', $support['overview']);
        $this->assertArrayHasKey('practice_streak_days', $support['overview']);
        $this->assertSame(1, $support['assignments'][0]['progress']['attempt_count']);

        $support = $this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json();
        $this->assertSame('Recite slowly.', $support['assignments'][0]['assignment']['feedback']);
        $this->assertSame(1, $support['assignments'][0]['progress']['completed']);
        $this->assertSame(1, $support['assignments'][0]['progress']['target']);
        $this->assertArrayNotHasKey('private', $support);

        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipientId,
            'attempt_number' => 4,
            'accuracy_percent' => 85,
            'band' => 'mixed',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);

        $support = $this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json();
        $this->assertSame(1, $support['assignments'][0]['progress']['completed']);
        $this->assertSame(1, $support['assignments'][0]['progress']['target']);
        $this->assertSame(2, $support['assignments'][0]['progress']['activity_count']);
        $this->assertSame(2, $support['assignments'][0]['progress']['attempt_count']);

        $this->assertStringContainsString('surah=1', $started['href']);
        $this->assertStringContainsString('ai_check=1', $started['href']);
        $this->assertStringContainsString('from=1', $started['href']);

        $this->actingAs($hidden)
            ->postJson(route('api.me.assignments.start', $created['recipients'][0]['id']))
            ->assertNotFound();

        $this->assertSame(0, TeacherAssignmentRecipient::query()->where('student_id', $hidden->id)->count());
    }

    public function test_practice_assignment_only_counts_a_linked_completion_and_caps_progress_at_target(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();

        $recipientId = $created['recipients'][0]['id'];

        // A matching range from ordinary practice is preserved as history but
        // cannot satisfy a teacher task it was not launched from.
        UserSession::query()->create([
            'user_id' => $student->id,
            'surah_number' => 1,
            'ayah_number' => 7,
            'status' => 'completed',
            'last_activity_at' => now(),
            'ended_at' => now(),
            'metadata' => ['range_start' => 1, 'range_end' => 7],
        ]);

        $rows = $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data');
        $this->assertSame(AssignmentStatus::Pending->value, $rows[0]['recipients'][0]['status']);
        $this->assertSame($created['assignment']['id'], $rows[0]['assignment']['id']);

        $this->actingAs($student)
            ->postJson(route('api.me.assignments.start', $recipientId))
            ->assertOk();

        $this->actingAs($student)->postJson(route('api.session.start'), [
            'surah_number' => 1,
            'ayah_number' => 2,
            'idempotency_key' => 'assignment-practice-wrong-range',
            'teacher_assignment_recipient_id' => $recipientId,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 2, 'rangeEnd' => 7]],
        ])->assertStatus(422);

        $first = $this->actingAs($student)->postJson(route('api.session.start'), [
            'surah_number' => 1,
            'ayah_number' => 1,
            'idempotency_key' => 'assignment-practice-first',
            'teacher_assignment_recipient_id' => $recipientId,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk()->json('session');

        $this->assertSame($recipientId, $first['teacher_assignment_recipient_id']);

        $this->actingAs($student)->postJson(route('api.session.end'), [
            'session_id' => $first['id'],
            'idempotency_key' => 'assignment-practice-first-end',
            'range_complete' => true,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk();

        $rows = $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data');
        $progress = $rows[0]['recipients'][0]['progress'];
        $this->assertSame(AssignmentStatus::InProgress->value, $rows[0]['recipients'][0]['status']);
        $this->assertSame(1, $progress['completed']);
        $this->assertSame(1, $progress['target']);

        $second = $this->actingAs($student)->postJson(route('api.session.start'), [
            'surah_number' => 1,
            'ayah_number' => 1,
            'idempotency_key' => 'assignment-practice-second',
            'teacher_assignment_recipient_id' => $recipientId,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk()->json('session');

        $this->actingAs($student)->postJson(route('api.session.end'), [
            'session_id' => $second['id'],
            'idempotency_key' => 'assignment-practice-second-end',
            'range_complete' => true,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk();

        $support = $this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json();
        $progress = $support['assignments'][0]['progress'];
        $this->assertSame(1, $progress['completed']);
        $this->assertSame(1, $progress['target']);
        $this->assertSame(2, $progress['activity_count']);
    }

    public function test_student_can_mark_a_task_complete_and_teacher_sees_the_same_linked_status(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();

        $recipientId = $created['recipients'][0]['id'];

        $this->actingAs($student)
            ->postJson(route('api.me.assignments.complete', $recipientId))
            ->assertStatus(422);

        $this->actingAs($student)->postJson(route('api.me.assignments.start', $recipientId))->assertOk();
        $session = $this->actingAs($student)->postJson(route('api.session.start'), [
            'surah_number' => 1,
            'ayah_number' => 1,
            'idempotency_key' => 'assignment-confirmation-session',
            'teacher_assignment_recipient_id' => $recipientId,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk()->json('session');
        $this->actingAs($student)->postJson(route('api.session.end'), [
            'session_id' => $session['id'],
            'idempotency_key' => 'assignment-confirmation-session-end',
            'range_complete' => true,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk();

        $support = $this->actingAs($student)
            ->postJson(route('api.me.assignments.complete', $recipientId))
            ->assertOk()
            ->json();

        $this->assertSame(AssignmentStatus::AwaitingConfirmation->value, $support['assignments'][0]['status']);
        $this->assertSame('submitted', $support['assignments'][0]['review_state']);
        $this->assertArrayNotHasKey('groups', $support);
        $recipient = TeacherAssignmentRecipient::query()->findOrFail($recipientId);
        $this->assertNotNull($recipient->student_completed_at);
        $this->assertSame(1, $recipient->completion_evidence['activity_count']);
        $this->assertSame(1, $recipient->completion_evidence['target']);

        // A stale practice tab cannot add activity after the student submits.
        $this->actingAs($student)->postJson(route('api.session.start'), [
            'surah_number' => 1,
            'ayah_number' => 1,
            'idempotency_key' => 'assignment-after-submit-session',
            'teacher_assignment_recipient_id' => $recipientId,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertStatus(422);

        $this->actingAs($student)
            ->postJson(route('api.me.assignments.complete', $recipientId))
            ->assertOk();
        $this->assertSame($recipient->student_completed_at->toISOString(), $recipient->fresh()->student_completed_at->toISOString());

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))
            ->assertOk();

        $teacherRows = $this->actingAs($teacher)
            ->getJson(route('api.teacher.assignments'))
            ->assertOk()
            ->json('data');

        $this->assertSame(AssignmentStatus::Completed->value, $teacherRows[0]['recipients'][0]['status']);

        $tasks = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'tasks']))
            ->assertOk()
            ->json('payload.assignments');

        $this->assertSame(AssignmentStatus::Completed->value, $tasks[0]['status']);
    }

    public function test_optional_assignment_self_assessment_is_visible_to_teacher_and_never_changes_ai_accuracy(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'ai_recite',
            'hifz_category' => 'sabqi',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
            'repetition_target' => 1,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();

        $recipientId = $created['recipients'][0]['id'];
        $this->actingAs($student)->postJson(route('api.me.assignments.start', $recipientId))->assertOk();
        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipientId,
            'attempt_number' => 1,
            'accuracy_percent' => 77,
            'band' => 'mixed',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);

        $support = $this->actingAs($student)
            ->postJson(route('api.me.assignments.complete', $recipientId), [
                'self_assessment' => [
                    'feeling' => 'need_help',
                    'comment' => 'I lose my place at the start of ayah 2.',
                ],
            ])
            ->assertOk()
            ->assertJsonPath('assignments.0.self_assessment.feeling', 'need_help')
            ->assertJsonPath('assignments.0.self_assessment.note', 'I lose my place at the start of ayah 2.')
            ->assertJsonPath('assignments.0.self_assessment.verified_mistake', false)
            ->assertJsonPath('assignments.0.self_assessment.affects_ai_score', false)
            ->json();

        $this->assertSame(77, $attempt->fresh()->accuracy_percent);
        $this->assertSame(77, $support['assignments'][0]['last_attempt']['accuracy_percent']);
        $this->assertDatabaseCount('student_self_assessments', 1);

        $teacherRows = $this->actingAs($teacher)
            ->getJson(route('api.teacher.assignments'))
            ->assertOk()
            ->json('data');
        $this->assertSame('need_help', $teacherRows[0]['recipients'][0]['self_assessment']['feeling']);
        $this->assertSame('I lose my place at the start of ayah 2.', $teacherRows[0]['recipients'][0]['self_assessment']['note']);
        $this->assertSame(77, $teacherRows[0]['recipients'][0]['last_attempt']['accuracy_percent']);

        $tasks = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.show', ['student' => $student, 'section' => 'tasks']))
            ->assertOk()
            ->json('payload.assignments');
        $this->assertSame('need_help', $tasks[0]['self_assessment']['feeling']);

        // Students may also add or revise the optional assessment after submission.
        $this->actingAs($student)->postJson(route('api.me.self-assessments.store'), [
            'teacher_assignment_recipient_id' => $recipientId,
            'feeling' => 'manageable',
            'note' => 'It became clearer after one more practice.',
        ])->assertOk()
            ->assertJsonPath('self_assessment.feeling', 'manageable')
            ->assertJsonPath('self_assessment.affects_ai_score', false);

        $this->assertDatabaseCount('student_self_assessments', 1);
        $this->assertSame(77, $attempt->fresh()->accuracy_percent);

        $this->actingAs($student)->postJson(route('api.me.self-assessments.store'), [
            'teacher_assignment_recipient_id' => $recipientId,
            'feeling' => 'very_hard',
        ])->assertUnprocessable();
    }

    public function test_correction_request_survives_status_refresh_for_teacher_and_learner(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();

        $recipientId = $created['recipients'][0]['id'];

        $this->actingAs($student)->postJson(route('api.me.assignments.start', $recipientId))->assertOk();
        $session = $this->actingAs($student)->postJson(route('api.session.start'), [
            'surah_number' => 1,
            'ayah_number' => 1,
            'idempotency_key' => 'assignment-correction-session',
            'teacher_assignment_recipient_id' => $recipientId,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk()->json('session');
        $this->actingAs($student)->postJson(route('api.session.end'), [
            'session_id' => $session['id'],
            'idempotency_key' => 'assignment-correction-session-end',
            'range_complete' => true,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk();

        $this->actingAs($student)
            ->postJson(route('api.me.assignments.complete', $recipientId))
            ->assertOk();

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.correction', $recipientId), [
                'note' => 'Repeat ayah 3',
            ])
            ->assertOk();

        $learnerSupport = $this->actingAs($student)
            ->getJson(route('api.me.support'))
            ->assertOk()
            ->json();

        $learnerRow = collect($learnerSupport['assignments'] ?? [])
            ->firstWhere('id', $recipientId);
        $this->assertNotNull($learnerRow);
        $this->assertSame(AssignmentStatus::InProgress->value, $learnerRow['status']);
        $this->assertSame('needs_correction', $learnerRow['review_state']);
        $this->assertSame('NEEDS_CORRECTION', $learnerRow['task_state']);
        $this->assertSame('needs_correction', $learnerRow['assignment_state']);
        $this->assertSame('needs_correction', $learnerRow['workflow_state']);
        $this->assertNull($learnerRow['ai_practice_state']);
        $this->assertNull($learnerRow['teacher_review_state']);
        $this->assertNull($learnerRow['revision_state']);
        $correctionFeedback = collect($learnerSupport['learning']['feedback_inbox'] ?? [])
            ->firstWhere('recipient_id', $recipientId);
        $this->assertSame('correction_request', $correctionFeedback['feedback_type']);
        $this->assertSame('Repeat ayah 3', $correctionFeedback['body']);
        $this->assertSame($recipientId, $correctionFeedback['related_assignment']['recipient_id']);
        $this->assertStringContainsString('assignment_recipient='.$recipientId, $correctionFeedback['correction_action']['href']);

        $teacherRows = $this->actingAs($teacher)
            ->getJson(route('api.teacher.assignments'))
            ->assertOk()
            ->json('data');

        $teacherRecipient = $teacherRows[0]['recipients'][0];
        $this->assertSame(AssignmentStatus::InProgress->value, $teacherRecipient['status']);
        $this->assertSame('needs_correction', $teacherRecipient['review_state']);
        $this->assertSame('NEEDS_CORRECTION', $teacherRecipient['task_state']);
        $this->assertSame('needs_correction', $teacherRecipient['assignment_state']);

        // A correction returns the task to the student, but the original
        // practice cannot be reused to bypass the requested correction.
        $this->actingAs($student)
            ->postJson(route('api.me.assignments.complete', $recipientId))
            ->assertStatus(422);

        $correctionSession = $this->actingAs($student)->postJson(route('api.session.start'), [
            'surah_number' => 1,
            'ayah_number' => 1,
            'idempotency_key' => 'assignment-correction-resubmission-session',
            'teacher_assignment_recipient_id' => $recipientId,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk()->json('session');
        $this->actingAs($student)->postJson(route('api.session.end'), [
            'session_id' => $correctionSession['id'],
            'idempotency_key' => 'assignment-correction-resubmission-session-end',
            'range_complete' => true,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk();

        $this->actingAs($student)
            ->postJson(route('api.me.assignments.complete', $recipientId))
            ->assertOk()
            ->assertJsonPath('assignments.0.status', AssignmentStatus::AwaitingConfirmation->value)
            ->assertJsonPath('assignments.0.review_state', 'submitted')
            ->assertJsonPath('assignments.0.workflow_state', 'correction_resubmitted');
        $recipient = TeacherAssignmentRecipient::query()->findOrFail($recipientId);
        $this->assertCount(2, $recipient->completion_evidence['submissions']);

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))
            ->assertOk();
        $approvedAt = $recipient->fresh()->completed_at?->toISOString();
        $this->assertNotNull($approvedAt);
        // Repeated clicks are idempotent and cannot advance completion history.
        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))
            ->assertOk();
        $this->assertSame($approvedAt, $recipient->fresh()->completed_at?->toISOString());
        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.correction', $recipientId))
            ->assertStatus(422);
    }

    public function test_homework_review_workflow_keeps_approval_with_the_teacher_and_preserves_history(): void
    {
        $this->enableParentFeatures();
        [$teacher, $student] = $this->classroom();
        $parent = User::factory()->create(['account_role' => AccountRole::Parent->value]);
        ParentStudentLink::factory()->approved()->create([
            'parent_user_id' => $parent->id,
            'student_user_id' => $student->id,
        ]);
        $otherTeacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $teacher->organisation_id,
        ]);

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'ai_recite',
            'hifz_category' => 'sabaq',
            'feedback' => 'Recite slowly from the start.',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
            'repetition_target' => 1,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();
        $recipientId = $created['recipients'][0]['id'];
        $this->actingAs($student)->postJson(route('api.me.assignments.start', $recipientId))->assertOk();

        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipientId,
            'attempt_number' => 1,
            'accuracy_percent' => 91,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);

        $beforeSubmit = $this->actingAs($teacher)
            ->getJson(route('api.teacher.assignments'))
            ->assertOk()
            ->json('data.0.recipients.0');
        $this->assertNotSame(AssignmentStatus::Completed->value, $beforeSubmit['status']);
        $this->assertNotSame('approved', $beforeSubmit['review_state']);
        $this->assertSame('Recite slowly from the start.', $beforeSubmit['assignment']['feedback']);

        $this->actingAs($student)
            ->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))
            ->assertForbidden();
        $this->actingAs($parent)
            ->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))
            ->assertForbidden();
        $this->actingAs($otherTeacher)
            ->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))
            ->assertNotFound();

        $this->actingAs($student)
            ->postJson(route('api.me.assignments.complete', $recipientId))
            ->assertOk()
            ->assertJsonPath('assignments.0.status', AssignmentStatus::AwaitingConfirmation->value)
            ->assertJsonPath('assignments.0.review_state', 'submitted');
        $this->actingAs($student)
            ->postJson(route('api.me.assignments.complete', $recipientId))
            ->assertOk()
            ->assertJsonPath('assignments.0.review_state', 'submitted');

        $this->actingAs($parent)
            ->postJson(route('api.parent.children.assignments.supervision', [$student, $recipientId]))
            ->assertOk()
            ->assertJsonPath('read_only', true);
        $this->assertSame(
            AssignmentStatus::AwaitingConfirmation,
            TeacherAssignmentRecipient::query()->findOrFail($recipientId)->status,
        );

        cache()->flush();
        $this->actingAs($teacher)
            ->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('snapshot.submissions_awaiting_review', 1);

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.correction', $recipientId), [
                'note' => 'Repeat ayah 2.',
            ])
            ->assertOk()
            ->assertJsonPath('recipient.review_state', 'needs_correction')
            ->assertJsonPath('recipient.assignment.feedback', 'Recite slowly from the start.');
        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.correction', $recipientId), [
                'note' => 'A second click must not replace the first note.',
            ])
            ->assertOk();

        $duringRevision = TeacherAssignmentRecipient::query()->findOrFail($recipientId);
        $this->assertSame('needs_correction', app(TeacherAssignmentService::class)->reviewState($duringRevision));
        $this->assertCount(1, $duringRevision->completion_evidence['reviews']);
        $this->assertSame('Repeat ayah 2.', $duringRevision->completion_evidence['reviews'][0]['note']);

        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipientId,
            'attempt_number' => 2,
            'accuracy_percent' => 96,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
        $this->actingAs($student)
            ->postJson(route('api.me.assignments.complete', $recipientId))
            ->assertOk()
            ->assertJsonPath('assignments.0.workflow_state', 'correction_resubmitted')
            ->assertJsonPath('assignments.0.assignment.feedback', 'Recite slowly from the start.');

        $resubmitted = TeacherAssignmentRecipient::query()->findOrFail($recipientId);
        $this->assertSame('Repeat ayah 2.', $resubmitted->completion_evidence['reviews'][0]['note']);
        $this->assertSame('Repeat ayah 2.', $resubmitted->completion_evidence['submissions'][1]['correction_note']);
        $this->assertArrayNotHasKey('correction_note', $resubmitted->completion_evidence);

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))
            ->assertOk()
            ->assertJsonPath('recipient.review_state', 'approved')
            ->assertJsonPath('recipient.assignment.feedback', 'Recite slowly from the start.');
        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))
            ->assertOk();

        $approved = TeacherAssignmentRecipient::query()->findOrFail($recipientId);
        $approvedReviews = collect($approved->completion_evidence['reviews']);
        $this->assertCount(1, $approvedReviews->where('kind', 'approved'));
        $this->assertSame('Repeat ayah 2.', $approvedReviews->firstWhere('kind', 'correction')['note']);
        $this->assertSame(AssignmentStatus::Completed->value, $approved->status instanceof AssignmentStatus ? $approved->status->value : (string) $approved->status);

        cache()->flush();
        $this->actingAs($teacher)
            ->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonPath('snapshot.submissions_awaiting_review', 0)
            ->assertJsonPath('assignments.completed', 1);

        $this->actingAs($parent)
            ->getJson(route('api.parent.children.assignments', $student))
            ->assertOk()
            ->assertJsonPath('assignments.0.display_status', 'completed')
            ->assertJsonPath('read_only', true);
    }

    public function test_student_and_teacher_can_exchange_messages_on_the_assigned_task(): void
    {
        Storage::fake('user_files');
        [$teacher, $student, $hidden] = $this->classroom();
        $otherTeacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $teacher->organisation_id,
        ]);

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();
        $recipientId = $created['recipients'][0]['id'];

        $learnerMessage = $this->actingAs($student)
            ->postJson(route('api.me.assignments.notes.store', $recipientId), ['body' => 'I keep pausing at ayah four.'])
            ->assertCreated()
            ->assertJsonPath('message.sender', 'student')
            ->json('message');

        $this->actingAs($hidden)
            ->postJson(route('api.me.assignments.notes.store', $recipientId), ['body' => 'Not my task.'])
            ->assertNotFound();
        $this->actingAs($otherTeacher)
            ->postJson(route('api.teacher.assignment-recipients.notes.store', $recipientId), ['body' => 'Not my student.'])
            ->assertNotFound();

        $teacherMessage = $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.notes.store', $recipientId), ['body' => 'Repeat ayahs three and four slowly.'])
            ->assertCreated()
            ->assertJsonPath('message.sender', 'teacher')
            ->assertJsonPath('message.sender_name', $teacher->name)
            ->json('message');

        $voiceMessage = $this->actingAs($student)
            ->postJson(route('api.me.assignments.notes.store', $recipientId), [
                'audio' => UploadedFile::fake()->createWithContent(
                    'voice-note.webm',
                    hex2bin('1A45DFA39F4286810142F7810142F2810442F381084282847765626D4287810242858102').str_repeat("\0", 1024),
                ),
                'duration_ms' => 4200,
            ])
            ->assertCreated()
            ->assertJsonPath('message.sender', 'student')
            ->assertJsonPath('message.audio.available', true)
            ->assertJsonPath('message.audio.duration_ms', 4200)
            ->json('message');

        $teacherVoice = $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.notes.store', $recipientId), [
                'audio' => UploadedFile::fake()->createWithContent(
                    'feedback.webm',
                    hex2bin('1A45DFA39F4286810142F7810142F2810442F381084282847765626D4287810242858102').str_repeat("\0", 1024),
                ),
                'duration_ms' => 3100,
            ])->assertCreated()->assertJsonPath('message.sender', 'teacher')
            ->assertJsonPath('message.audio.available', true)->json('message');

        $this->actingAs($teacher)
            ->get($voiceMessage['audio']['url'])
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($hidden)
            ->get($voiceMessage['audio']['url'])
            ->assertNotFound();

        $supportMessages = $this->actingAs($student)
            ->getJson(route('api.me.support'))
            ->assertOk()
            ->json('assignments.0.messages');
        $this->assertSame([$learnerMessage['id'], $teacherMessage['id'], $voiceMessage['id'], $teacherVoice['id']], array_column($supportMessages, 'id'));
        $this->assertSame(['student', 'teacher', 'student', 'teacher'], array_column($supportMessages, 'sender'));

        $teacherMessages = $this->actingAs($teacher)
            ->getJson(route('api.teacher.assignments'))
            ->assertOk()
            ->json('data.0.recipients.0.messages');
        $this->assertSame(['student', 'teacher', 'student', 'teacher'], array_column($teacherMessages, 'sender'));

        $this->actingAs($student)
            ->postJson(route('api.me.assignments.notes.store', $recipientId), ['body' => '   '])
            ->assertUnprocessable();

        GroupMembership::query()->where('user_id', $student->id)
            ->update(['analytics_consent_status' => AnalyticsConsentStatus::Revoked->value]);
        $this->actingAs($teacher)->get($voiceMessage['audio']['url'])->assertNotFound();
        $this->actingAs($student)->get($teacherVoice['audio']['url'])->assertOk();
        $this->actingAs($student)
            ->postJson(route('api.me.assignments.notes.store', $recipientId), ['body' => 'Sharing was revoked.'])
            ->assertNotFound();
    }

    public function test_revoked_consent_blocks_task_submission_and_unlinks_personal_practice(): void
    {
        [$teacher, $student] = $this->classroom();
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();
        $recipientId = $created['recipients'][0]['id'];

        $this->actingAs($student)->postJson(route('api.me.assignments.start', $recipientId))->assertOk();

        GroupMembership::query()->where('user_id', $student->id)
            ->update(['analytics_consent_status' => AnalyticsConsentStatus::Revoked->value]);

        $this->actingAs($student)->postJson(route('api.me.assignments.start', $recipientId))->assertNotFound();
        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $recipientId))->assertNotFound();
        $this->actingAs($student)->postJson(route('api.me.self-assessments.store'), [
            'feeling' => 'need_help',
            'teacher_assignment_recipient_id' => $recipientId,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
        ])->assertUnprocessable();

        $session = $this->actingAs($student)->postJson(route('api.session.start'), [
            'surah_number' => 1,
            'ayah_number' => 1,
            'idempotency_key' => 'revoked-consent-personal-practice',
            'teacher_assignment_recipient_id' => $recipientId,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk()->json('session');

        $this->assertNull(UserSession::query()->findOrFail($session['id'])->teacher_assignment_recipient_id);
        $recipient = TeacherAssignmentRecipient::query()->findOrFail($recipientId);
        $this->assertNull($recipient->student_completed_at);
        $this->assertNotSame(AssignmentStatus::AwaitingConfirmation->value, $recipient->status);

        $row = collect($this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json('assignments'))
            ->firstWhere('id', $recipientId);
        $this->assertFalse($row['teacher_access']);

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))
            ->assertNotFound();
    }

    public function test_opening_an_assignment_thread_returns_the_persisted_read_state_and_feedback_is_idempotent(): void
    {
        [$teacher, $student, $hidden] = $this->classroom();
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();
        $recipientId = $created['recipients'][0]['id'];
        $clientMessageId = '02f85296-cac5-4d31-93c5-d2567549840f';

        $first = $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.notes.store', $recipientId), [
                'body' => 'Repeat ayah three slowly.',
                'client_message_id' => $clientMessageId,
            ])->assertCreated()->json('message');
        $second = $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.notes.store', $recipientId), [
                'body' => 'Repeat ayah three slowly.',
                'client_message_id' => $clientMessageId,
            ])->assertCreated()->json('message');

        $this->assertSame($first['id'], $second['id']);
        $this->assertSame(1, TeacherNote::query()->where('client_message_id', $clientMessageId)->count());
        $this->assertSame(1, $student->fresh()->notifications->filter(
            fn ($notification) => ($notification->data['source_key'] ?? null) === 'feedback:'.$first['id']
        )->count());

        $this->actingAs($student)->getJson(route('api.me.support'))
            ->assertOk()
            ->assertJsonPath('assignments.0.thread_unread_count', 1);

        $thread = $this->actingAs($student)
            ->getJson(route('api.me.assignments.messages.index', $recipientId))
            ->assertOk()
            ->assertJsonPath('thread_unread_count', 0)
            ->json('messages');
        $this->assertFalse($thread[0]['unread']);
        $this->assertSame('read', $thread[0]['delivery_status']);
        $this->assertNotNull(TeacherNote::query()->findOrFail($first['id'])->read_at);

        $this->actingAs($student)->getJson(route('api.me.support'))
            ->assertOk()
            ->assertJsonPath('assignments.0.thread_unread_count', 0);
        $this->actingAs($hidden)
            ->getJson(route('api.me.assignments.messages.index', $recipientId))
            ->assertForbidden();
    }

    public function test_feedback_inbox_consolidates_assignment_conversations_and_preserves_audio_and_history(): void
    {
        Storage::fake('user_files');
        [$teacher, $student, $hidden] = $this->classroom();
        $recipientIds = [];
        foreach ([[1, 1, 7], [2, 1, 5]] as [$surah, $from, $to]) {
            $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
                'kind' => 'practice',
                'hifz_category' => 'sabaq',
                'student_id' => $student->id,
                'surah_number' => $surah,
                'ayah_start' => $from,
                'ayah_end' => $to,
                'due_at' => today()->addDays(7)->toDateString(),
            ])->assertCreated()->json();
            $recipientIds[] = $created['recipients'][0]['id'];
        }

        $longBody = str_repeat('Read this passage carefully. ', 12);
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.notes.store', $recipientIds[0]), [
            'body' => $longBody,
            'client_message_id' => '869e713a-83ca-42ef-998e-b629c4a7a345',
        ])->assertCreated();
        $voice = $this->actingAs($teacher)->post(route('api.teacher.assignment-recipients.notes.store', $recipientIds[0]), [
            'audio' => UploadedFile::fake()->createWithContent(
                'feedback.wav',
                DemoRecitationAudio::silentWavBytes(900),
            ),
            'duration_ms' => 900,
        ], ['Accept' => 'application/json'])->assertCreated()->json('message');

        $secondWritten = $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.notes.store', $recipientIds[1]), [
            'body' => 'Focus on the final two ayahs.',
        ])->assertCreated()->json('message');
        $secondAssignmentId = TeacherAssignmentRecipient::query()->findOrFail($recipientIds[1])->teacher_assignment_id;
        $missing = new TeacherNote;
        $missing->forceFill([
            'teacher_id' => $teacher->id,
            'student_id' => $student->id,
            'organisation_id' => $teacher->organisation_id,
            'teacher_assignment_id' => $secondAssignmentId,
            'surah_number' => 2,
            'ayah_start' => 1,
            'ayah_end' => 5,
            'kind' => TeacherNoteKind::Feedback->value,
            'body' => '',
            'audio_disk' => 'user_files',
            'audio_path' => 'teacher-task-audio/missing.webm',
            'audio_mime' => 'audio/webm',
            'audio_duration_ms' => 1100,
        ])->save();

        $firstRecipient = TeacherAssignmentRecipient::query()->findOrFail($recipientIds[0]);
        $firstRecipient->forceFill([
            'status' => AssignmentStatus::Completed->value,
            'student_completed_at' => now()->subMinute(),
            'completed_at' => now(),
        ])->save();

        $support = $this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json();
        $inbox = collect($support['learning']['feedback_inbox']);
        $this->assertCount(2, $inbox);

        $firstPreview = $inbox->firstWhere('recipient_id', $recipientIds[0]);
        $this->assertSame($voice['id'], $firstPreview['id']);
        $this->assertSame('voice_feedback', $firstPreview['feedback_type']);
        $this->assertSame(2, $firstPreview['conversation_message_count']);
        $this->assertSame($recipientIds[0], $firstPreview['related_assignment']['recipient_id']);
        $this->assertTrue($firstPreview['audio']['available']);

        $missingPreview = $inbox->firstWhere('recipient_id', $recipientIds[1]);
        $this->assertSame($missing->id, $missingPreview['id']);
        $this->assertSame('voice_feedback', $missingPreview['feedback_type']);
        $this->assertSame('missing', $missingPreview['audio']['reason']);
        $this->assertSame(2, $missingPreview['conversation_message_count']);

        $completedThread = collect($support['assignments'])->firstWhere('id', $recipientIds[0]);
        $this->assertSame(AssignmentStatus::Completed->value, $completedThread['status']);
        $this->assertCount(2, $completedThread['messages']);
        $this->assertSame(trim($longBody), $completedThread['messages'][0]['body']);
        $this->actingAs($student)->get($voice['audio']['url'])->assertOk();
        $this->actingAs($hidden)->get($voice['audio']['url'])->assertNotFound();
        $this->actingAs($student)->get('/api/task-messages/'.$missing->id.'/audio')->assertNotFound();
        $this->assertSame('Focus on the final two ayahs.', TeacherNote::query()->findOrFail($secondWritten['id'])->body);
    }

    public function test_feedback_conversations_remain_separate_for_multiple_teachers(): void
    {
        [$teacher, $student, , $group] = $this->classroom();
        $secondTeacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $teacher->organisation_id,
            'name' => 'Second Teacher',
        ]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $secondTeacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        foreach ([[$teacher, 'First teacher feedback.'], [$secondTeacher, 'Second teacher feedback.']] as [$sender, $body]) {
            $this->actingAs($sender)->postJson(route('api.teacher.students.notes', $student), [
                'kind' => 'feedback',
                'body' => $body,
            ])->assertCreated();
        }

        $support = $this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json();
        $general = collect($support['learning']['feedback_inbox'])->where('source', 'general');
        $this->assertCount(2, $general);
        $this->assertEqualsCanonicalizing(
            [$teacher->id, $secondTeacher->id],
            $general->pluck('teacher_id')->all(),
        );
        $threads = collect($support['direct_threads'])->keyBy('teacher_id');
        $this->assertSame('First teacher feedback.', $threads[$teacher->id]['messages'][0]['body']);
        $this->assertSame('Second teacher feedback.', $threads[$secondTeacher->id]['messages'][0]['body']);
        $this->assertTrue($threads[$teacher->id]['messages'][0]['unread']);
    }

    public function test_teacher_audio_feedback_is_playable_listed_and_deletable(): void
    {
        Storage::fake('user_files');
        [$teacher, $student, $hidden] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();
        $recipientId = $created['recipients'][0]['id'];
        $assignmentId = $created['assignment']['id'];

        $voice = $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.notes.store', $recipientId), [
                'audio' => UploadedFile::fake()->createWithContent(
                    'feedback.webm',
                    hex2bin('1A45DFA39F4286810142F7810142F2810442F381084282847765626D4287810242858102').str_repeat("\0", 1024),
                ),
                'duration_ms' => 2800,
            ])
            ->assertCreated()
            ->assertJsonPath('message.audio.available', true)
            ->assertJsonPath('message.can_delete', true)
            ->assertJsonPath('message.passage.surah_number', 1)
            ->json('message');

        $this->actingAs($student)->get($voice['audio']['url'])->assertOk();
        $this->actingAs($hidden)->get($voice['audio']['url'])->assertNotFound();

        $inbox = $this->actingAs($student)
            ->getJson(route('api.me.support'))
            ->assertOk()
            ->json('learning.feedback_inbox');
        $this->assertNotEmpty(collect($inbox)->firstWhere('id', $voice['id']));
        $this->assertTrue((bool) collect($inbox)->firstWhere('id', $voice['id'])['audio']['available']);

        $standalone = $this->actingAs($teacher)->post(route('api.teacher.students.notes', $student), [
            'kind' => 'feedback',
            'body' => 'Focus on the last ayah.',
            'teacher_assignment_id' => $assignmentId,
            'surah_number' => 1,
            'ayah_start' => 5,
            'ayah_end' => 7,
            'audio' => UploadedFile::fake()->createWithContent(
                'standalone.webm',
                hex2bin('1A45DFA39F4286810142F7810142F2810442F381084282847765626D4287810242858102').str_repeat("\0", 1024),
            ),
            'duration_ms' => 1900,
        ])->assertCreated()->json();
        $this->assertTrue((bool) ($standalone['audio']['available'] ?? false));
        $this->actingAs($student)->get($standalone['audio']['url'])->assertOk();

        $this->actingAs($hidden)
            ->deleteJson(route('api.teacher.notes.destroy', $voice['id']))
            ->assertForbidden();
        $otherTeacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $teacher->organisation_id,
        ]);
        $this->actingAs($otherTeacher)
            ->deleteJson(route('api.teacher.notes.destroy', $voice['id']))
            ->assertNotFound();
        $this->actingAs($teacher)
            ->deleteJson(route('api.teacher.notes.destroy', $voice['id']))
            ->assertOk()
            ->assertJsonPath('removed', true);
        $this->actingAs($student)->get($voice['audio']['url'])->assertNotFound();
    }

    public function test_completed_task_can_be_practised_again_and_keeps_the_new_attempt_count(): void
    {
        [$teacher, $student] = $this->classroom();
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();
        $recipientId = $created['recipients'][0]['id'];

        $this->actingAs($student)->postJson(route('api.me.assignments.start', $recipientId))->assertOk();
        foreach (['first', 'again'] as $index => $label) {
            $session = $this->actingAs($student)->postJson(route('api.session.start'), [
                'surah_number' => 1,
                'ayah_number' => 1,
                'idempotency_key' => "completed-task-{$label}",
                'teacher_assignment_recipient_id' => $recipientId,
                'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
            ])->assertOk()->json('session');
            $this->actingAs($student)->postJson(route('api.session.end'), [
                'session_id' => $session['id'],
                'idempotency_key' => "completed-task-{$label}-end",
                'range_complete' => true,
                'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
            ])->assertOk();

            if ($index === 0) {
                $this->actingAs($student)->postJson(route('api.me.assignments.complete', $recipientId))->assertOk();
                $this->actingAs($teacher)
                    ->postJson(route('api.teacher.assignment-recipients.approve', $recipientId))
                    ->assertOk();
            }
        }

        $support = $this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json('assignments.0');
        $this->assertSame(AssignmentStatus::Completed->value, $support['status']);
        $this->assertSame(2, $support['progress']['activity_count']);
        $this->assertSame(2, $support['progress']['completion_count']);
        $this->assertStringContainsString('assignment_recipient='.$recipientId, $support['href']);
    }

    public function test_repeat_practice_does_not_reopen_a_legacy_approved_assignment_without_started_at(): void
    {
        [$teacher, $student] = $this->classroom();
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ])->assertCreated()->json();
        $recipientId = $created['recipients'][0]['id'];
        $recipient = TeacherAssignmentRecipient::query()->findOrFail($recipientId);
        $recipient->forceFill([
            'status' => AssignmentStatus::Completed->value,
            'started_at' => null,
            'student_completed_at' => now()->subMinute(),
            'completed_at' => now(),
        ])->save();

        $this->actingAs($student)->postJson(route('api.session.start'), [
            'surah_number' => 1,
            'ayah_number' => 1,
            'idempotency_key' => 'legacy-approved-repeat-practice',
            'teacher_assignment_recipient_id' => $recipientId,
            'metadata' => ['config' => ['chapterId' => 1, 'rangeStart' => 1, 'rangeEnd' => 7]],
        ])->assertOk();

        $recipient->refresh();
        $this->assertSame(AssignmentStatus::Completed->value, $recipient->status->value);
        $this->assertNull($recipient->started_at);
        $this->actingAs($student)->getJson(route('api.me.support'))
            ->assertOk()
            ->assertJsonPath('assignments.0.status', AssignmentStatus::Completed->value)
            ->assertJsonPath('assignments.0.workflow_state', 'completed');
    }

    public function test_date_only_task_is_not_overdue_until_after_its_due_day(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->toDateString(),
        ])->assertCreated()->json();

        $rows = $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data');
        $this->assertSame(AssignmentStatus::Pending->value, $rows[0]['recipients'][0]['status']);

        $recipient = TeacherAssignmentRecipient::query()->findOrFail($created['recipients'][0]['id']);
        $recipient->assignment->forceFill(['due_at' => today()->subDay()->toDateString()])->save();

        $rows = $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data');
        $this->assertSame(AssignmentStatus::Pending->value, $rows[0]['recipients'][0]['status']);
        $this->assertTrue($rows[0]['recipients'][0]['task_overdue_overlay']);
    }

    public function test_teacher_can_edit_or_remove_only_an_unstarted_task(): void
    {
        [$teacher, $student] = $this->classroom();
        $otherTeacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $teacher->organisation_id,
        ]);
        $input = $this->assignmentInput([
            'student_id' => $student->id,
            'repetition_target' => 1,
        ]);
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $input)->assertCreated()->json();
        $id = $created['assignment']['id'];
        $recipientId = $created['recipients'][0]['id'];

        $this->assertTrue($this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->json('data.0.can_manage'));
        $updated = $this->actingAs($teacher)->putJson(route('api.teacher.assignments.update', $id), [
            'kind' => 'ai_recite',
            'hifz_category' => 'sabqi',
            'surah_number' => 1,
            'ayah_start' => 2,
            'ayah_end' => 4,
            'repetition_target' => 2,
            'due_at' => today()->addDays(7)->toDateString(),
            'feedback' => 'Use a measured pace.',
        ])->assertOk()->json('assignment');
        $this->assertSame('ai_recite', $updated['kind']);
        $this->assertSame(2, $updated['ayah_start']);
        $this->assertSame('Use a measured pace.', $updated['feedback']);

        $this->actingAs($otherTeacher)->putJson(route('api.teacher.assignments.update', $id), $input)->assertNotFound();
        $this->actingAs($otherTeacher)->deleteJson(route('api.teacher.assignments.destroy', $id))->assertNotFound();

        $this->actingAs($student)->postJson(route('api.me.assignments.start', $recipientId))->assertOk();
        $this->assertFalse($this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->json('data.0.can_manage'));
        $this->actingAs($teacher)->putJson(route('api.teacher.assignments.update', $id), $input)->assertStatus(422);
        $this->actingAs($teacher)->deleteJson(route('api.teacher.assignments.destroy', $id))->assertStatus(422);
        $this->assertDatabaseHas('teacher_assignments', ['id' => $id, 'ayah_start' => 2]);

        $unused = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $input)->assertCreated()->json('assignment.id');
        $this->actingAs($teacher)->deleteJson(route('api.teacher.assignments.destroy', $unused))->assertOk()->assertJsonPath('removed', true);
        $this->assertDatabaseMissing('teacher_assignments', ['id' => $unused]);
    }

    public function test_existing_learner_dashboard_still_loads(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('progress.dashboard'))->assertOk();
        $this->actingAs($user)->getJson(route('api.me.support'))->assertNotFound();
        $this->actingAs($user)->getJson(route('api.me.circle'))->assertNotFound();

        $student = User::factory()->create([
            'account_role' => AccountRole::Student->value,
        ]);
        $this->actingAs($student)->getJson(route('api.me.circle'))->assertOk();
    }

    public function test_attendance_is_teacher_recorded_roster_scoped_and_does_not_change_task_status(): void
    {
        [$teacher, $student, $hidden, $group] = $this->classroom();
        $due = today()->subDay()->toDateString();

        $week = $this->actingAs($teacher)->getJson(route('api.teacher.attendance'))->assertOk()->json();
        $this->assertSame($group->id, $week['group_id']);
        $this->assertSame('teacher_recorded', $week['source']);
        $this->assertSame([$student->id], array_column($week['students'], 'id'));

        $assignment = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'manzil',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => $due,
        ])->assertCreated()->json();
        $this->assertSame('manzil', $assignment['assignment']['hifz_category']);
        $this->assertSame('pending', $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data.0.recipients.0.status'));
        $this->assertTrue($this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data.0.recipients.0.task_overdue_overlay'));

        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $hidden]), [
            'date' => $due,
            'status' => 'absent',
        ])->assertNotFound();
        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => $due,
            'status' => 'absent',
        ])->assertOk();

        $this->assertSame('pending', $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data.0.recipients.0.status'));
        $this->assertTrue($this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data.0.recipients.0.task_overdue_overlay'));
        $profile = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', $student))->assertOk()->json('payload');
        $this->assertSame('absent', $profile['attendance'][0]['status']);
        $this->assertSame('teacher_recorded', $profile['attendance'][0]['source']);
        $this->assertSame(1, $profile['metrics']['assignments']['overdue']);
        $this->assertArrayNotHasKey('attendance_hold', $profile['metrics']['assignments']);

        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => today()->subDays(8)->toDateString(),
            'status' => 'absent',
        ])->assertOk();
        $rosterStudent = collect($this->actingAs($teacher)->getJson(route('api.teacher.students'))->assertOk()->json('data'))->firstWhere('id', $student->id);
        $this->assertTrue($rosterStudent['repeated_absence']);
        $this->assertTrue($rosterStudent['needs_attention']);

        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => $due,
            'status' => 'late',
        ])->assertOk()->assertJsonPath('source', 'teacher_recorded');
        $this->assertSame(1, TeacherAttendanceRecord::query()->where('teacher_id', $teacher->id)->where('student_id', $student->id)->whereDate('attendance_date', $due)->count());
        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => $due,
            'status' => 'clear',
        ])->assertOk()->assertJsonPath('source', 'teacher_recorded');
        $this->assertSame('pending', $this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data.0.recipients.0.status'));
        $this->assertTrue($this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->assertOk()->json('data.0.recipients.0.task_overdue_overlay'));
    }

    public function test_attendance_notes_percentages_filters_and_learner_summary(): void
    {
        [$teacher, $student, $hidden, $group] = $this->classroom();
        $monthStart = today()->copy()->startOfMonth();
        $dayA = $monthStart->copy()->addDays(min(5, max(0, today()->day - 3)))->toDateString();
        $dayB = Carbon::parse($dayA)->addDay()->toDateString();
        if ($dayB > today()->toDateString()) {
            $dayB = today()->toDateString();
            $dayA = Carbon::parse($dayB)->subDay()->toDateString();
        }

        $this->actingAs($student)->getJson(route('api.me.support'))
            ->assertOk()
            ->assertJsonMissingPath('attendance');

        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => $dayA,
            'status' => 'present',
            'notes' => 'On time for sabqi',
        ])->assertOk()
            ->assertJsonPath('notes', 'On time for sabqi')
            ->assertJsonPath('source', 'teacher_recorded');

        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => $dayB,
            'status' => 'absent',
        ])->assertOk();

        $this->assertSame('On time for sabqi', TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->whereDate('attendance_date', $dayA)
            ->value('notes'));

        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => $dayA,
            'status' => 'late',
            'notes' => 'Arrived after Fatiha',
        ])->assertOk()
            ->assertJsonPath('status', 'late')
            ->assertJsonPath('notes', 'Arrived after Fatiha');

        $updated = TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->whereDate('attendance_date', $dayA)
            ->get();
        $this->assertCount(1, $updated);
        $this->assertSame('late', $updated->first()->status);
        $this->assertSame('Arrived after Fatiha', $updated->first()->notes);

        $filtered = $this->actingAs($teacher)->getJson(route('api.teacher.attendance', [
            'group_id' => $group->id,
            'month' => today()->format('Y-m'),
            'student_id' => $student->id,
        ]))->assertOk()->json();
        $this->assertSame([$student->id], array_column($filtered['students'], 'id'));
        $this->assertSame('late', $filtered['students'][0]['attendance'][$dayA] ?? null);
        $this->assertSame('Arrived after Fatiha', $filtered['students'][0]['notes'][$dayA] ?? null);

        $this->actingAs($teacher)->getJson(route('api.teacher.attendance', [
            'group_id' => $group->id,
            'month' => today()->format('Y-m'),
            'student_id' => $hidden->id,
        ]))->assertNotFound();

        $profile = $this->actingAs($teacher)->getJson(route('api.teacher.students.show', $student))->assertOk()->json('payload');
        $this->assertSame(50, $profile['attendance_summary']['rate_percent']);
        $this->assertSame(2, $profile['attendance_summary']['total']);
        $this->assertTrue(collect($profile['attendance'])->contains(fn (array $row) => $row['status'] === 'late'));
        $this->assertTrue(collect($profile['attendance'])->contains(fn (array $row) => ($row['notes'] ?? null) === 'Arrived after Fatiha'));

        $report = $this->actingAs($teacher)->getJson(route('api.teacher.students.report', $student))->assertOk()->json();
        $this->assertSame(50, $report['attendance']['rate_percent']);
        $this->assertSame(1, $report['attendance']['late']);
        $this->assertSame(1, $report['attendance']['absent']);
        $this->assertSame(2, $report['attendance']['total']);

        $support = $this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json();
        $this->assertSame(50, $support['attendance']['rate_percent']);
        $this->assertSame(2, $support['attendance']['total']);
        $this->assertNotEmpty($support['attendance']['recent']);

        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => $dayA,
            'status' => 'clear',
        ])->assertOk();
        $this->assertSame(0, TeacherAttendanceRecord::query()
            ->where('teacher_id', $teacher->id)
            ->where('student_id', $student->id)
            ->whereDate('attendance_date', $dayA)
            ->count());

        $afterClear = $this->actingAs($teacher)->getJson(route('api.teacher.students.report', $student))->assertOk()->json('attendance');
        $this->assertSame(0, $afterClear['rate_percent']);
        $this->assertSame(1, $afterClear['total']);
        $this->assertSame(1, $afterClear['absent']);
    }

    public function test_attendance_month_payload_includes_partial_week_padding(): void
    {
        [$teacher, $student, $hidden, $group] = $this->classroom();
        Carbon::setTestNow(Carbon::parse('2026-12-02 10:00:00', config('app.timezone')));
        $priorWeekDay = '2026-11-30';

        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => $priorWeekDay,
            'status' => 'present',
        ])->assertOk();

        $month = $this->actingAs($teacher)->getJson(route('api.teacher.attendance', [
            'group_id' => $group->id,
            'month' => '2026-12',
        ]))->assertOk()->json();

        $this->assertContains($priorWeekDay, $month['days']);
        $this->assertSame('present', $month['students'][0]['attendance'][$priorWeekDay] ?? null);

        Carbon::setTestNow();
    }

    public function test_teacher_can_bulk_mark_attendance_in_one_request(): void
    {
        [$teacher, $student, $hidden, $group] = $this->classroom();
        $date = today()->toDateString();

        $this->actingAs($teacher)->postJson(route('api.teacher.attendance.bulk', $group), [
            'date' => $date,
            'status' => 'present',
            'student_ids' => [$student->id, $hidden->id],
        ])->assertOk()->assertJsonCount(1, 'saved');

        $bulk = $this->actingAs($teacher)->postJson(route('api.teacher.attendance.bulk', $group), [
            'date' => $date,
            'status' => 'present',
            'student_ids' => [$student->id],
        ])->assertOk()->json();

        $this->assertSame('present', $bulk['status']);
        $this->assertCount(1, $bulk['saved']);
        $this->assertSame($student->id, $bulk['saved'][0]['student_id']);

        $overview = $this->actingAs($teacher)->getJson(route('api.teacher.overview'))->assertOk()->json('snapshot');
        $this->assertSame(0, $overview['attendance_unmarked_today']);
    }

    public function test_attendance_change_invalidates_cached_teacher_overview(): void
    {
        [$teacher, $student, $hidden, $group] = $this->classroom();
        cache()->flush();
        $date = today()->toDateString();

        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))->assertOk();
        $before = $this->actingAs($teacher)->getJson(route('api.teacher.overview'))->assertOk()->json('snapshot.attendance_unmarked_today');

        $this->actingAs($teacher)->postJson(route('api.teacher.attendance.bulk', $group), [
            'date' => $date,
            'status' => 'present',
            'student_ids' => [$student->id],
        ])->assertOk();

        $after = $this->actingAs($teacher)->getJson(route('api.teacher.overview'))->assertOk()->json('snapshot.attendance_unmarked_today');
        $this->assertSame(0, $after);
        if ($before > 0) {
            $this->assertNotSame($before, $after);
        }
    }

    public function test_teacher_can_schedule_a_lesson_without_marking_students_absent(): void
    {
        [$teacher, $student, $hidden, $group] = $this->classroom();
        $date = today()->addDay()->toDateString();

        $this->actingAs($teacher)->postJson(route('api.teacher.attendance.lessons.store', $group), [
            'date' => $date,
            'title' => 'Sabqi circle',
        ])->assertCreated()
            ->assertJsonPath('title', 'Sabqi circle')
            ->assertJsonPath('date', $date);

        $this->assertDatabaseHas('teacher_lessons', [
            'teacher_id' => $teacher->id,
            'learning_group_id' => $group->id,
            'title' => 'Sabqi circle',
        ]);
        $this->assertSame(0, TeacherAttendanceRecord::query()->where('teacher_id', $teacher->id)->count());

        $month = $this->actingAs($teacher)->getJson(route('api.teacher.attendance', [
            'group_id' => $group->id,
            'month' => today()->addDay()->format('Y-m'),
        ]))->assertOk()->json();
        $this->assertSame('Sabqi circle', $month['lessons'][0]['title'] ?? null);
        $this->assertSame([], $month['students'][0]['attendance'] ?? null);

        $this->actingAs($teacher)->putJson(route('api.teacher.attendance.set', [$group, $student]), [
            'date' => $date,
            'status' => 'present',
        ])->assertUnprocessable();
    }

    public function test_hifz_category_is_required_for_new_tasks(): void
    {
        [$teacher, $student] = $this->classroom();
        $payload = [
            'kind' => 'practice',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ];
        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $payload)
            ->assertUnprocessable()->assertJsonValidationErrors('hifz_category');
        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), $payload + ['hifz_category' => 'other'])
            ->assertUnprocessable()->assertJsonValidationErrors('hifz_category');
    }

    public function test_unresolved_duplicate_task_is_rejected_but_completed_history_is_preserved(): void
    {
        [$teacher, $student] = $this->classroom();
        $payload = [
            'kind' => 'practice',
            'hifz_category' => 'sabqi',
            'student_id' => $student->id,
            'surah_number' => 2,
            'ayah_start' => 1,
            'ayah_end' => 5,
            'due_at' => today()->addDays(7)->toDateString(),
            'repetition_target' => 1,
        ];

        $created = $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignments.store'), $payload)
            ->assertCreated()
            ->json();
        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignments.store'), $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('assignment');

        $recipient = TeacherAssignmentRecipient::query()->findOrFail($created['recipients'][0]['id']);
        $recipient->forceFill([
            'status' => AssignmentStatus::Completed->value,
            'completed_at' => now(),
            'student_completed_at' => now(),
        ])->save();

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignments.store'), $payload)
            ->assertCreated();
        $this->assertSame(2, TeacherAssignmentRecipient::query()->where('student_id', $student->id)->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function test_coaching_activities_reuse_the_existing_task_flow(): void
    {
        [$teacher, $student] = $this->classroom();
        $due = today()->addDays(4)->toDateString();

        $nazra = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'ai_recite',
            'hifz_category' => 'sabqi',
            'activity' => 'nazra',
            'recording_required' => false,
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 2,
            'due_at' => $due,
        ])->assertCreated()->json();
        $this->assertSame('nazra', $nazra['assignment']['activity']);
        $this->assertSame('practice', $nazra['assignment']['kind']);
        $this->assertFalse($nazra['assignment']['recording_required']);

        $hifz = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'activity' => 'hifz',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 3,
            'ayah_end' => 4,
            'due_at' => $due,
        ])->assertCreated()->json();
        $this->assertSame('hifz', $hifz['assignment']['activity']);
        $this->assertTrue($hifz['assignment']['recording_required']);
        $this->assertSame('ai_recite', $hifz['assignment']['kind']);

        $tajweed = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabqi',
            'activity' => 'tajweed',
            'recording_required' => false,
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 5,
            'ayah_end' => 5,
            'due_at' => $due,
        ])->assertCreated()->json();
        $this->assertTrue($tajweed['assignment']['recording_required']);
        $this->assertSame('ai_recite', $tajweed['assignment']['kind']);

        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabqi',
            'activity' => 'revision',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 6,
            'ayah_end' => 7,
            'due_at' => $due,
        ])->assertCreated()
            ->assertJsonPath('assignment.activity', 'revision')
            ->assertJsonPath('assignment.kind', 'practice')
            ->assertJsonPath('assignment.recording_required', false);

        $recitationCheck = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'ai_recite',
            'hifz_category' => 'sabqi',
            'recording_required' => false,
            'student_id' => $student->id,
            'surah_number' => 2,
            'ayah_start' => 1,
            'ayah_end' => 2,
            'due_at' => $due,
        ])->assertCreated()->json();
        $this->assertNull($recitationCheck['assignment']['activity']);
        $this->assertSame('ai_recite', $recitationCheck['assignment']['kind']);
        $this->assertFalse($recitationCheck['assignment']['recording_required']);

        $nazraStart = $this->actingAs($student)->postJson(route('api.me.assignments.start', $nazra['recipients'][0]['id']))->assertOk()->json();
        $this->assertStringNotContainsString('ai_check=1', $nazraStart['href']);
        $tajweedStart = $this->actingAs($student)->postJson(route('api.me.assignments.start', $tajweed['recipients'][0]['id']))->assertOk()->json();
        $this->assertStringContainsString('ai_check=1', $tajweedStart['href']);
        $recitationStart = $this->actingAs($student)->postJson(route('api.me.assignments.start', $recitationCheck['recipients'][0]['id']))->assertOk()->json();
        $this->assertStringContainsString('ai_check=1', $recitationStart['href']);

        $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'activity' => 'pronunciation-score',
            'student_id' => $student->id,
            'surah_number' => 2,
            'ayah_start' => 1,
            'ayah_end' => 1,
            'due_at' => $due,
        ])->assertStatus(422);
    }

    private function assignmentInput(array $overrides = []): array
    {
        return array_merge([
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'due_at' => today()->addDays(7)->toDateString(),
        ], $overrides);
    }

    public function test_completion_counts_and_notices_follow_the_assignment_kind(): void
    {
        [$teacher, $student] = $this->classroom();

        $practice = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'activity' => 'revision',
            'hifz_category' => 'sabqi',
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 7,
            'repetition_target' => 2,
            'due_at' => today()->addDays(3)->toDateString(),
        ])->assertCreated()->json();

        $practiceRecipientId = $practice['recipients'][0]['id'];
        $this->assertSame('NOT_STARTED', $practice['recipients'][0]['task_state_display']);
        $this->assertSame('not_started', $practice['recipients'][0]['assignment_state']);
        $this->assertSame('scheduled', $practice['recipients'][0]['revision_state']);

        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $practiceRecipientId,
            'attempt_number' => 1,
            'accuracy_percent' => 90,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 7],
        ]);

        $practiceSupport = $this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json();
        $practiceProgress = $practiceSupport['assignments'][0]['progress'];
        $this->assertSame(0, $practiceProgress['completed']);
        $this->assertSame(0, $practiceProgress['activity_count']);
        $this->assertNull($practiceProgress['attempt_count']);
        $this->assertSame(0, $practiceProgress['completion_count']);

        UserSession::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $practiceRecipientId,
            'surah_number' => 1,
            'ayah_number' => 1,
            'status' => 'completed',
            'is_onboarding_example' => false,
            'last_activity_at' => now(),
            'ended_at' => now(),
        ]);

        $practiceSupport = $this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json();
        $practiceProgress = $practiceSupport['assignments'][0]['progress'];
        $this->assertSame(1, $practiceProgress['completion_count']);
        $this->assertSame(1, $practiceProgress['activity_count']);
        $this->assertNull($practiceProgress['attempt_count']);
        $this->assertSame('IN_PROGRESS', $practiceSupport['assignments'][0]['task_state_display']);

        $started = $this->actingAs($student)
            ->postJson(route('api.me.assignments.start', $practiceRecipientId))
            ->assertOk()
            ->json();
        $this->assertSame('IN_PROGRESS', $started['recipient']['task_state_display']);

        $notices = $student->fresh()->notifications->pluck('data');
        $revisionNotice = $notices->first(fn ($data) => ($data['type'] ?? null) === 'revision');
        $deadlineNotice = $notices->first(fn ($data) => ($data['type'] ?? null) === 'deadline');
        $this->assertNotNull($revisionNotice);
        $this->assertNotNull($deadlineNotice);
        $this->assertStringContainsString('2 required practice attempts', $revisionNotice['body']);
        $this->assertStringContainsString('One completed practice session counts.', $deadlineNotice['body']);

        $recite = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'ai_recite',
            'activity' => 'hifz',
            'hifz_category' => 'sabaq',
            'recording_required' => true,
            'student_id' => $student->id,
            'surah_number' => 2,
            'ayah_start' => 1,
            'ayah_end' => 5,
            'repetition_target' => 1,
            'due_at' => today()->addDays(4)->toDateString(),
        ])->assertCreated()->json();

        $reciteRecipientId = $recite['recipients'][0]['id'];
        UserSession::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $reciteRecipientId,
            'surah_number' => 2,
            'ayah_number' => 1,
            'status' => 'completed',
            'is_onboarding_example' => false,
            'last_activity_at' => now(),
            'ended_at' => now(),
        ]);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $reciteRecipientId,
            'attempt_number' => 1,
            'accuracy_percent' => null,
            'band' => 'unavailable',
            'ayah_range' => ['surah' => 2, 'from' => 1, 'to' => 5],
        ]);

        $reciteSupport = collect($this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json('assignments'))
            ->first(fn ($row) => (int) $row['id'] === (int) $reciteRecipientId);
        $this->assertSame(0, $reciteSupport['progress']['attempt_count']);
        $this->assertNull($reciteSupport['progress']['completion_count']);

        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $reciteRecipientId,
            'attempt_number' => 2,
            'accuracy_percent' => 80,
            'band' => 'mixed',
            'ayah_range' => ['surah' => 2, 'from' => 1, 'to' => 5],
        ]);

        $reciteSupport = collect($this->actingAs($student)->getJson(route('api.me.support'))->assertOk()->json('assignments'))
            ->first(fn ($row) => (int) $row['id'] === (int) $reciteRecipientId);
        $this->assertSame(1, $reciteSupport['progress']['attempt_count']);
        $this->assertSame(1, $reciteSupport['progress']['activity_count']);
        $this->assertNull($reciteSupport['progress']['completion_count']);
        $this->assertSame('IN_PROGRESS', $reciteSupport['task_state_display']);
        $this->assertSame('target_met', $reciteSupport['ai_practice_state']);
        $this->assertSame('in_progress', $reciteSupport['assignment_state']);
        $this->assertNull($reciteSupport['teacher_review_state']);

        $hifzNotice = $student->fresh()->notifications
            ->pluck('data')
            ->first(fn ($data) => ($data['teacher_assignment_recipient_id'] ?? null) === $reciteRecipientId && ($data['type'] ?? null) === 'deadline');
        $this->assertNotNull($hifzNotice);
        $this->assertStringContainsString('1 required AI wording check', $hifzNotice['body']);
        $this->assertStringContainsString('Only a scored check on this passage counts.', $hifzNotice['body']);
        $this->assertFalse($student->fresh()->notifications->contains(
            fn ($notification) => ($notification->data['teacher_assignment_recipient_id'] ?? null) === $reciteRecipientId
                && ($notification->data['type'] ?? null) === 'revision'
        ));
    }

    public function test_teacher_assignment_can_include_optional_listening_settings_in_start_links(): void
    {
        [$teacher, $student] = $this->classroom();

        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'activity' => 'hifz',
            'recording_required' => false,
            'student_id' => $student->id,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
            'due_at' => today()->addDays(3)->toDateString(),
            'session_settings' => [
                'reciter' => 'ar.husary',
                'speed' => 0.75,
                'repetitions' => 3,
                'technique' => 'talqin',
            ],
        ])->assertCreated()->json();

        $this->assertSame('ar.husary', data_get($created, 'assignment.session_settings.reciter'));
        $this->assertSame('Mahmoud Khalil Al-Husary', data_get($created, 'assignment.session_settings.reciter_label'));

        $recipientId = (int) $created['recipients'][0]['id'];
        $learner = $this->actingAs($student)->getJson(route('api.me.support'))
            ->assertOk()
            ->json('assignments.0');

        $this->assertStringContainsString('reciter=ar.husary', (string) ($learner['href'] ?? ''));
        $this->assertStringContainsString('speed=0.75', (string) ($learner['href'] ?? ''));
        $this->assertStringContainsString('practice_tool=talqin', (string) ($learner['listen_href'] ?? ''));

        $without = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'practice',
            'hifz_category' => 'sabaq',
            'activity' => 'hifz',
            'recording_required' => false,
            'student_id' => $student->id,
            'surah_number' => 2,
            'ayah_start' => 1,
            'ayah_end' => 3,
            'due_at' => today()->addDays(4)->toDateString(),
        ])->assertCreated()->json('recipients.0');

        $this->assertNull($without['listen_href'] ?? null);
    }

    public function test_class_performance_payload_is_exposed_on_overview_and_students(): void
    {
        [$teacher, $student] = $this->classroom();
        UserSession::query()->create([
            'user_id' => $student->id,
            'surah_number' => 1,
            'ayah_number' => 1,
            'status' => 'completed',
            'last_activity_at' => now(),
        ]);
        cache()->flush();

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonStructure([
                'class_performance' => [
                    'total',
                    'on_track',
                    'improving',
                    'requires_support',
                    'behind_plan',
                    'insufficient_evidence',
                ],
            ]);

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.students'))
            ->assertOk()
            ->assertJsonPath('meta.class_performance.total', 1)
            ->assertJsonStructure([
                'data' => [
                    [
                        'learning_status' => ['key', 'reason'],
                        'revision_consistency',
                    ],
                ],
            ]);
    }

    public function test_learner_assignment_list_counts_due_windows_and_multiple_teacher_memberships(): void
    {
        [$firstTeacher, $student, $otherStudent, $group] = $this->classroom();
        $secondTeacher = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $student->organisation_id,
        ]);
        OrganisationMembership::query()->create([
            'user_id' => $secondTeacher->id,
            'organisation_id' => $student->organisation_id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
            'decided_by' => $firstTeacher->id,
            'decided_at' => now(),
        ]);
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $secondTeacher->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        $create = function (User $teacher, int $ayah, string $due) use ($student): int {
            return (int) $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
                'kind' => 'practice',
                'hifz_category' => 'sabaq',
                'student_id' => $student->id,
                'surah_number' => 1,
                'ayah_start' => $ayah,
                'ayah_end' => $ayah,
                'due_at' => $due,
                'repetition_target' => 1,
            ])->assertCreated()->json('recipients.0.id');
        };
        $todayId = $create($firstTeacher, 1, today()->toDateString());
        $upcomingId = $create($secondTeacher, 2, today()->addDay()->toDateString());

        $all = $this->actingAs($student)->getJson(route('api.me.assignments.index', ['status' => 'todo']))->assertOk()->json();
        $this->assertSame(2, $all['counts']['todo']);
        $this->assertSame(2, $all['total']);
        $this->assertSame([$todayId, $upcomingId], array_column($all['assignments'], 'id'));
        $this->assertCount(2, $all['teachers']);
        $this->assertSame($firstTeacher->name, $all['assignments'][0]['teacher_name'] ?? null);
        $this->assertSame($secondTeacher->name, $all['assignments'][1]['teacher_name'] ?? null);

        $today = $this->actingAs($student)->getJson(route('api.me.assignments.index', ['status' => 'todo', 'due' => 'today']))->assertOk()->json();
        $this->assertSame(1, $today['total']);
        $this->assertSame($todayId, $today['assignments'][0]['id']);
        $this->assertSame(2, $today['counts']['todo']);

        $teacherOnly = $this->actingAs($student)->getJson(route('api.me.assignments.index', ['status' => 'todo', 'teacher_id' => $secondTeacher->id]))->assertOk()->json();
        $this->assertSame(1, $teacherOnly['counts']['todo']);
        $this->assertSame($upcomingId, $teacherOnly['assignments'][0]['id']);

        $combined = $this->actingAs($student)->getJson(route('api.me.assignments.index', ['status' => 'actionable', 'sort' => 'recent']))->assertOk()->json();
        $this->assertSame(2, $combined['counts']['actionable']);
        $this->assertSame(2, $combined['total']);
        $everything = $this->actingAs($student)->getJson(route('api.me.assignments.index', ['status' => 'all']))->assertOk()->json();
        $this->assertSame(2, $everything['counts']['all']);
        $this->assertSame(2, $everything['total']);

        $this->actingAs($otherStudent)->getJson(route('api.me.assignments.show', $todayId))->assertNotFound();
    }

    public function test_reopening_preserves_history_and_requires_a_new_submission_cycle(): void
    {
        [$teacher, $student, $recipient] = $this->approvedHomeworkForReopening();
        $body = ['note' => 'Practise again.', 'review_version' => 1, 'client_request_id' => (string) Str::uuid()];
        $url = route('api.teacher.assignment-recipients.reopen', $recipient);
        $this->actingAs($teacher)->postJson($url, $body)->assertOk()
            ->assertJsonPath('recipient.review_state', 'needs_correction')
            ->assertJsonPath('recipient.review_version', 2)
            ->assertJsonPath('recipient.progress.completed', 0)
            ->assertJsonPath('recipient.completed_at', null)
            ->assertJsonPath('recipient.completion_evidence.reviews.0.kind', 'approved')
            ->assertJsonPath('recipient.completion_evidence.reviews.1.kind', 'reopened')
            ->assertJsonPath('recipient.completion_evidence.reviews.1.teacher_id', $teacher->id);
        $this->postJson($url, $body)->assertOk()->assertJsonPath('recipient.review_version', 2);
        $this->postJson(route('api.teacher.assignment-recipients.approve', $recipient))->assertUnprocessable();
        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $recipient))->assertUnprocessable();
        app(TeacherAssignmentService::class)->refreshStatuses($teacher, [$student->id]);
        $this->assertSame(AssignmentStatus::InProgress, $recipient->fresh()->status);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id, 'teacher_assignment_recipient_id' => $recipient->id,
            'attempt_number' => 2, 'accuracy_percent' => 95, 'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
        $this->postJson(route('api.me.assignments.complete', $recipient))->assertOk();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $recipient))
            ->assertOk()->assertJsonPath('recipient.review_state', 'approved')->assertJsonPath('recipient.review_version', 3);
        // A delayed retry of the first reopening must never undo the new approval.
        $this->postJson($url, $body)->assertOk()->assertJsonPath('recipient.review_state', 'approved');
        $body['client_request_id'] = (string) Str::uuid();
        $this->postJson($url, $body)->assertUnprocessable();
        $body['review_version'] = 3;
        $this->postJson($url, $body)->assertOk()->assertJsonPath('recipient.review_version', 4)
            ->assertJsonPath('recipient.progress.completed', 0);
        $this->assertCount(2, $recipient->fresh()->completion_evidence['submissions']);
    }

    public function test_reopening_requires_owner_consent_and_completed_state(): void
    {
        [$teacher, $student, $recipient] = $this->approvedHomeworkForReopening();
        $body = ['review_version' => 1, 'client_request_id' => (string) Str::uuid()];
        $url = route('api.teacher.assignment-recipients.reopen', $recipient);
        $other = User::factory()->create(['account_role' => AccountRole::Teacher->value]);
        $this->actingAs($other)->postJson($url, $body)->assertNotFound();
        $this->actingAs($student)->postJson($url, $body)->assertForbidden();
        $this->actingAs($teacher)->postJson($url, ['review_version' => 1])->assertUnprocessable();
        $recipient->forceFill(['status' => AssignmentStatus::AwaitingConfirmation])->save();
        $this->postJson($url, $body)->assertUnprocessable();
        $recipient->forceFill(['status' => AssignmentStatus::Completed])->save();
        GroupMembership::query()->where('user_id', $student->id)->update(['analytics_consent_status' => AnalyticsConsentStatus::Revoked->value]);
        $this->postJson($url, $body)->assertNotFound();
        $this->assertSame(AssignmentStatus::Completed, $recipient->fresh()->status);
    }

    public function test_reopening_preserves_task_specific_audio_requirement(): void
    {
        Storage::fake('local');
        [$teacher, $student, $recipient] = $this->approvedHomeworkForReopening();
        $recipient->assignment->forceFill(['recording_required' => true])->save();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.reopen', $recipient), [
            'review_version' => 1, 'client_request_id' => (string) Str::uuid(),
        ])->assertOk();
        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $student->id, 'teacher_assignment_recipient_id' => $recipient->id,
            'attempt_number' => 2, 'accuracy_percent' => 95, 'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $recipient))
            ->assertUnprocessable()->assertJsonValidationErrors('audio');
        $bytes = DemoRecitationAudio::silentWavBytes(800);
        Storage::disk('local')->put('reopen.wav', $bytes);
        $attempt->forceFill(['audio_disk' => 'local', 'audio_path' => 'reopen.wav', 'audio_mime' => 'audio/wav',
            'audio_bytes' => strlen($bytes), 'audio_duration_ms' => 800, 'audio_expires_at' => now()->addDay()])->save();
        $this->postJson(route('api.me.assignments.complete', $recipient))->assertOk();
    }

    public function test_reopening_reactivates_completed_plan_and_reminder(): void
    {
        [$teacher, $student, $recipient] = $this->approvedHomeworkForReopening();
        $plan = new LearningPlan;
        $plan->forceFill(['teacher_id' => $teacher->id, 'student_id' => $student->id,
            'organisation_id' => $teacher->organisation_id, 'title' => 'Reopening plan',
            'cadence' => 'weekly', 'starts_on' => today(), 'status' => 'completed'])->save();
        $recipient->assignment->forceFill(['learning_plan_id' => $plan->id])->save();
        $reminders = app(RevisionReminderSyncService::class);
        $reminder = RevisionReminder::query()->where('teacher_assignment_recipient_id', $recipient->id)->firstOrFail();
        $this->assertSame('completed', $reminder->status->value);
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.reopen', $recipient), [
            'review_version' => 1, 'client_request_id' => (string) Str::uuid(),
        ])->assertOk();
        $this->assertSame('active', $plan->fresh()->status->value);
        $this->assertTrue($reminder->fresh()->isOpen());
        $this->assertNull($reminder->fresh()->completed_at);
    }

    public function test_reopening_does_not_activate_two_plans_or_unarchive_an_old_plan(): void
    {
        [$teacher, $student, $recipient] = $this->approvedHomeworkForReopening();
        $plan = new LearningPlan;
        $plan->forceFill(['teacher_id' => $teacher->id, 'student_id' => $student->id,
            'organisation_id' => $teacher->organisation_id, 'title' => 'Old plan',
            'cadence' => 'weekly', 'starts_on' => today(), 'status' => 'completed'])->save();
        $active = $plan->replicate();
        $active->forceFill(['title' => 'Current plan', 'status' => 'active'])->save();
        $recipient->assignment->forceFill(['learning_plan_id' => $plan->id])->save();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.reopen', $recipient), [
            'review_version' => 1, 'client_request_id' => (string) Str::uuid(),
        ])->assertOk();
        $this->assertSame('paused', $plan->fresh()->status->value);
        $this->assertSame('active', $active->fresh()->status->value);
        $plan->forceFill(['status' => 'archived'])->save();
        $recipient->refresh()->forceFill(['status' => AssignmentStatus::Completed, 'completed_at' => now()])->save();
        $this->postJson(route('api.teacher.assignment-recipients.reopen', $recipient), [
            'review_version' => 2, 'client_request_id' => (string) Str::uuid(),
        ])->assertOk();
        $this->assertSame('archived', $plan->fresh()->status->value);
    }

    private function approvedHomeworkForReopening(): array
    {
        [$teacher, $student] = $this->classroom();
        $created = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'ai_recite', 'hifz_category' => 'sabaq', 'student_id' => $student->id,
            'surah_number' => 1, 'ayah_start' => 1, 'ayah_end' => 3,
            'due_at' => today()->addDays(3)->toDateString(), 'recording_required' => false,
        ])->assertCreated()->json();
        $recipient = TeacherAssignmentRecipient::findOrFail($created['recipients'][0]['id']);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id, 'teacher_assignment_recipient_id' => $recipient->id,
            'attempt_number' => 1, 'accuracy_percent' => 90, 'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 3],
        ]);
        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $recipient))->assertOk();
        $this->actingAs($teacher)->postJson(route('api.teacher.assignment-recipients.approve', $recipient))->assertOk();

        return [$teacher, $student, $recipient->fresh()->load('assignment')];
    }

    /**
     * @return array{0: User, 1: User, 2: User, 3: LearningGroup}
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
            'name' => 'Authorised Student',
        ]);
        $hidden = User::factory()->create([
            'account_role' => AccountRole::Student->value,
            'organisation_id' => $organisation->id,
            'name' => 'Hidden Student',
        ]);
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id, 'name' => 'Morning Halaqa']);
        $otherGroup = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);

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
        GroupMembership::factory()->create([
            'learning_group_id' => $group->id,
            'user_id' => $hidden->id,
            'membership_role' => MembershipRole::Student->value,
            'status' => MembershipStatus::Approved->value,
            'analytics_consent_status' => AnalyticsConsentStatus::None->value,
        ]);
        GroupMembership::factory()->create([
            'learning_group_id' => $otherGroup->id,
            'user_id' => $hidden->id,
            'membership_role' => MembershipRole::Student->value,
            'status' => MembershipStatus::Approved->value,
            'analytics_consent_status' => AnalyticsConsentStatus::Granted->value,
            'analytics_consent_version' => GroupMembership::ANALYTICS_CONSENT_VERSION,
            'analytics_consent_user_id' => $hidden->id,
        ]);

        return [$teacher, $student, $hidden, $group];
    }
}
