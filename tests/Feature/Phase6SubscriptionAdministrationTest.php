<?php

namespace Tests\Feature;

use App\Enums\AccountRole;
use App\Enums\AssignmentKind;
use App\Models\FeatureUsageCounter;
use App\Models\SubscriptionAdminAuditLog;
use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;
use App\Models\TeacherBetaInvitation;
use App\Models\User;
use App\Services\Auth\UserRoleService;
use App\Services\Billing\EntitlementService;
use App\Services\Billing\SubscriptionEntitlement;
use App\Services\Billing\SubscriptionService;
use App\Services\Billing\UsageService;
use App\Services\Parent\ParentAccessAuthorizer;
use App\Services\UserAiReciteUsageService;
use App\Support\Billing\EntitlementCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Phase6SubscriptionAdministrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mutqin.admin_emails' => ['admin@example.com', 'menacer72@gmail.com'],
            'billing.payment_grace_days' => 0,
            'billing.estimated_ai_check_cost_pence' => 2,
            'mutqin.assigned_ai.checks_per_day' => 2,
            'mutqin.unrestricted_subscription' => false,
        ]);
    }

    public function test_subscription_overview_uses_live_accounts_and_excludes_complimentary_from_revenue(): void
    {
        $admin = $this->admin();
        User::factory()->create(['email' => 'free@example.com']);
        User::factory()->premium()->create(['email' => 'premium@example.com']);
        User::factory()->pro()->create(['email' => 'plus@example.com']);
        User::factory()->pro()->create([
            'email' => 'converted@example.com',
            'premium_plus_trial_used_at' => now()->subDay(),
        ]);
        User::factory()->create([
            'email' => 'trial@example.com',
            'subscription_status' => 'trialing',
            'subscription_tier' => 'pro',
            'subscription_plan' => 'premium_plus_monthly',
            'subscription_trial_ends_at' => now()->addDays(3),
            'subscription_current_period_ends_at' => now()->addDays(3),
        ]);
        User::factory()->create([
            'email' => 'comp@example.com',
            'admin_complimentary_tier' => 'pro',
            'admin_complimentary_until' => now()->addMonth(),
        ]);
        User::factory()->premium()->create([
            'email' => 'cancelled@example.com',
            'subscription_status' => 'canceled',
            'subscription_cancel_at_period_end' => false,
        ]);
        User::factory()->premium()->create([
            'email' => 'failed@example.com',
            'subscription_status' => 'past_due',
            'subscription_current_period_ends_at' => now()->subDay(),
        ]);
        User::factory()->create(['email' => 'demo@mutqin.test']);

        $today = now('UTC')->toDateString();
        FeatureUsageCounter::query()->create([
            'user_id' => User::query()->where('email', 'free@example.com')->value('id'),
            'feature' => 'ai_assessment',
            'period_on' => $today,
            'consumed' => 3,
        ]);
        FeatureUsageCounter::query()->create([
            'user_id' => User::query()->where('email', 'free@example.com')->value('id'),
            'feature' => 'provider_ai_assessment',
            'period_on' => $today,
            'consumed' => 3,
        ]);

        $overview = $this->actingAs($admin)
            ->getJson(route('api.admin.subscriptions.overview'))
            ->assertOk()
            ->json();

        $this->assertSame(4, $overview['counts']['free']);
        $this->assertSame(1, $overview['counts']['premium']);
        $this->assertSame(2, $overview['counts']['premium_plus']);
        $this->assertSame(1, $overview['counts']['active_trials']);
        $this->assertSame(1, $overview['counts']['trial_conversions']);
        $this->assertSame(1, $overview['counts']['complimentary']);
        $this->assertSame(1, $overview['counts']['cancellations']);
        $this->assertSame(1, $overview['counts']['past_due']);
        $this->assertSame(299 + 499 + 499, $overview['revenue']['mrr_pence']);
        $this->assertSame((299 + 499 + 499) * 12, $overview['revenue']['arr_pence']);
        $this->assertFalse($overview['revenue']['includes_complimentary']);
        $this->assertSame(3, $overview['ai']['checks_today']);
        $this->assertSame(6, $overview['ai']['estimated_cost_pence_30d']);
        $this->assertTrue($overview['ai']['cost_is_estimate']);
        $this->assertArrayNotHasKey('payment_method', $overview);
        $this->assertArrayNotHasKey('card', $overview);
    }

    public function test_complimentary_grant_is_audited_and_does_not_change_paid_billing(): void
    {
        $admin = $this->admin();
        $user = User::factory()->premium()->create([
            'stripe_customer_id' => 'cus_live_123',
            'stripe_subscription_id' => 'sub_live_123',
        ]);
        $before = $user->only([
            'subscription_status',
            'subscription_tier',
            'subscription_plan',
            'stripe_customer_id',
            'stripe_subscription_id',
        ]);
        $entitlementVersion = app(EntitlementCache::class)->version($user);

        $this->actingAs($admin)
            ->postJson(route('api.admin.users.subscription.grant', $user), [
                'tier' => 'pro',
                'until' => now()->addMonth()->toDateString(),
                'confirmed' => false,
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('subscription_admin_audit_logs', 0);

        $this->actingAs($admin)
            ->postJson(route('api.admin.users.subscription.grant', $user), [
                'tier' => 'pro',
                'until' => now()->addMonth()->toDateString(),
                'confirmed' => true,
            ])
            ->assertOk()
            ->assertJsonPath('subscription.complimentary.active', true)
            ->assertJsonPath('subscription.paid_tier', 'premium')
            ->assertJsonMissingPath('subscription.card')
            ->assertJsonMissingPath('subscription.payment_method');

        $fresh = $user->fresh();
        $this->assertSame($before, $fresh->only(array_keys($before)));
        $this->assertSame('pro', $fresh->admin_complimentary_tier);
        $this->assertSame('pro', $fresh->billingSubscriptionTier());
        $this->assertSame($entitlementVersion + 1, app(EntitlementCache::class)->version($fresh));
        $this->assertTrue($fresh->hasProAccess());

        $this->actingAs($admin)
            ->deleteJson(route('api.admin.users.subscription.revoke', $user), ['confirmed' => true])
            ->assertOk()
            ->assertJsonPath('subscription.complimentary.active', false);

        $this->assertNull($fresh->fresh()->admin_complimentary_until);
        $this->assertSame('premium', $fresh->fresh()->billingSubscriptionTier());
        $this->assertSame($entitlementVersion + 2, app(EntitlementCache::class)->version($fresh->fresh()));
        $this->assertSame(2, SubscriptionAdminAuditLog::query()->count());
    }

    public function test_admin_can_create_a_selected_premium_plus_account_without_starting_paid_billing(): void
    {
        $admin = $this->admin();

        $response = $this->actingAs($admin)->postJson('/api/admin/users', [
            'name' => 'Complimentary Plus',
            'email' => 'complimentary-plus@example.com',
            'password' => 'secret12',
            'subscription_status' => 'none',
            'subscription_tier' => 'none',
            'complimentary_tier' => 'pro',
            'complimentary_until' => now()->addYear()->toDateString(),
        ]);

        $response->assertCreated();
        $user = User::query()->where('email', 'complimentary-plus@example.com')->firstOrFail();
        $decision = app(EntitlementService::class)->decision($user, 'offline_audio');

        $this->assertSame('none', $user->subscription_status);
        $this->assertSame('none', $user->subscription_tier);
        $this->assertNull($user->stripe_customer_id);
        $this->assertSame('pro', $user->billingSubscriptionTier());
        $this->assertTrue($decision['allowed']);
        $this->assertSame('premium_plus', $decision['plan']);
        $this->assertDatabaseHas('subscription_admin_audit_logs', [
            'actor_user_id' => $admin->id,
            'subject_user_id' => $user->id,
            'action' => 'grant_complimentary',
        ]);
    }

    public function test_invalid_complimentary_expiry_does_not_leave_a_partially_created_account(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson('/api/admin/users', [
            'name' => 'Invalid Complimentary Plus',
            'email' => 'invalid-complimentary-plus@example.com',
            'password' => 'secret12',
            'subscription_status' => 'none',
            'subscription_tier' => 'none',
            'complimentary_tier' => 'pro',
            'complimentary_until' => now()->addYears(6)->toDateString(),
        ])->assertStatus(422);

        $this->assertDatabaseMissing('users', ['email' => 'invalid-complimentary-plus@example.com']);
        $this->assertDatabaseCount('subscription_admin_audit_logs', 0);
    }

    public function test_allowance_reset_is_confirmed_scoped_and_leaves_provider_cost(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $other = User::factory()->create();
        $today = now('UTC')->toDateString();
        foreach ([$user, $other] as $account) {
            FeatureUsageCounter::query()->create([
                'user_id' => $account->id,
                'feature' => 'ai_assessment',
                'period_on' => $today,
                'consumed' => 4,
                'reserved' => 0,
            ]);
        }
        FeatureUsageCounter::query()->create([
            'user_id' => $user->id,
            'feature' => 'provider_ai_assessment',
            'period_on' => $today,
            'consumed' => 4,
        ]);

        $learner = User::factory()->create();
        $this->actingAs($learner)
            ->postJson(route('api.admin.users.subscription.reset', $user), [
                'features' => ['ai_assessment'],
                'confirmed' => true,
            ])
            ->assertForbidden();

        $this->actingAs($admin)
            ->postJson(route('api.admin.users.subscription.reset', $user), [
                'features' => ['provider_ai_assessment'],
                'confirmed' => true,
            ])
            ->assertStatus(422);

        $this->actingAs($admin)
            ->postJson(route('api.admin.users.subscription.reset', $user), [
                'features' => ['ai_assessment'],
                'confirmed' => true,
            ])
            ->assertOk();

        $this->assertSame(0, (int) FeatureUsageCounter::query()->where('user_id', $user->id)->where('feature', 'ai_assessment')->value('consumed'));
        $this->assertSame(4, (int) FeatureUsageCounter::query()->where('user_id', $other->id)->where('feature', 'ai_assessment')->value('consumed'));
        $this->assertSame(4, (int) FeatureUsageCounter::query()->where('user_id', $user->id)->where('feature', 'provider_ai_assessment')->value('consumed'));
        $this->assertDatabaseHas('subscription_admin_audit_logs', [
            'actor_user_id' => $admin->id,
            'subject_user_id' => $user->id,
            'action' => 'reset_allowance',
        ]);
    }

    public function test_account_matrix_keeps_personal_teacher_parent_and_admin_access_apart(): void
    {
        $free = User::factory()->create();
        $premium = User::factory()->premium()->create();
        $plus = User::factory()->pro()->create();
        $trial = User::factory()->create([
            'subscription_status' => 'trialing',
            'subscription_tier' => 'pro',
            'subscription_plan' => 'premium_plus_monthly',
            'subscription_trial_ends_at' => now()->addDays(2),
            'subscription_current_period_ends_at' => now()->addDays(2),
        ]);
        $expiredTrial = User::factory()->create([
            'subscription_status' => 'trialing',
            'subscription_tier' => 'pro',
            'subscription_trial_ends_at' => now()->subDay(),
            'subscription_current_period_ends_at' => now()->subDay(),
        ]);
        $complimentary = User::factory()->create([
            'admin_complimentary_tier' => 'premium',
            'admin_complimentary_until' => now()->addWeek(),
        ]);
        $expiredComplimentary = User::factory()->create([
            'admin_complimentary_tier' => 'pro',
            'admin_complimentary_until' => now()->subMinute(),
        ]);
        $cancelled = User::factory()->premium()->create([
            'subscription_status' => 'canceled',
            'subscription_cancel_at_period_end' => false,
        ]);
        $failed = User::factory()->premium()->create([
            'subscription_status' => 'past_due',
            'subscription_current_period_ends_at' => now()->subDay(),
        ]);
        $downgraded = User::factory()->pro()->create();
        $downgraded->forceFill([
            'subscription_tier' => 'premium',
            'subscription_plan' => 'premium_monthly',
        ])->save();

        $this->assertSame('free', $free->billingSubscriptionTier());
        $this->assertSame('premium', $premium->fresh()->billingSubscriptionTier());
        $this->assertFalse($premium->isTeacher());
        $this->assertFalse($premium->isParent());
        $this->assertSame('pro', $plus->billingSubscriptionTier());
        $this->assertTrue(app(SubscriptionService::class)->onTrial($trial));
        $this->assertSame('free', $expiredTrial->fresh()->billingSubscriptionTier());
        $this->assertSame('premium', $complimentary->fresh()->billingSubscriptionTier());
        $this->assertSame('free', $expiredComplimentary->fresh()->billingSubscriptionTier());
        $this->assertFalse($cancelled->fresh()->hasPaidAccess());
        $this->assertFalse($failed->fresh()->hasPaidAccess());
        $this->assertSame('premium', $downgraded->fresh()->billingSubscriptionTier());
        $this->assertFalse($downgraded->fresh()->hasProAccess());

        $this->enableParentFeatures();
        $child = User::factory()->create();
        $this->assertFalse(app(ParentAccessAuthorizer::class)->allows($premium, $child));

        $counter = FeatureUsageCounter::query()->create([
            'user_id' => $premium->id,
            'feature' => 'ai_assessment',
            'period_on' => now('UTC')->toDateString(),
            'consumed' => 3,
        ]);
        app(UserRoleService::class)->grant($premium, AccountRole::Teacher);
        app(UserRoleService::class)->grant($premium, AccountRole::Parent);
        $this->assertSame(3, (int) $counter->fresh()->consumed);
        $this->assertSame('premium', $premium->fresh()->billingSubscriptionTier());
        $this->assertTrue($premium->fresh()->isTeacher());

        $super = User::factory()->admin()->create([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
        ]);
        $this->assertSame('pro', app(EntitlementService::class)->effectiveTier($super));
        $this->assertTrue($super->hasProAccess());
        $this->assertSame('free', $super->billingSubscriptionTier());
    }

    public function test_teacher_assigned_ai_uses_the_teacher_allowance(): void
    {
        config([
            'services.speechmatics.api_key' => 'speechmatics-test-key-123456',
            'services.speechmatics.region' => 'eu',
            'services.speechmatics.token_ttl' => 120,
            'services.speechmatics.usage_cap.enabled' => true,
            'services.speechmatics.usage_cap.daily_user_token_mints' => 10,
            'services.speechmatics.usage_cap.daily_global_token_mints' => 10,
        ]);
        Http::fake([
            'https://mp.speechmatics.com/*' => Http::response(['key_value' => 'rt-test-token'], 201),
        ]);

        $teacher = User::factory()->create();
        $student = User::factory()->create();
        $assignment = TeacherAssignment::factory()->create([
            'teacher_id' => $teacher->id,
            'kind' => AssignmentKind::AiRecite,
            'surah_number' => 1,
            'ayah_start' => 1,
            'ayah_end' => 3,
        ]);
        $recipient = TeacherAssignmentRecipient::factory()->create([
            'teacher_assignment_id' => $assignment->id,
            'student_id' => $student->id,
        ]);
        $today = now('UTC')->toDateString();
        FeatureUsageCounter::query()->create([
            'user_id' => $student->id,
            'feature' => 'ai_assessment',
            'period_on' => $today,
            'consumed' => 5,
        ]);

        $this->actingAs($student)
            ->postJson(route('memorisation.transcription-token'))
            ->assertStatus(429);

        $this->actingAs($student)
            ->postJson(route('memorisation.transcription-token'), [
                'teacher_assignment_recipient_id' => $recipient->id,
                'surah_number' => 1,
                'ayah_start' => 1,
                'ayah_end' => 3,
            ])
            ->assertOk()
            ->assertJsonPath('access_token', 'rt-test-token');

        $this->assertSame(5, (int) FeatureUsageCounter::query()->where('user_id', $student->id)->where('feature', 'ai_assessment')->value('consumed'));
        $this->assertSame(1, (int) FeatureUsageCounter::query()->where('user_id', $teacher->id)->where('feature', SubscriptionEntitlement::ASSIGNED_AI_ASSESSMENT)->value('reserved'));

        $this->actingAs($student)
            ->postJson(route('memorisation.transcription-token'), [
                'teacher_assignment_recipient_id' => 999999,
                'surah_number' => 1,
                'ayah_start' => 1,
                'ayah_end' => 3,
            ])
            ->assertStatus(422);

        $entitlement = app(SubscriptionEntitlement::class);
        $this->assertTrue($entitlement->authoriseAssignedAiAssessment($student, $recipient->id, 1, 1, 3)['allowed']);
        $this->assertFalse($entitlement->authoriseAssignedAiAssessment($student, $recipient->id, 1, 1, 3)['allowed']);
        $this->assertSame(5, app(UsageService::class)->consumedOnlyToday($student, 'ai_assessment'));
    }

    public function test_billing_status_edits_are_audited_and_refresh_entitlements(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create([
            'subscription_status' => 'trialing',
            'subscription_tier' => 'premium',
            'subscription_current_period_ends_at' => now()->addWeek(),
        ]);
        $before = app(EntitlementCache::class)->version($user);

        $this->actingAs($admin)
            ->postJson(route('api.admin.users.bulk'), [
                'action' => 'update_status',
                'user_ids' => [$user->id],
                'subscription_status' => 'canceled',
            ])
            ->assertOk();

        $this->assertSame('canceled', $user->fresh()->subscription_status);
        $this->assertGreaterThan($before, app(EntitlementCache::class)->version($user->fresh()));
        $this->assertDatabaseHas('subscription_admin_audit_logs', [
            'subject_user_id' => $user->id,
            'action' => 'billing_status_change',
        ]);

        $this->actingAs($admin)
            ->patchJson(route('api.admin.users.update', $user), [
                'subscription_tier' => 'premium_plus',
            ])
            ->assertOk()
            ->assertJsonPath('user.subscription_tier', 'pro');
    }

    public function test_private_beta_keeps_checkout_closed_and_the_teacher_daily_limit(): void
    {
        config([
            'mutqin.teacher_beta.enabled' => true,
            'mutqin.teacher_beta.host' => 'beta.mutqin.ai',
            'mutqin.teacher_beta.billing_disabled' => true,
            'mutqin.teacher_beta.ai_recite_daily_limit' => 5,
        ]);

        $teacher = User::factory()->create(['email' => 'beta-teacher@example.com']);
        app(UserRoleService::class)->grant($teacher, AccountRole::Teacher);
        TeacherBetaInvitation::query()->create([
            'email' => 'beta-teacher@example.com',
            'accepted_at' => now(),
        ]);

        $this->actingAs($teacher)
            ->post('https://beta.mutqin.ai/checkout', ['plan' => 'premium_plus_monthly'])
            ->assertNotFound();

        $this->assertSame(5, app(UserAiReciteUsageService::class)->resolvedDailyLimit($teacher->fresh()));

        $super = User::factory()->admin()->create([
            'email' => 'menacer72@gmail.com',
            'email_verified_at' => now(),
        ]);
        $this->actingAs($super)->get('https://beta.mutqin.ai/');
        $this->assertNull(app(UserAiReciteUsageService::class)->resolvedDailyLimit($super->fresh()));
    }

    public function test_plan_filter_finds_complimentary_accounts(): void
    {
        $admin = $this->admin();
        $match = User::factory()->create([
            'email' => 'gift@example.com',
            'admin_complimentary_tier' => 'premium',
            'admin_complimentary_until' => now()->addDay(),
        ]);
        User::factory()->premium()->create(['email' => 'paid@example.com']);

        $this->actingAs($admin)
            ->getJson(route('api.admin.users', ['plan' => 'complimentary']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('users.0.id', $match->id);
    }

    private function admin(): User
    {
        return User::factory()->admin()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);
    }
}
