<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\AiReciteAttempt;
use App\Models\MemorisationAssessment;
use App\Support\AdvancedAnalyticsAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdvancedAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('mutqin.admin_emails', [AdvancedAnalyticsAccess::ALLOWED_EMAIL]);
    }

    public function test_advanced_analytics_requires_authentication(): void
    {
        $this->getJson(route('api.analytics.advanced'))
            ->assertUnauthorized();
    }

    public function test_advanced_analytics_requires_premium_and_keeps_history_after_downgrade(): void
    {
        $learner = User::factory()->create([
            'email' => 'learner@example.com',
            'is_admin' => false,
        ]);

        $this->actingAs($learner)
            ->getJson(route('api.analytics.advanced'))
            ->assertForbidden()
            ->assertJsonPath('reason', 'plan_required')
            ->assertJsonPath('feature', 'analytics.advanced');

        $premium = User::factory()->premium()->create([
            'email' => 'premium@example.com',
            'is_admin' => false,
        ]);

        \App\Models\LearningAnalytic::query()->create([
            'user_id' => $premium->id,
            'session_date' => now()->toDateString(),
            'sessions_completed' => 2,
            'total_minutes' => 15,
            'ayahs_memorised' => 3,
            'ayahs_reviewed' => 1,
            'streak_day' => 1,
        ]);

        $this->actingAs($premium)
            ->getJson(route('api.analytics.advanced'))
            ->assertOk()
            ->assertJsonPath('report.overview.accuracy_basis', 'ai_wording');

        $premium->forceFill([
            'subscription_tier' => 'free',
            'subscription_status' => 'canceled',
            'subscription_current_period_ends_at' => now()->subDay(),
        ])->save();

        $this->actingAs($premium->fresh())
            ->getJson(route('api.analytics.advanced'))
            ->assertForbidden()
            ->assertJsonPath('reason', 'plan_required');

        $this->assertDatabaseHas('learning_analytics', [
            'user_id' => $premium->id,
            'sessions_completed' => 2,
        ]);

        $this->actingAs($premium->fresh())
            ->getJson(route('api.analytics.index'))
            ->assertOk()
            ->assertJsonPath('analytics.0.sessions_completed', 2);
    }

    public function test_premium_plus_and_super_admin_receive_advanced_analytics(): void
    {
        $pro = User::factory()->pro()->create([
            'email' => 'pro@example.com',
            'is_admin' => false,
        ]);

        $this->actingAs($pro)
            ->getJson(route('api.analytics.advanced'))
            ->assertOk()
            ->assertJsonPath('report.overview.accuracy_basis', 'ai_wording');
    }

    public function test_super_admin_receives_report_skeleton(): void
    {
        $user = User::factory()->pro()->admin()->create([
            'email' => AdvancedAnalyticsAccess::ALLOWED_EMAIL,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)
            ->getJson(route('api.analytics.advanced'))
            ->assertOk()
            ->assertJsonPath('report.period.preset', '30')
            ->assertJsonPath('report.overview.practice_time_seconds', 0)
            ->assertJsonPath('report.overview.ai_checks', 0)
            ->assertJsonStructure([
                'report' => [
                    'period' => ['preset', 'from', 'to', 'label_days', 'previous_from', 'previous_to'],
                    'overview' => [
                        'practice_time_seconds',
                        'ayahs_practised',
                        'memorisation_progress',
                        'revision_sessions',
                        'ai_accuracy',
                        'ai_checks',
                        'practice_days',
                        'deltas',
                    ],
                    'series' => [
                        'practice_activity',
                        'session_mix',
                        'ai_performance',
                        'assessment_breakdown',
                        'surah_performance',
                        'practice_consistency',
                        'weak_ayah_improvement',
                        'surah_progress',
                    ],
                    'attention_ayahs',
                    'insights',
                    'user' => ['display_name'],
                ],
            ]);
    }

    public function test_advanced_activity_counts_only_scored_checks_and_includes_check_only_active_days(): void
    {
        $premium = User::factory()->premium()->create([
            'email' => 'analytics-activity@example.com',
            'is_admin' => false,
        ]);

        foreach ([now()->subDay(), now()] as $index => $at) {
            $assessment = MemorisationAssessment::query()->create([
                'user_id' => $premium->id,
                'surah_number' => 112,
                'start_ayah' => 1,
                'end_ayah' => 1,
                'status' => MemorisationAssessment::STATUS_COMPLETED,
                'overall_accuracy' => 80 + $index,
                'model_version' => 'analytics-test',
                'algorithm_version' => 'words-v1',
            ]);
            $attempt = AiReciteAttempt::query()->create([
                'user_id' => $premium->id,
                'memorisation_assessment_id' => $assessment->id,
                'attempt_number' => $index + 1,
                'accuracy_percent' => 80 + $index,
                'band' => 'mixed',
                'ayah_range' => ['surah' => 112, 'from' => 1, 'to' => 1],
                'word_statuses' => [],
            ]);
            $attempt->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        }

        $report = $this->actingAs($premium)
            ->getJson(route('api.analytics.advanced'))
            ->assertOk()
            ->json('report');

        $this->assertSame(2, $report['overview']['ai_checks']);
        $this->assertSame(2, $report['overview']['practice_days']);
        $this->assertSame(2, collect($report['series']['practice_activity'])->sum('ai_checks'));
    }
}
