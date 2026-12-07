<?php

namespace Tests\Feature;

use App\Models\FeatureUsageCounter;
use App\Models\User;
use App\Services\Billing\SubscriptionEntitlement;
use App\Services\Billing\UsageService;
use App\Support\MemorisationEngineState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CoreFeatureEnforcementTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_check_reservation_is_atomic_and_released_when_cancelled(): void
    {
        $user = User::factory()->create();
        $entitlement = app(SubscriptionEntitlement::class);
        $usage = app(UsageService::class);

        $holds = [];
        for ($i = 0; $i < 5; $i++) {
            $started = $entitlement->authoriseAiAssessmentStart($user->fresh());
            $this->assertTrue($started['allowed']);
            $this->assertNotNull($started['reservation_id']);
            $holds[] = $started['reservation_id'];
        }

        $this->assertFalse($entitlement->authoriseAiAssessmentStart($user->fresh())['allowed']);

        $this->assertTrue($entitlement->releaseAiAssessment($user, $holds[0]));
        $again = $entitlement->authoriseAiAssessmentStart($user->fresh());
        $this->assertTrue($again['allowed']);
        $this->assertTrue($entitlement->settleAiAssessment($user, $again['reservation_id']));
        $this->assertTrue($entitlement->settleAiAssessment($user, $again['reservation_id']));

        $this->assertSame(1, $usage->consumedOnlyToday($user, SubscriptionEntitlement::AI_ASSESSMENT));
    }

    public function test_personal_saved_sessions_exclude_teacher_assignments(): void
    {
        $count = MemorisationEngineState::countSavedSessions([
            'savedSessions' => [
                ['id' => 'personal-1'],
                ['id' => 'assignment', 'assignmentRecipientId' => 12],
                ['id' => 'personal-2'],
            ],
        ]);

        $this->assertSame(2, $count);
    }

    public function test_word_by_word_glosses_are_removed_for_free_accounts(): void
    {
        config(['mutqin.unrestricted_subscription' => false]);
        Http::fake([
            'https://api.quran.com/*' => Http::response([
                'verses' => [[
                    'verse_number' => 1,
                    'words' => [[
                        'text_uthmani' => 'بِسْمِ',
                        'translation' => ['text' => 'In the name'],
                        'transliteration' => ['text' => 'bisemi'],
                    ]],
                ]],
            ], 200),
        ]);

        $free = User::factory()->create();
        $premium = User::factory()->premium()->create();

        $freeBody = $this->actingAs($free)
            ->get('/memorisation/quran-proxy/qurancom/verses/by_chapter/1?words=true&language=en')
            ->assertOk()
            ->json('verses.0.words.0');
        $this->assertArrayNotHasKey('translation', $freeBody);
        $this->assertSame('بِسْمِ', $freeBody['text_uthmani']);

        $premiumBody = $this->actingAs($premium)
            ->get('/memorisation/quran-proxy/qurancom/verses/by_chapter/1?words=true&language=en&page=2')
            ->assertOk()
            ->json('verses.0.words.0');
        $this->assertSame('In the name', $premiumBody['translation']['text']);
    }

    public function test_successful_speechmatics_mint_records_provider_cost_for_unlimited_plans(): void
    {
        config([
            'mutqin.unrestricted_subscription' => false,
            'services.speechmatics.api_key' => 'speechmatics-test-key-123456',
            'services.speechmatics.region' => 'eu',
            'services.speechmatics.usage_cap.enabled' => true,
            'services.speechmatics.usage_cap.daily_user_token_mints' => 50,
            'services.speechmatics.usage_cap.daily_global_token_mints' => 500,
        ]);
        Http::fake([
            'https://mp.speechmatics.com/*' => Http::response(['key_value' => 'rt-test-token'], 201),
        ]);

        $user = User::factory()->pro()->create();

        $this->actingAs($user)
            ->postJson(route('memorisation.transcription-token'))
            ->assertOk()
            ->assertJsonPath('access_token', 'rt-test-token')
            ->assertJsonPath('allowance_reservation_id', null);

        $this->assertSame(0, FeatureUsageCounter::query()->where('user_id', $user->id)->where('feature', 'ai_assessment')->count());
        $this->assertSame(1, (int) FeatureUsageCounter::query()->where('user_id', $user->id)->where('feature', 'provider_ai_assessment')->value('consumed'));
    }
}
