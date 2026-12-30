<?php

namespace Tests\Feature;

use App\Enums\UserSessionStatus;
use App\Models\AiReciteAttempt;
use App\Models\MemorisationAssessment;
use App\Models\MemorisationProgress;
use App\Models\MemorisationWeakSpot;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Learning\IndividualProgressService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IndividualProgressTest extends TestCase
{
    use RefreshDatabase;

    public function test_empty_account_has_no_wording_score(): void
    {
        $user = User::factory()->create();

        $payload = app(IndividualProgressService::class)->build($user, 'all');

        $this->assertNull($payload['overview']['wording_match']);
        $this->assertNull($payload['ai']['average']);
        $this->assertNull($payload['ai']['best']);
        $this->assertSame(0, $payload['ai']['completed']);
        $this->assertSame(0, $payload['memorisation']['confirmed']);
        $this->assertFalse($payload['overview']['chart']['sufficient']);
        $this->assertTrue($payload['ai']['disclaimer']);
        $this->assertTrue($payload['access']['upgrade_prompt']);
        $this->assertFalse($payload['access']['smart_revision']);
        $this->assertNull($payload['revision']['recommendations']);
        $this->assertSame(0, $payload['retention']['streak_days']);
        $this->assertNull($payload['retention']['todays_focus']);
        $this->assertNull($payload['retention']['incomplete_session']);
        $this->assertSame('/memorisation?panel=saved', $payload['retention']['saved_href']);
        $this->assertSame('/memorisation?panel=hifz', $payload['retention']['hifz_plan_href']);
    }

    public function test_only_confirmed_ayahs_count_and_duplicates_collapse(): void
    {
        $user = User::factory()->create();
        $this->progress($user, 112, 1, 'learning');
        $this->progress($user, 112, 2, 'memorised');
        $this->storedSession($user, 112, 1, 1, 'listen', UserSessionStatus::Completed);
        $this->storedSession($user, 112, 1, 2, 'beginner', UserSessionStatus::Completed);

        $other = User::factory()->create();
        $this->progress($other, 1, 1, 'memorised');

        $payload = app(IndividualProgressService::class)->build($user, 'all');

        $this->assertSame(1, $payload['memorisation']['confirmed']);
        $this->assertSame(1, $payload['overview']['memorised']);
        $this->assertSame(1, $payload['memorisation']['surahs_practised']);
    }

    public function test_revision_counts_unique_ayahs_without_calling_it_mastery(): void
    {
        $user = User::factory()->premium()->create();
        $this->progress($user, 112, 1, 'memorised');
        $this->progress($user, 112, 2, 'memorised');
        $this->progress($user, 112, 3, 'memorised');
        $this->storedSession($user, 112, 1, 3, 'revision', UserSessionStatus::Completed, now()->subDays(10));
        $this->storedSession($user, 112, 1, 3, 'revision', UserSessionStatus::Completed, now()->subDays(9));

        $payload = app(IndividualProgressService::class)->build($user, 'month');

        $this->assertSame(3, $payload['revision']['unique_ayahs']);
        $this->assertSame(2, $payload['revision']['sessions']);
        $this->assertNotNull($payload['revision']['last_revised_at']);
        $this->assertIsArray($payload['revision']['recommendations']);
        $this->assertTrue($payload['access']['smart_revision']);
        $this->assertStringContainsString('goal=revise', $payload['revision']['history'][0]['href']);
        $this->assertStringContainsString('surah=112', $payload['revision']['history'][0]['href']);
    }

    public function test_free_plan_keeps_basic_progress_and_hides_smart_revision(): void
    {
        $user = User::factory()->create();
        $this->progress($user, 112, 1, 'memorised');
        $assessment = $this->assessment($user, 112, 1, 1, 'completed', 55, 'align-v1');
        $this->attempt($user, $assessment, 55, 'weak', [
            ['text' => 'قُلْ', 'status' => 'wrong', 'surah_number' => 112, 'ayah_number' => 1, 'ayah_word_index' => 0],
        ], now());

        $payload = app(IndividualProgressService::class)->build($user, 'month');

        $this->assertSame('basic', $payload['access']['analytics']);
        $this->assertFalse($payload['access']['trends']);
        $this->assertFalse($payload['access']['weak_area_analysis']);
        $this->assertNull($payload['ai']['trends']);
        $this->assertNull($payload['revision']['recommendations']);
        $this->assertTrue($payload['access']['upgrade_prompt']);
        $this->assertSame(1, $payload['memorisation']['confirmed']);
        $this->assertSame('locked', $payload['weak']['mode']);
        $this->assertSame([], $payload['weak']['items']);
        $this->assertSame([], $payload['weak']['resolved']);
        $this->assertNull($payload['ai']['average']);
        $this->assertNull($payload['ai']['best']);
        $this->assertSame(55, $payload['ai']['latest']);
        $this->assertSame('latest', $payload['overview']['wording_match_kind']);
        $this->assertTrue($payload['overview']['chart']['locked']);
    }

    public function test_super_admin_is_not_locked_to_the_free_plan(): void
    {
        config(['mutqin.admin_emails' => ['menacer72@gmail.com']]);

        $admin = User::factory()->admin()->create([
            'email' => 'menacer72@gmail.com',
            'subscription_tier' => 'free',
        ]);

        $payload = app(IndividualProgressService::class)->build($admin, 'all');

        $this->assertTrue($payload['access']['trends']);
        $this->assertTrue($payload['access']['smart_revision']);
        $this->assertTrue($payload['access']['weak_area_analysis']);
        $this->assertSame('all', $payload['access']['achievements']);
        $this->assertFalse($payload['access']['upgrade_prompt']);
    }

    public function test_wording_match_ignores_failed_checks_and_only_compares_the_same_range(): void
    {
        $user = User::factory()->premium()->create();
        $first = $this->assessment($user, 112, 1, 1, 'completed', 70, 'align-v1');
        $this->attempt($user, $first, 70, 'mixed', [
            ['text' => 'قُلْ', 'status' => 'correct', 'surah_number' => 112, 'ayah_number' => 1, 'ayah_word_index' => 0],
        ], now()->subDays(2));
        $second = $this->assessment($user, 112, 1, 1, 'completed', 90, 'align-v1');
        $this->attempt($user, $second, 90, 'strong', [
            ['text' => 'قُلْ', 'status' => 'correct', 'surah_number' => 112, 'ayah_number' => 1, 'ayah_word_index' => 0],
        ], now()->subDay());
        $other = $this->assessment($user, 113, 1, 1, 'completed', 40, 'align-v1');
        $this->attempt($user, $other, 40, 'weak', [
            ['text' => 'قُلْ', 'status' => 'wrong', 'surah_number' => 113, 'ayah_number' => 1, 'ayah_word_index' => 0],
        ], now());
        $failed = $this->assessment($user, 114, 1, 1, 'failed', null, 'align-v1');
        AiReciteAttempt::query()->create([
            'user_id' => $user->id,
            'memorisation_assessment_id' => $failed->id,
            'attempt_number' => 9,
            'accuracy_percent' => null,
            'band' => null,
            'ayah_range' => ['surah' => 114, 'from' => 1, 'to' => 1],
        ]);

        $payload = app(IndividualProgressService::class)->build($user, 'month');

        $this->assertSame(67, $payload['ai']['average']);
        $this->assertSame(90, $payload['ai']['best']);
        $this->assertNotSame(0, $payload['ai']['average']);
        $this->assertCount(1, $payload['ai']['trends']);
        $this->assertSame(112, $payload['ai']['trends'][0]['surah_number']);
        $this->assertSame('improving', $payload['ai']['trends'][0]['direction']);
        $this->assertSame('same_range_and_model', $payload['ai']['trends'][0]['scope']);
        $this->assertTrue(collect($payload['ai']['results'])->contains(fn (array $row) => ($row['failed'] ?? false) === true));
    }

    public function test_a_single_flag_is_not_a_recurring_difficulty_and_resolved_spots_leave_the_active_list(): void
    {
        $user = User::factory()->premium()->create();
        $assessment = $this->assessment($user, 112, 1, 1, 'completed', 60, 'align-v1');
        $this->attempt($user, $assessment, 60, 'weak', [
            ['text' => 'قُلْ', 'status' => 'uncertain', 'surah_number' => 112, 'ayah_number' => 1, 'ayah_word_index' => 0],
        ], now());
        MemorisationWeakSpot::query()->create([
            'user_id' => $user->id,
            'spot_type' => 'word',
            'surah_number' => 112,
            'ayah_number' => 1,
            'word_index' => 0,
            'verse_key' => '112:1',
            'spot_key' => 'word:112:1:0',
            'severity' => 'medium',
            'status' => 'active',
            'affected_attempt_count' => 1,
            'last_identified_at' => now(),
        ]);
        MemorisationWeakSpot::query()->create([
            'user_id' => $user->id,
            'spot_type' => 'word',
            'surah_number' => 112,
            'ayah_number' => 2,
            'word_index' => 1,
            'verse_key' => '112:2',
            'spot_key' => 'word:112:2:1',
            'severity' => 'high',
            'status' => 'active',
            'affected_attempt_count' => 3,
            'last_identified_at' => now()->subDay(),
        ]);
        MemorisationWeakSpot::query()->create([
            'user_id' => $user->id,
            'spot_type' => 'ayah',
            'surah_number' => 112,
            'ayah_number' => 3,
            'verse_key' => '112:3',
            'spot_key' => 'ayah:112:3:ayah',
            'severity' => 'low',
            'status' => 'resolved',
            'affected_attempt_count' => 4,
            'last_identified_at' => now()->subDays(3),
        ]);

        $payload = app(IndividualProgressService::class)->build($user, 'all');
        $items = collect($payload['weak']['items']);

        $this->assertSame('repeated', $payload['weak']['mode']);
        $this->assertSame(2, $items->count());
        $this->assertSame('needs_practice', $items->firstWhere('from', 1)['status']);
        $this->assertFalse($items->firstWhere('from', 1)['persistent']);
        $this->assertCount(1, $items->firstWhere('from', 1)['affected_words']);
        $this->assertSame('needs_practice', $items->firstWhere('from', 2)['status']);
        $this->assertTrue($items->firstWhere('from', 2)['persistent']);
        $this->assertStringContainsString('goal=test', $items->firstWhere('from', 2)['href_retest']);
        $this->assertStringContainsString('&surah=112&from=2&to=2', $items->firstWhere('from', 2)['href_retest']);
        $this->assertStringContainsString('&surah=112&from=2&to=2', $items->firstWhere('from', 2)['href_practise']);
        $this->assertNull($items->firstWhere('from', 3));
        $resolved = collect($payload['weak']['resolved'])->firstWhere('from', 3);
        $this->assertNotNull($resolved);
        $this->assertSame('no_longer_flagged', $resolved['status']);
        $this->assertStringContainsString('goal=revise', $items->firstWhere('from', 2)['href_revise']);
    }

    public function test_weak_areas_group_multiple_words_in_the_same_ayah(): void
    {
        $user = User::factory()->premium()->create();
        MemorisationWeakSpot::query()->create([
            'user_id' => $user->id,
            'spot_type' => 'word',
            'surah_number' => 112,
            'ayah_number' => 2,
            'word_index' => 0,
            'verse_key' => '112:2',
            'spot_key' => 'word:112:2:0',
            'severity' => 'medium',
            'status' => 'active',
            'affected_attempt_count' => 2,
            'last_identified_at' => now(),
        ]);
        MemorisationWeakSpot::query()->create([
            'user_id' => $user->id,
            'spot_type' => 'word',
            'surah_number' => 112,
            'ayah_number' => 2,
            'word_index' => 3,
            'verse_key' => '112:2',
            'spot_key' => 'word:112:2:3',
            'severity' => 'high',
            'status' => 'active',
            'affected_attempt_count' => 3,
            'last_identified_at' => now()->subHour(),
        ]);

        $payload = app(IndividualProgressService::class)->build($user, 'all');
        $items = collect($payload['weak']['items']);

        $this->assertSame(1, $items->count());
        $row = $items->first();
        $this->assertSame(2, $row['from']);
        $this->assertCount(2, $row['affected_words']);
        $this->assertSame('needs_practice', $row['status']);
        $this->assertTrue($row['persistent']);
    }

    public function test_continue_link_resumes_the_session_without_starting_a_new_range(): void
    {
        $user = User::factory()->create();
        $session = $this->storedSession($user, 112, 1, 3, 'beginner', UserSessionStatus::Active);

        $payload = app(IndividualProgressService::class)->build($user, 'week');
        $href = $payload['memorisation']['unfinished'][0]['href'];

        $this->assertSame($session->id, $payload['memorisation']['unfinished'][0]['session_id']);
        $this->assertStringContainsString('resume=1', $href);
        $this->assertStringContainsString('session='.$session->id, $href);
        $this->assertStringNotContainsString('surah=', $href);
        $this->assertStringContainsString('return_tab=progress', $href);
    }

    public function test_week_filter_does_not_hide_lifetime_memorisation(): void
    {
        $user = User::factory()->create();
        MemorisationProgress::query()->create([
            'user_id' => $user->id,
            'surah_number' => 112,
            'ayah_number' => 1,
            'status' => 'memorised',
            'completed_at' => now()->subDays(40),
        ]);

        $week = app(IndividualProgressService::class)->build($user, 'week');
        $all = app(IndividualProgressService::class)->build($user, 'all');

        $this->assertSame(0, $week['overview']['memorised']);
        $this->assertSame(1, $week['memorisation']['confirmed']);
        $this->assertSame(1, $all['overview']['memorised']);
    }

    public function test_progress_endpoint_returns_only_the_signed_in_account(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->progress($other, 1, 1, 'memorised');

        $response = $this->actingAs($user)
            ->getJson('/api/dashboard/individual-progress?window=all')
            ->assertOk()
            ->assertJsonPath('memorisation.confirmed', 0)
            ->assertJsonPath('ai.average', null);
        $cache = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cache);
        $this->assertStringContainsString('no-store', $cache);
    }

    private function progress(User $user, int $surah, int $ayah, string $status): void
    {
        MemorisationProgress::query()->create([
            'user_id' => $user->id,
            'surah_number' => $surah,
            'ayah_number' => $ayah,
            'status' => $status,
            'completed_at' => $status === 'learning' ? null : now(),
        ]);
    }

    private function storedSession(User $user, int $surah, int $from, int $to, string $mode, UserSessionStatus $status, $at = null): UserSession
    {
        $at ??= now();

        return UserSession::query()->create([
            'user_id' => $user->id,
            'surah_number' => $surah,
            'ayah_number' => $from,
            'status' => $status,
            'memorisation_mode' => $mode,
            'is_onboarding_example' => false,
            'ended_at' => $status === UserSessionStatus::Completed ? $at : null,
            'last_activity_at' => $at,
            'session_duration_seconds' => $status === UserSessionStatus::Completed ? 120 : 0,
            'metadata' => ['config' => ['chapterId' => $surah, 'rangeStart' => $from, 'rangeEnd' => $to]],
        ]);
    }

    private function assessment(User $user, int $surah, int $from, int $to, string $status, ?int $accuracy, string $model): MemorisationAssessment
    {
        return MemorisationAssessment::query()->create([
            'user_id' => $user->id,
            'surah_number' => $surah,
            'start_ayah' => $from,
            'end_ayah' => $to,
            'status' => $status,
            'overall_accuracy' => $accuracy,
            'model_version' => $model,
            'algorithm_version' => 'words-v1',
            'failure_reason' => $status === 'failed' ? 'audio_failed' : null,
        ]);
    }

    private function attempt(User $user, MemorisationAssessment $assessment, int $accuracy, string $band, array $words, $at): void
    {
        $attempt = AiReciteAttempt::query()->create([
            'user_id' => $user->id,
            'memorisation_assessment_id' => $assessment->id,
            'attempt_number' => (int) $assessment->id,
            'accuracy_percent' => $accuracy,
            'band' => $band,
            'ayah_range' => [
                'surah' => $assessment->surah_number,
                'from' => $assessment->start_ayah,
                'to' => $assessment->end_ayah,
            ],
            'word_statuses' => $words,
        ]);
        $attempt->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
    }
}
