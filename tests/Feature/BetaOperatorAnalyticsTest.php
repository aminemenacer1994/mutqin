<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Models\LearningAnalytic;
use App\Models\ProductEvent;
use App\Models\User;
use App\Support\AdvancedAnalyticsAccess;
use App\Support\Analytics\ProductEventName;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class BetaOperatorAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_beta_product_events_are_stamped_for_the_beta_host_only(): void
    {
        $this->enableTeacherBeta();

        $this->postJson('/api/product-events', [
            'event' => ProductEventName::LANDING_PAGE_VIEWED,
            'anonymous_id' => '11111111-1111-4111-8111-111111111111',
            'idempotency_key' => 'landing:beta',
            'properties' => ['session_type' => 'new'],
        ])->assertCreated();

        $event = ProductEvent::query()->firstOrFail();
        $this->assertSame('teacher_beta', $event->properties['environment'] ?? null);
        $this->assertSame('beta.mutqin.ai', $event->properties['app_host'] ?? null);
        $this->assertSame('new', $event->properties['session_type'] ?? null);
    }

    public function test_production_product_events_are_not_stamped_as_teacher_beta(): void
    {
        $this->postJson('/api/product-events', [
            'event' => ProductEventName::LANDING_PAGE_VIEWED,
            'anonymous_id' => '11111111-1111-4111-8111-111111111111',
            'idempotency_key' => 'landing:production',
            'properties' => ['session_type' => 'new'],
        ])->assertCreated();

        $event = ProductEvent::query()->firstOrFail();
        $this->assertArrayNotHasKey('environment', $event->properties ?? []);
        $this->assertArrayNotHasKey('app_host', $event->properties ?? []);
    }

    public function test_beta_operator_keeps_the_full_learning_analytics_history(): void
    {
        $this->enableTeacherBeta();

        $operator = User::factory()->admin()->create([
            'email' => AdvancedAnalyticsAccess::ALLOWED_EMAIL,
            'email_verified_at' => now(),
        ]);
        $other = User::factory()->create([
            'email' => 'teacher@example.com',
            'account_role' => AccountRole::Teacher->value,
            'is_admin' => false,
        ]);

        LearningAnalytic::query()->create([
            'user_id' => $operator->id,
            'session_date' => now()->subDays(120)->toDateString(),
            'sessions_completed' => 4,
            'total_minutes' => 40,
            'ayahs_memorised' => 2,
            'ayahs_reviewed' => 1,
            'streak_day' => 1,
        ]);
        LearningAnalytic::query()->create([
            'user_id' => $other->id,
            'session_date' => now()->subDays(120)->toDateString(),
            'sessions_completed' => 3,
            'total_minutes' => 30,
            'ayahs_memorised' => 1,
            'ayahs_reviewed' => 1,
            'streak_day' => 1,
        ]);

        $this->actingAs($operator)
            ->getJson(route('api.analytics.index'))
            ->assertOk()
            ->assertJsonCount(1, 'analytics')
            ->assertJsonPath('analytics.0.sessions_completed', 4);

        $this->actingAs($other)
            ->getJson(route('api.analytics.index'))
            ->assertOk()
            ->assertJsonCount(0, 'analytics');
    }

    public function test_the_same_mailbox_is_capped_on_production(): void
    {
        $operator = User::factory()->admin()->create([
            'email' => AdvancedAnalyticsAccess::ALLOWED_EMAIL,
            'email_verified_at' => now(),
        ]);

        LearningAnalytic::query()->create([
            'user_id' => $operator->id,
            'session_date' => now()->subDays(120)->toDateString(),
            'sessions_completed' => 4,
            'total_minutes' => 40,
            'ayahs_memorised' => 2,
            'ayahs_reviewed' => 1,
            'streak_day' => 1,
        ]);

        $this->actingAs($operator)
            ->getJson(route('api.analytics.index'))
            ->assertOk()
            ->assertJsonCount(0, 'analytics');
    }

    public function test_beta_operator_learning_analytics_are_stamped_for_the_beta_host(): void
    {
        $this->enableTeacherBeta();

        $operator = User::factory()->admin()->create([
            'email' => AdvancedAnalyticsAccess::ALLOWED_EMAIL,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($operator)
            ->postJson(route('api.analytics.store'), [
                'sessions_completed' => 1,
                'total_minutes' => 12,
                'ayahs_memorised' => 1,
                'ayahs_reviewed' => 0,
                'streak_day' => 1,
                'metadata' => ['source' => 'test'],
            ])
            ->assertOk()
            ->assertJsonPath('saved', true);

        $row = LearningAnalytic::query()->where('user_id', $operator->id)->firstOrFail();
        $this->assertSame('test', $row->metadata['source'] ?? null);
        $this->assertSame('teacher_beta', $row->metadata['environment'] ?? null);
        $this->assertSame('beta.mutqin.ai', $row->metadata['app_host'] ?? null);
    }

    private function enableTeacherBeta(): void
    {
        $this->enableTeacherFeatures();
        config([
            'app.url' => 'https://beta.mutqin.ai',
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.admin_emails' => [AdvancedAnalyticsAccess::ALLOWED_EMAIL],
        ]);
        URL::forceRootUrl('https://beta.mutqin.ai');
        $this->withServerVariables(['HTTP_HOST' => 'beta.mutqin.ai', 'HTTPS' => 'on']);
    }
}
