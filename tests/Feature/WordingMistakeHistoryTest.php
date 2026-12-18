<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\AiReciteAttempt;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\MemorisationAssessment;
use App\Models\Organisation;
use App\Models\User;
use App\Services\Learning\WordingMistakeHistoryService;
use App\Support\DemoRecitationAudio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\CreatesBetaTeachers;
use Tests\TestCase;

class WordingMistakeHistoryTest extends TestCase
{
    use CreatesBetaTeachers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
        Storage::fake('user_files');
        Storage::fake('local');
        config(['mutqin.audio_privacy.raw_recording_retention' => 'retain']);
    }

    public function test_recurring_corrected_and_uncertain_mistakes_use_reliable_word_positions(): void
    {
        [$teacher, $student] = $this->classroom();
        $first = $this->attempt($student, [
            ['ayah' => 1, 'word_index' => 0, 'status' => 'wrong', 'text' => 'قُلْ'],
            ['ayah' => 1, 'word_index' => 1, 'status' => 'partial', 'text' => 'أَعُوذُ'],
            ['ayah' => 1, 'word_index' => 2, 'status' => 'correct', 'text' => 'بِرَبِّ'],
        ], now()->subDays(2));
        $second = $this->attempt($student, [
            ['ayah' => 1, 'word_index' => 0, 'status' => 'wrong', 'text' => 'قُلْ'],
            ['ayah' => 1, 'word_index' => 1, 'status' => 'partial', 'text' => 'أَعُوذُ'],
            ['ayah' => 1, 'word_index' => 2, 'status' => 'correct', 'text' => 'بِرَبِّ'],
        ], now()->subDay());

        $history = app(WordingMistakeHistoryService::class);
        $secondHistory = $history->forAttempt($second);
        $this->assertArrayHasKey('114:1:0', $secondHistory['recurring']);
        $this->assertArrayNotHasKey('114:1:1', $secondHistory['recurring']);
        $this->assertSame([], $secondHistory['corrected']);
        $this->assertSame([1], $secondHistory['repeated_ayahs']);

        $third = $this->attempt($student, [
            ['ayah' => 1, 'word_index' => 0, 'status' => 'correct', 'text' => 'قُلْ'],
            ['ayah' => 1, 'word_index' => 1, 'status' => 'partial', 'text' => 'أَعُوذُ'],
            ['ayah' => 1, 'word_index' => 2, 'status' => 'wrong', 'text' => 'بِرَبِّ'],
        ], now());
        $thirdHistory = $history->forAttempt($third);
        $this->assertSame([['ayah' => 1, 'word_index' => 0]], $thirdHistory['corrected']);
        $this->assertArrayNotHasKey('114:1:1', $thirdHistory['recurring']);
        $this->assertArrayNotHasKey('114:1:0', $thirdHistory['recurring']);

        $mistakes = $history->annotateMistakes($second, [
            ['ayah' => 1, 'word_index' => 0, 'type' => 'wrong'],
            ['ayah' => 1, 'word_index' => 1, 'type' => 'wrong'],
        ]);
        $this->assertTrue($mistakes[0]['previous_recitation']);
        $this->assertArrayNotHasKey('previous_recitation', $mistakes[1]);

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.attempts.playback', [$student, $second]))
            ->assertOk()
            ->assertJsonPath('words.0.previous_recitation', true)
            ->assertJsonPath('suggested_revision.repeated_mistakes', true)
            ->assertJsonPath('suggested_revision.ayah_start', 1)
            ->assertJsonPath('suggested_revision.ayah_end', 1);

        $this->assertSame(0, \App\Models\TeacherAssignment::query()->where('activity', 'revision')->count());
        $this->assertNotNull($first->id);
    }

    public function test_incomparable_conditions_are_not_treated_as_the_same_attempt(): void
    {
        [, $student] = $this->classroom();
        $this->attempt($student, [
            ['ayah' => 1, 'word_index' => 0, 'status' => 'wrong', 'text' => 'قُلْ'],
        ], now()->subDay(), peekUsed: false);
        $reading = $this->attempt($student, [
            ['ayah' => 1, 'word_index' => 0, 'status' => 'wrong', 'text' => 'قُلْ'],
        ], now(), peekUsed: true);

        $history = app(WordingMistakeHistoryService::class)->forAttempt($reading);
        $this->assertSame([], $history['recurring']);
        $this->assertSame([], $history['repeated_ayahs']);
    }

    public function test_previous_feedback_and_attempts_survive_homework_return_for_revision(): void
    {
        [$teacher, $student, $hidden] = $this->classroom();
        $task = $this->actingAs($teacher)->postJson(route('api.teacher.assignments.store'), [
            'kind' => 'ai_recite',
            'hifz_category' => 'sabaq',
            'student_id' => $student->id,
            'surah_number' => 114,
            'ayah_start' => 1,
            'ayah_end' => 2,
            'due_at' => today()->addDays(3)->toDateString(),
            'feedback' => 'Recite slowly.',
        ])->assertCreated()->json();
        $recipientId = (int) $task['recipients'][0]['id'];

        $this->actingAs($student)->postJson(route('api.me.assignments.start', $recipientId))->assertOk();
        $first = $this->attempt($student, [
            ['ayah' => 1, 'word_index' => 0, 'status' => 'wrong', 'text' => 'قُلْ'],
            ['ayah' => 1, 'word_index' => 1, 'status' => 'correct', 'text' => 'أَعُوذُ'],
        ], now()->subDay(), recipientId: $recipientId, rangeTo: 2);
        $this->attachAudio($student, $first);
        $this->actingAs($student)->postJson(route('api.me.assignments.complete', $recipientId))->assertOk();

        $this->actingAs($teacher)->postJson(route('api.teacher.students.attempts.playback.feedback', [$student, $first]), [
            'body' => 'Repeat ayah 1 slowly.',
        ])->assertCreated();

        $this->actingAs($teacher)
            ->postJson(route('api.teacher.assignment-recipients.correction', $recipientId), [
                'note' => 'Please recite again.',
            ])
            ->assertOk();

        $teacherRow = collect($this->actingAs($teacher)->getJson(route('api.teacher.assignments'))->json('data.0.recipients'))
            ->firstWhere('id', $recipientId);
        $this->assertNotEmpty($teacherRow['attempts']);
        $this->assertSame($first->id, $teacherRow['attempts'][0]['attempt_id']);
        $this->assertSame('Repeat ayah 1 slowly.', $teacherRow['previous_passage_feedback']['body']);

        $learner = $this->actingAs($student)->getJson(route('api.me.assignments.show', $recipientId))->assertOk()->json('assignment');
        $this->assertNotEmpty($learner['attempts']);
        $this->assertSame($first->id, $learner['attempts'][0]['attempt_id']);
        $this->assertSame('Repeat ayah 1 slowly.', $learner['previous_passage_feedback']['body']);

        $this->actingAs($hidden)
            ->getJson(route('api.teacher.students.attempts.playback', [$student, $first]))
            ->assertNotFound();
        $this->actingAs($hidden)
            ->getJson(route('api.teacher.assignments'))
            ->assertOk();
        $hiddenRows = collect($this->actingAs($hidden)->getJson(route('api.teacher.assignments'))->json('data') ?? []);
        $this->assertFalse($hiddenRows->contains(fn ($row) => collect($row['recipients'] ?? [])->contains(fn ($recipient) => (int) ($recipient['id'] ?? 0) === $recipientId)));
    }

    public function test_voice_feedback_is_preserved_on_previous_passage_review(): void
    {
        [$teacher, $student] = $this->classroom();
        $first = $this->attempt($student, [
            ['ayah' => 1, 'word_index' => 0, 'status' => 'wrong', 'text' => 'قُلْ'],
        ], now()->subDay());
        $this->attachAudio($student, $first);

        $this->actingAs($teacher)
            ->post(route('api.teacher.students.attempts.playback.feedback', [$student, $first]), [
                'body' => 'Listen, then repeat.',
                'audio' => UploadedFile::fake()->createWithContent('note.wav', DemoRecitationAudio::silentWavBytes(800)),
                'duration_ms' => 800,
            ], ['Accept' => 'application/json'])
            ->assertCreated();

        $second = $this->attempt($student, [
            ['ayah' => 1, 'word_index' => 0, 'status' => 'wrong', 'text' => 'قُلْ'],
        ], now());

        $playback = $this->actingAs($teacher)
            ->getJson(route('api.teacher.students.attempts.playback', [$student, $second]))
            ->assertOk()
            ->json();

        $this->assertSame('Listen, then repeat.', $playback['history']['previous_review']['feedback'] ?? $playback['history']['previous_passage_feedback']['body'] ?? null);
        $audio = $playback['history']['previous_review']['audio'] ?? $playback['history']['previous_passage_feedback']['audio'] ?? null;
        $this->assertTrue((bool) ($audio['available'] ?? false));
        $this->actingAs($teacher)->get($audio['url'])->assertOk();
        $this->actingAs($student)->get($audio['url'])->assertOk();
    }

    public function test_wording_history_payloads_work_on_mutqin_and_beta_hosts(): void
    {
        [$teacher, $student] = $this->classroom();
        $attempt = $this->attempt($student, [
            ['ayah' => 1, 'word_index' => 0, 'status' => 'wrong', 'text' => 'قُلْ'],
        ], now());

        foreach (['https://mutqin.ai', 'https://beta.mutqin.ai', 'http://localhost'] as $root) {
            $host = parse_url($root, PHP_URL_HOST);
            config(['app.url' => $root]);
            URL::forceRootUrl($root);
            $this->withServerVariables(['HTTP_HOST' => $host]);
            $this->actingAs($teacher)
                ->getJson(route('api.teacher.students.attempts.playback', [$student, $attempt]))
                ->assertOk()
                ->assertJsonPath('attempt_id', $attempt->id);
        }

        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'app.url' => 'https://beta.mutqin.ai',
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'beta.mutqin.ai']);
        $betaTeacher = $this->betaTeacher('history.beta.teacher@school.test')['user'];
        $this->actingAs($betaTeacher)
            ->getJson(route('api.teacher.overview', ['days' => 30]))
            ->assertOk();
    }

    /**
     * @param  list<array<string, mixed>>  $words
     */
    private function attempt(
        User $student,
        array $words,
        $createdAt,
        bool $peekUsed = false,
        ?int $recipientId = null,
        int $rangeTo = 1,
    ): AiReciteAttempt {
        $assessment = MemorisationAssessment::query()->create([
            'user_id' => $student->id,
            'surah_number' => 114,
            'start_ayah' => 1,
            'end_ayah' => $rangeTo,
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'overall_accuracy' => 80,
            'model_version' => 'align-v1',
            'algorithm_version' => 'words-v1',
            'practice_mode' => $peekUsed ? 'reading' : 'memorising',
        ]);

        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'teacher_assignment_recipient_id' => $recipientId,
            'memorisation_assessment_id' => $assessment->id,
            'attempt_number' => 1,
            'accuracy_percent' => 80,
            'band' => 'mixed',
            'peek_used' => $peekUsed,
            'ayah_range' => ['surah' => 114, 'from' => 1, 'to' => $rangeTo, 'surah_name' => 'An-Nas'],
            'word_statuses' => $words,
        ]);
        $attempt->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();

        return $attempt->fresh();
    }

    private function attachAudio(User $student, AiReciteAttempt $attempt): void
    {
        $this->actingAs($student)->post('/api/ai-recite-attempts/'.$attempt->id.'/audio', [
            'audio' => UploadedFile::fake()->createWithContent('recite.webm', str_repeat('R', 3000)),
            'duration_ms' => 1600,
        ], ['Accept' => 'application/json'])->assertOk();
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
            'name' => 'Authorised Student',
        ]);
        $hidden = User::factory()->create([
            'account_role' => AccountRole::Teacher->value,
            'organisation_id' => $organisation->id,
            'name' => 'Other Teacher',
        ]);
        $group = LearningGroup::factory()->create(['organisation_id' => $organisation->id]);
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
            'learning_group_id' => $otherGroup->id,
            'user_id' => $hidden->id,
            'membership_role' => MembershipRole::Teacher->value,
            'status' => MembershipStatus::Approved->value,
        ]);

        return [$teacher, $student, $hidden];
    }
}
