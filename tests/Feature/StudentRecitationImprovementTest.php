<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\AiReciteAttempt;
use App\Models\MemorisationAssessment;
use App\Models\User;
use App\Services\Learning\StudentRecitationImprovementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StudentRecitationImprovementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_builds_passage_comparison_with_word_positions(): void
    {
        Storage::fake('local');
        $student = User::factory()->create(['account_role' => AccountRole::Student->value]);
        $assessmentA = MemorisationAssessment::query()->create([
            'user_id' => $student->id,
            'surah_number' => 112,
            'start_ayah' => 1,
            'end_ayah' => 2,
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'overall_accuracy' => 70,
            'model_version' => 'align-v1',
            'algorithm_version' => 'words-v1',
            'practice_mode' => 'memorising',
        ]);
        $assessmentB = MemorisationAssessment::query()->create([
            'user_id' => $student->id,
            'surah_number' => 112,
            'start_ayah' => 1,
            'end_ayah' => 2,
            'status' => MemorisationAssessment::STATUS_COMPLETED,
            'overall_accuracy' => 85,
            'model_version' => 'align-v1',
            'algorithm_version' => 'words-v1',
            'practice_mode' => 'memorising',
        ]);

        $baselineWords = [
            ['ayah_number' => 1, 'ayah_word_index' => 0, 'status' => 'wrong', 'expected_word' => 'Qul'],
            ['ayah_number' => 1, 'ayah_word_index' => 1, 'status' => 'correct', 'expected_word' => 'huwa'],
        ];
        $latestWords = [
            ['ayah_number' => 1, 'ayah_word_index' => 0, 'status' => 'correct', 'expected_word' => 'Qul'],
            ['ayah_number' => 1, 'ayah_word_index' => 2, 'status' => 'wrong', 'expected_word' => 'Ahad'],
        ];

        $baseline = AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'memorisation_assessment_id' => $assessmentA->id,
            'attempt_number' => 1,
            'accuracy_percent' => 70,
            'band' => 'mixed',
            'ayah_range' => ['surah' => 112, 'from' => 1, 'to' => 2],
            'word_statuses' => $baselineWords,
            'audio_path' => 'ai-recite-audio/'.$student->id.'/1.webm',
            'audio_disk' => 'local',
            'audio_duration_ms' => 134000,
        ]);
        $baseline->forceFill(['created_at' => now()->subDays(4)])->save();
        Storage::disk('local')->put('ai-recite-audio/'.$student->id.'/1.webm', 'baseline-audio');

        $latest = AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'memorisation_assessment_id' => $assessmentB->id,
            'attempt_number' => 1,
            'accuracy_percent' => 85,
            'band' => 'mixed',
            'ayah_range' => ['surah' => 112, 'from' => 1, 'to' => 2],
            'word_statuses' => $latestWords,
            'audio_path' => 'ai-recite-audio/'.$student->id.'/2.webm',
            'audio_disk' => 'local',
            'audio_duration_ms' => 128000,
        ]);
        $latest->forceFill(['created_at' => now()->subDay()])->save();
        Storage::disk('local')->put('ai-recite-audio/'.$student->id.'/2.webm', 'latest-audio');

        $payload = app(StudentRecitationImprovementService::class)->build($student, now()->subDays(7), now());

        $this->assertSame('ai_word_match', $payload['source']);
        $this->assertCount(1, $payload['passages']);
        $passage = $payload['passages'][0];
        $this->assertSame('comparable', $passage['status']);
        $this->assertSame(1, $passage['wording']['baseline_mistakes']);
        $this->assertSame(1, $passage['wording']['latest_mistakes']);
        $this->assertSame(0, $passage['wording']['delta']);
        $this->assertSame('full', $passage['wording']['comparison']);
        $this->assertCount(1, $passage['wording']['corrected']);
        $this->assertCount(1, $passage['wording']['new']);
        $this->assertTrue($passage['baseline']['audio']['available']);
        $this->assertTrue($passage['latest']['audio']['available']);
        $this->assertSame(134000, $passage['baseline']['audio']['duration_ms']);
        $this->assertSame(128000, $passage['latest']['audio']['duration_ms']);
        $this->assertNotNull($passage['baseline_at']);
        $this->assertNotNull($passage['latest_at']);
    }

    public function test_single_attempt_is_awaiting_another(): void
    {
        $student = User::factory()->create(['account_role' => AccountRole::Student->value]);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'attempt_number' => 1,
            'accuracy_percent' => 88,
            'band' => 'strong',
            'ayah_range' => ['surah' => 1, 'from' => 1, 'to' => 1],
            'word_statuses' => [
                ['ayah_number' => 1, 'ayah_word_index' => 0, 'status' => 'correct'],
            ],
        ]);

        $payload = app(StudentRecitationImprovementService::class)->build($student, null, null);
        $this->assertCount(1, $payload['passages']);
        $this->assertSame('awaiting_another', $payload['passages'][0]['status']);
        $this->assertNull($payload['passages'][0]['latest']);
        $this->assertSame('unavailable', $payload['passages'][0]['wording']['comparison']);
        $this->assertNull($payload['passages'][0]['wording']['delta']);
        $this->assertNull($payload['passages'][0]['baseline']['audio']['duration_ms']);
    }

    public function test_snapshot_includes_improvement_block(): void
    {
        $student = User::factory()->create(['account_role' => AccountRole::Student->value]);
        AiReciteAttempt::query()->create([
            'user_id' => $student->id,
            'attempt_number' => 1,
            'accuracy_percent' => 90,
            'band' => 'strong',
            'ayah_range' => ['surah' => 114, 'from' => 1, 'to' => 1],
            'word_statuses' => [
                ['ayah_number' => 1, 'ayah_word_index' => 0, 'status' => 'correct'],
            ],
        ]);

        $json = $this->actingAs($student)
            ->getJson(route('api.dashboard.progress', ['window' => 'month']))
            ->assertOk()
            ->json('recitation.improvement');

        $this->assertSame('ai_word_match', $json['source']);
        $this->assertIsArray($json['passages']);
    }
}