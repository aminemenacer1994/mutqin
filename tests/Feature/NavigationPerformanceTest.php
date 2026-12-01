<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AnalyticsConsentStatus;
use App\Enums\MembershipRole;
use App\Enums\MembershipStatus;
use App\Models\GroupMembership;
use App\Models\LearningGroup;
use App\Models\Organisation;
use App\Models\OrganisationMembership;
use App\Models\User;
use App\Models\UserSession;
use Database\Seeders\PerformanceLoadSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Tests\Support\QueryCounter;
use Tests\TestCase;

/**
 * Navigation hot-path query budgets for teacher overview and parent shell.
 */
class NavigationPerformanceTest extends TestCase
{
    use QueryCounter;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableTeacherFeatures();
    }

    public function test_teacher_overview_exposes_attention_preview_array(): void
    {
        [$teacher] = $this->teacherWithStudent();

        $this->actingAs($teacher)
            ->getJson(route('api.teacher.overview'))
            ->assertOk()
            ->assertJsonStructure(['attention_preview']);
    }

    public function test_teacher_overview_warm_cache_stays_light(): void
    {
        [$teacher] = $this->teacherWithStudent();

        Cache::flush();
        $this->actingAs($teacher)->getJson(route('api.teacher.overview'))->assertOk();

        $measured = $this->countQueries(fn () => $this->actingAs($teacher)
            ->getJson(route('api.teacher.overview'))
            ->assertOk());

        $this->assertLessThanOrEqual(
            8,
            $measured['count'],
            'Warm teacher overview should mostly hit cache: '.$measured['count'].' queries'
        );
    }

    public function test_learner_dashboard_warm_cache_after_navigation_seed(): void
    {
        config(['mutqin.perf_benchmarks' => true]);
        Artisan::call('db:seed', ['--class' => PerformanceLoadSeeder::class, '--force' => true]);
        $user = User::query()->where('email', 'perf-user-1@mutqin-load.test')->firstOrFail();

        $this->actingAs($user)->getJson('/api/dashboard?days=30')->assertOk();

        $measured = $this->countQueries(fn () => $this->actingAs($user)
            ->getJson('/api/dashboard?days=30')
            ->assertOk());

        $this->assertLessThanOrEqual(3, $measured['count']);
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function teacherWithStudent(): array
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
        ]);
        $group = LearningGroup::factory()->create([
            'organisation_id' => $organisation->id,
            'name' => 'Class A',
        ]);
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
        UserSession::query()->create([
            'user_id' => $student->id,
            'surah_number' => 1,
            'ayah_number' => 1,
            'status' => 'completed',
            'last_activity_at' => now(),
        ]);

        return [$teacher, $student];
    }
}