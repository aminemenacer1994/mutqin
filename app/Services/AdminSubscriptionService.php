<?php

namespace App\Services;

use App\Models\FeatureUsageCounter;
use App\Models\SubscriptionAdminAuditLog;
use App\Models\User;
use App\Services\Billing\SubscriptionEntitlement;
use App\Services\Billing\UsageService;
use App\Support\Billing\SubscriptionAccess;
use Illuminate\Support\Carbon;

/**
 * Super Admin subscription oversight. Complimentary grants never write Stripe columns.
 */
class AdminSubscriptionService
{
    public function __construct(private readonly UsageService $usage) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $counts = [
            'free' => 0,
            'premium' => 0,
            'premium_plus' => 0,
            'active_trials' => 0,
            'complimentary' => 0,
            'trial_conversions' => 0,
            'cancellations' => 0,
            'past_due' => 0,
        ];
        $mrrPence = 0;

        User::query()
            ->withoutSeededDemoAccounts()
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->select([
                'id',
                'subscription_status',
                'subscription_tier',
                'subscription_plan',
                'subscription_cancel_at_period_end',
                'subscription_trial_ends_at',
                'subscription_current_period_ends_at',
                'premium_plus_trial_used_at',
                'complimentary_pro_until',
                'admin_complimentary_tier',
                'admin_complimentary_until',
            ])
            ->chunkById(200, function ($users) use (&$counts, &$mrrPence) {
                foreach ($users as $user) {
                    if (! $user instanceof User) {
                        continue;
                    }
                    $this->tally($user, $counts, $mrrPence);
                }
            });

        $ai = $this->aiUsage();
        $costPence = (int) $ai['estimated_cost_pence_30d'];

        return [
            'generated_at' => now()->toIso8601String(),
            'counts' => $counts,
            'revenue' => [
                'currency' => (string) config('billing.currency', 'GBP'),
                'mrr_pence' => $mrrPence,
                'arr_pence' => $mrrPence * 12,
                'mrr' => $this->money($mrrPence),
                'arr' => $this->money($mrrPence * 12),
                'includes_trials' => false,
                'includes_complimentary' => false,
                'includes_lifetime' => false,
            ],
            'ai' => $ai,
            'cards' => [
                ['key' => 'free', 'label' => 'Free', 'value' => $counts['free']],
                ['key' => 'premium', 'label' => 'Premium', 'value' => $counts['premium']],
                ['key' => 'premium_plus', 'label' => 'Premium Plus', 'value' => $counts['premium_plus']],
                ['key' => 'active_trials', 'label' => 'Active trials', 'value' => $counts['active_trials']],
                ['key' => 'trial_conversions', 'label' => 'Trial conversions', 'value' => $counts['trial_conversions']],
                ['key' => 'complimentary', 'label' => 'Complimentary', 'value' => $counts['complimentary']],
                ['key' => 'cancellations', 'label' => 'Cancellations', 'value' => $counts['cancellations']],
                ['key' => 'mrr', 'label' => 'Monthly recurring', 'value' => $this->money($mrrPence)],
                ['key' => 'arr', 'label' => 'Annual recurring', 'value' => $this->money($mrrPence * 12)],
                ['key' => 'ai_cost', 'label' => 'AI cost (30 days)', 'value' => $this->money($costPence)],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(User $user): array
    {
        $entitlement = app(SubscriptionEntitlement::class);
        $allowance = $entitlement->allowanceSnapshot($user);
        $stripeTier = SubscriptionAccess::stripeTier($user);
        $effective = SubscriptionAccess::effectiveTier($user);

        return [
            'user_id' => (int) $user->id,
            'plan_name' => $this->planName($effective),
            'effective_tier' => $effective,
            'paid_tier' => $stripeTier,
            'paid_plan' => $user->subscription_plan,
            'billing_status' => $user->subscription_status ?: 'free',
            'cancel_at_period_end' => (bool) $user->subscription_cancel_at_period_end,
            'period_ends_at' => optional($user->subscription_current_period_ends_at)->toIso8601String(),
            'trial_ends_at' => optional($user->subscription_trial_ends_at)->toIso8601String(),
            'on_trial' => app(\App\Services\Billing\SubscriptionService::class)->onTrial($user),
            'has_stripe_customer' => $user->hasBillableStripeCustomer(),
            'complimentary' => [
                'tier' => SubscriptionAccess::adminComplimentaryTier($user),
                'until' => optional($user->admin_complimentary_until)->toIso8601String(),
                'active' => SubscriptionAccess::adminComplimentaryTier($user) !== null,
            ],
            'referral_complimentary_until' => SubscriptionAccess::hasComplimentaryPro($user)
                ? optional($user->complimentary_pro_until)->toIso8601String()
                : null,
            'usage' => [
                'ai_checks' => $allowance['ai_assessment'],
                'find_ayah' => $allowance['find_ayah'],
                'saved_sessions' => $allowance['saved_sessions'],
            ],
            'history' => $this->history($user),
        ];
    }

    public function grantComplimentary(User $actor, User $subject, string $tier, Carbon $until, ?string $ip): User
    {
        $this->assertActiveSubject($subject);
        $tier = $tier === 'pro' ? 'pro' : 'premium';
        $until = $this->boundedExpiry($until);
        $before = $this->complimentarySnapshot($subject);

        $subject->forceFill([
            'admin_complimentary_tier' => $tier,
            'admin_complimentary_until' => $until,
        ])->save();

        $this->record($actor, $subject, 'grant_complimentary', [
            'before' => $before,
            'after' => $this->complimentarySnapshot($subject->fresh()),
        ], $ip);

        AdminDashboardService::invalidateCaches();

        return $subject->fresh();
    }

    public function updateComplimentaryExpiry(User $actor, User $subject, Carbon $until, ?string $ip): User
    {
        $this->assertActiveSubject($subject);
        if (SubscriptionAccess::adminComplimentaryTier($subject) === null && $subject->admin_complimentary_tier === null) {
            abort(422, __('admin.subscription_no_complimentary'));
        }
        $until = $this->boundedExpiry($until);
        $before = $this->complimentarySnapshot($subject);
        $tier = in_array((string) $subject->admin_complimentary_tier, ['premium', 'pro'], true)
            ? (string) $subject->admin_complimentary_tier
            : 'premium';

        $subject->forceFill([
            'admin_complimentary_tier' => $tier,
            'admin_complimentary_until' => $until,
        ])->save();

        $this->record($actor, $subject, 'update_complimentary_expiry', [
            'before' => $before,
            'after' => $this->complimentarySnapshot($subject->fresh()),
        ], $ip);

        AdminDashboardService::invalidateCaches();

        return $subject->fresh();
    }

    public function revokeComplimentary(User $actor, User $subject, ?string $ip): User
    {
        $this->assertActiveSubject($subject);
        $before = $this->complimentarySnapshot($subject);

        $subject->forceFill([
            'admin_complimentary_tier' => null,
            'admin_complimentary_until' => null,
        ])->save();

        $this->record($actor, $subject, 'revoke_complimentary', [
            'before' => $before,
            'after' => $this->complimentarySnapshot($subject->fresh()),
        ], $ip);

        AdminDashboardService::invalidateCaches();

        return $subject->fresh();
    }

    /**
     * @param  list<string>  $features
     */
    public function resetAllowances(User $actor, User $subject, array $features, ?string $ip): int
    {
        $this->assertActiveSubject($subject);
        $updated = $this->usage->resetAuthorisedAllowance($subject, $features);

        $this->record($actor, $subject, 'reset_allowance', [
            'features' => array_values(array_intersect($features, UsageService::RESETTABLE_FEATURES)),
            'rows' => $updated,
        ], $ip);

        return $updated;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function record(User $actor, User $subject, string $action, array $metadata, ?string $ip = null): void
    {
        SubscriptionAdminAuditLog::query()->create([
            'actor_user_id' => $actor->id,
            'subject_user_id' => $subject->id,
            'action' => $action,
            'metadata' => $metadata,
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string, int>  $counts
     */
    private function tally(User $user, array &$counts, int &$mrrPence): void
    {
        $status = strtolower((string) ($user->subscription_status ?: 'free'));
        $stripeAccess = SubscriptionAccess::statusGrantsAccess(
            $status,
            $user->subscription_current_period_ends_at,
            (bool) $user->subscription_cancel_at_period_end,
        );
        $stripeTier = SubscriptionAccess::stripeTier($user);
        $complimentary = SubscriptionAccess::complimentaryTier($user) !== null;
        $onTrial = $status === 'trialing' && $stripeAccess;

        if ($complimentary && ! $stripeAccess) {
            $counts['complimentary']++;
        } elseif ($onTrial) {
            $counts['active_trials']++;
        } elseif ($stripeAccess && $stripeTier === 'pro') {
            $counts['premium_plus']++;
        } elseif ($stripeAccess && $stripeTier === 'premium') {
            $counts['premium']++;
        } else {
            $counts['free']++;
        }

        if (
            $user->premium_plus_trial_used_at !== null
            && $status === 'active'
            && $stripeTier === 'pro'
            && $stripeAccess
        ) {
            $counts['trial_conversions']++;
        }

        if (in_array($status, ['canceled', 'cancelled'], true) || $user->subscription_cancel_at_period_end) {
            $counts['cancellations']++;
        }

        if ($status === 'past_due') {
            $counts['past_due']++;
        }

        if ($stripeAccess && ! $onTrial) {
            $mrrPence += $this->recurringMonthlyPence($user);
        }
    }

    private function recurringMonthlyPence(User $user): int
    {
        $plan = config('billing.plans.'.(string) $user->subscription_plan);
        if (! is_array($plan)) {
            return 0;
        }
        $interval = (string) ($plan['interval'] ?? '');
        $amount = (int) ($plan['expected_unit_amount'] ?? 0);
        if ($interval === 'year') {
            return (int) round($amount / 12);
        }
        if ($interval === 'month') {
            return $amount;
        }

        return 0;
    }

    /**
     * @return array<string, mixed>
     */
    private function aiUsage(): array
    {
        $today = Carbon::now('UTC')->toDateString();
        $from = Carbon::now('UTC')->subDays(29)->toDateString();
        $eligible = fn () => User::query()->withoutSeededDemoAccounts()->select('users.id');

        $checksToday = (int) FeatureUsageCounter::query()
            ->where('feature', 'ai_assessment')
            ->whereDate('period_on', $today)
            ->whereIn('user_id', $eligible())
            ->sum('consumed');
        $checks30 = (int) FeatureUsageCounter::query()
            ->where('feature', 'ai_assessment')
            ->whereDate('period_on', '>=', $from)
            ->whereIn('user_id', $eligible())
            ->sum('consumed');
        $provider30 = (int) FeatureUsageCounter::query()
            ->where('feature', 'like', 'provider_%')
            ->whereDate('period_on', '>=', $from)
            ->whereIn('user_id', $eligible())
            ->sum('consumed');

        $unitPence = max(0, (int) config('billing.estimated_ai_check_cost_pence', 0));
        $units = $provider30 > 0 ? $provider30 : $checks30;

        return [
            'checks_today' => $checksToday,
            'checks_30d' => $checks30,
            'provider_units_30d' => $provider30,
            'cost_pence_per_check' => $unitPence,
            'estimated_cost_pence_30d' => $units * $unitPence,
            'estimated_cost' => $this->money($units * $unitPence),
            'cost_is_estimate' => true,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function history(User $user): array
    {
        return SubscriptionAdminAuditLog::query()
            ->where('subject_user_id', $user->id)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(function (SubscriptionAdminAuditLog $row) {
                return [
                    'id' => (int) $row->id,
                    'action' => (string) $row->action,
                    'metadata' => is_array($row->metadata) ? $row->metadata : [],
                    'created_at' => optional($row->created_at)->toIso8601String(),
                ];
            })
            ->all();
    }

    /**
     * @return array{tier: ?string, until: ?string}
     */
    private function complimentarySnapshot(User $user): array
    {
        return [
            'tier' => $user->admin_complimentary_tier,
            'until' => optional($user->admin_complimentary_until)->toIso8601String(),
        ];
    }

    private function boundedExpiry(Carbon $until): Carbon
    {
        $until = $until->copy()->utc();
        if ($until->isPast()) {
            abort(422, __('admin.subscription_expiry_past'));
        }
        if ($until->greaterThan(now()->addYears(5))) {
            abort(422, __('admin.subscription_expiry_too_far'));
        }

        return $until;
    }

    private function assertActiveSubject(User $user): void
    {
        if ($user->trashed()) {
            abort(422, __('admin.subscription_user_deleted'));
        }
    }

    private function planName(string $tier): string
    {
        return match ($tier) {
            'premium' => 'Premium',
            'pro' => 'Premium Plus',
            default => 'Free',
        };
    }

    private function money(int $pence): string
    {
        $symbol = (string) config('billing.currency_symbol', '£');

        return $symbol.number_format($pence / 100, 2, '.', '');
    }
}
