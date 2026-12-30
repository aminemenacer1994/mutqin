<?php

namespace App\Services\Billing;

use App\Models\AccessGrant;
use App\Models\BillingRecord;
use App\Models\MemorisationSyncState;
use App\Models\User;
use App\Services\UserAiReciteUsageService;
use App\Support\Billing\Catalogue;
use App\Support\Billing\PlanCatalog;
use App\Support\Billing\SubscriptionAccess;
use App\Support\Billing\SubscriptionLifecycle;
use App\Support\Billing\TrialEligibility;
use App\Support\MemorisationEngineState;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * One access decision for UI and API. Billing facts stay separate from grants.
 * Overlapping grants take the highest plan in the same scope; quotas are never added.
 */
class AccessResolver
{
    public const SCOPE_PERSONAL = 'personal';

    public const SCOPE_CLASSROOM = 'classroom';

    public function __construct(
        private readonly Catalogue $catalogue,
        private readonly PlanCatalog $plans,
        private readonly BillingProjector $projector,
        private readonly UsageService $usage,
        private readonly UserAiReciteUsageService $aiUsage,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function resolve(User $user, string $scope = self::SCOPE_PERSONAL): array
    {
        $scope = $scope === self::SCOPE_CLASSROOM ? self::SCOPE_CLASSROOM : self::SCOPE_PERSONAL;
        $record = $this->projector->project($user, 'personal');

        $grants = Schema::hasTable('access_grants')
            ? AccessGrant::query()
                ->where('owner_user_id', $user->id)
                ->where('scope', 'personal')
                ->get()
                ->filter(fn (AccessGrant $grant) => $grant->isActive())
                ->values()
            : collect($this->memoryGrants($user, $record))->filter(fn (AccessGrant $grant) => $grant->isActive())->values();

        $purchased = $record->purchased_plan ?: 'free';
        $winning = $this->winningGrant($grants);
        $grantPlan = $winning?->plan ?? 'free';
        $effective = $grantPlan;
        $source = $winning?->source ?? 'free';

        if ($user->isSuperAdmin()) {
            $effective = 'premium_plus';
            $source = EntitlementService::SOURCE_SUPER_ADMIN;
        } elseif ((bool) config('mutqin.unrestricted_subscription')) {
            $effective = 'premium_plus';
            $source = EntitlementService::SOURCE_UNRESTRICTED;
        }

        $features = $this->plans->resolvedFeatures(in_array($effective, ['premium', 'premium_plus'], true) ? $effective : 'free');
        if ($user->isSuperAdmin() || (bool) config('mutqin.unrestricted_subscription')) {
            $features = $this->plans->unionOfAllPlans();
        }

        $limits = $this->limitsFromFeatures($features);
        $usage = $this->usageSnapshot($user, $limits, $scope);
        $trialing = strtolower((string) $record->status) === 'trialing'
            && ($record->trial_ends_at === null || $record->trial_ends_at->isFuture());
        $lifecycle = SubscriptionLifecycle::payload($user);

        return [
            'catalogue_version' => $this->catalogue->version(),
            'scope' => $scope,
            'owner_user_id' => $user->id,
            'purchased_plan' => $purchased,
            'grant_plan' => $grantPlan,
            'grant_tier' => $this->catalogue->tierForCanonicalPlan($grantPlan),
            'effective_plan' => $effective,
            'effective_tier' => $this->catalogue->tierForCanonicalPlan($effective),
            'access_source' => $source,
            'billing_status' => $record->status,
            'billing' => [
                'stripe_customer_id' => $record->stripe_customer_id,
                'stripe_subscription_id' => $record->stripe_subscription_id,
                'stripe_price_id' => $record->stripe_price_id,
                'subscription_items' => $record->subscription_items ?? [],
                'purchased_plan' => $purchased,
                'purchased_plan_key' => $record->purchased_plan_key,
                'status' => $record->status,
                'period_starts_at' => $this->iso($record->period_starts_at),
                'period_ends_at' => $this->iso($record->period_ends_at),
                'trial_starts_at' => $this->iso($record->trial_starts_at),
                'trial_ends_at' => $this->iso($record->trial_ends_at),
                'cancel_at_period_end' => (bool) $record->cancel_at_period_end,
                'cancel_at' => $this->iso($record->cancel_at),
                'collection_paused' => (bool) $record->collection_paused,
                'grace_ends_at' => $this->iso($record->grace_ends_at),
                'has_payment_method' => $record->has_payment_method,
                'payment_action_required' => (bool) $record->payment_action_required,
                'scheduled_plan' => $record->scheduled_plan,
                'scheduled_at' => $this->iso($record->scheduled_at),
                'sync_state' => $record->sync_state,
            ],
            'trial' => [
                'eligible' => TrialEligibility::eligible($user),
                'active' => $trialing,
                'plan' => $trialing ? ($record->purchased_plan ?: 'premium_plus') : null,
                'ends_at' => $trialing ? $this->iso($record->trial_ends_at) : null,
                'clock' => $trialing ? 'subscription_trial' : null,
                'has_payment_method' => $record->has_payment_method,
                'subsequent_outcome' => $trialing
                    ? ($record->has_payment_method === false ? 'invoice_if_unpaid' : 'charge_or_invoice')
                    : null,
            ],
            'lifecycle' => $lifecycle,
            'grants' => $grants->map(fn (AccessGrant $grant) => [
                'source' => $grant->source,
                'plan' => $grant->plan,
                'scope' => $grant->scope,
                'starts_at' => $this->iso($grant->starts_at),
                'ends_at' => $this->iso($grant->ends_at),
                'clock' => $grant->clock,
            ])->all(),
            'capabilities' => [
                'memorisation' => $features['memorisation'] ?? 'essential',
                'translation' => ($features['translation'] ?? false) === true,
                'transliteration' => ($features['transliteration'] ?? false) === true,
                'word_by_word' => ($features['word_by_word'] ?? false) === true,
                'analytics' => $features['analytics'] ?? 'basic',
                'weak_ayahs' => ($features['weak_ayahs'] ?? false) === true,
                'achievements' => $features['achievements'] ?? 'basic',
                'offline_audio' => ($features['offline_audio'] ?? false) === true,
                'reports_basic_pdf' => ($features['reports_basic_pdf'] ?? false) === true,
                'reports_advanced_pdf' => ($features['reports_advanced_pdf'] ?? false) === true,
                'reports_csv' => ($features['reports_csv'] ?? false) === true,
                'reports_complete_progress' => ($features['reports_complete_progress'] ?? false) === true,
                'reports_achievements_all' => ($features['reports_achievements_all'] ?? false) === true,
                'hifz_plan_write' => ($features['hifz_plan_write'] ?? false) === true,
                'adaptive_assessment' => ($features['adaptive_assessment'] ?? false) === true,
                'practice_plan_retest' => ($features['practice_plan_retest'] ?? false) === true,
            ],
            'limits' => $limits,
            'usage' => $usage,
            'reset' => [
                'timezone' => (string) config('catalogue.reset_timezone', 'UTC'),
                'daily_at' => (string) config('catalogue.daily_reset', '00:00'),
                'resets_at' => $this->usage->resetsAt()->toIso8601String(),
            ],
            'denial_reasons' => $this->denialReasons($effective, $features, $usage),
            'denials' => $this->denials($effective, $features, $usage),
        ];
    }

    public function effectivePlan(User $user, string $scope = self::SCOPE_PERSONAL): string
    {
        return (string) $this->resolve($user, $scope)['effective_plan'];
    }

    public function effectiveTier(User $user, string $scope = self::SCOPE_PERSONAL): string
    {
        return (string) $this->resolve($user, $scope)['effective_tier'];
    }

    /**
     * @param  Collection<int, AccessGrant>  $grants
     */
    private function winningGrant($grants): ?AccessGrant
    {
        $sourceRank = [
            AccessGrant::SOURCE_LIFETIME => 50,
            AccessGrant::SOURCE_PAID => 40,
            AccessGrant::SOURCE_TRIAL => 30,
            AccessGrant::SOURCE_COMPLIMENTARY => 20,
            AccessGrant::SOURCE_BETA => 10,
        ];

        return $grants
            ->sort(function (AccessGrant $left, AccessGrant $right) use ($sourceRank) {
                if ($left->plan !== $right->plan) {
                    return $left->plan === $this->catalogue->higherPlan($left->plan, $right->plan) ? -1 : 1;
                }

                return ($sourceRank[$right->source] ?? 0) <=> ($sourceRank[$left->source] ?? 0);
            })
            ->first();
    }

    /**
     * @param  array<string, mixed>  $features
     * @return array<string, array{limit: int|null, unlimited: bool}>
     */
    private function limitsFromFeatures(array $features): array
    {
        $keys = [
            'ai_checks_per_day' => 'ai_checks_per_day',
            'saved_sessions' => 'saved_sessions',
            'ayah_searches_per_day' => 'ayah_searches_per_day',
        ];
        $limits = [];
        foreach ($keys as $key) {
            $value = $this->plans->featureValue($features, $key, 0);
            $unlimited = $value === null;
            $limits[$key] = [
                'limit' => $unlimited ? null : max(0, (int) $value),
                'unlimited' => $unlimited,
            ];
        }

        return $limits;
    }

    /**
     * @param  array<string, array{limit: int|null, unlimited: bool}>  $limits
     * @return array<string, mixed>
     */
    private function usageSnapshot(User $user, array $limits, string $scope): array
    {
        $resets = $this->usage->resetsAt()->toIso8601String();
        $aiUsed = $this->aiUsage->dailyCheckCount($user);
        $findUsed = $this->usage->consumedToday($user, 'find_ayah');

        if ($scope === self::SCOPE_CLASSROOM) {
            $assignedLimit = max(0, (int) config('mutqin.assigned_ai.checks_per_day', 20));

            return [
                'assigned_ai_assessment' => [
                    'used' => $this->usage->consumedToday($user, 'assigned_ai_assessment'),
                    'limit' => $assignedLimit,
                    'unlimited' => false,
                    'resets_at' => $resets,
                ],
            ];
        }

        return [
            'ai_assessment' => [
                'used' => $aiUsed,
                'limit' => $limits['ai_checks_per_day']['limit'],
                'unlimited' => $limits['ai_checks_per_day']['unlimited'],
                'resets_at' => $resets,
            ],
            'find_ayah' => [
                'used' => $findUsed,
                'limit' => $limits['ayah_searches_per_day']['limit'],
                'unlimited' => $limits['ayah_searches_per_day']['unlimited'],
                'resets_at' => $resets,
            ],
            'saved_sessions' => [
                'used' => $this->personalSavedSessionCount($user),
                'limit' => $limits['saved_sessions']['limit'],
                'unlimited' => $limits['saved_sessions']['unlimited'],
                'resets_at' => null,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $features
     * @param  array<string, mixed>  $usage
     * @return list<string>
     */
    private function denialReasons(string $effective, array $features, array $usage): array
    {
        return array_values(array_unique(array_map(
            fn (array $denial) => (string) $denial['reason'].':'.$denial['feature'],
            $this->denials($effective, $features, $usage),
        )));
    }

    /**
     * @param  array<string, mixed>  $features
     * @param  array<string, mixed>  $usage
     * @return list<array{feature: string, reason: string, upgrade: list<string>}>
     */
    private function denials(string $effective, array $features, array $usage): array
    {
        $denials = [];
        $unavailable = [
            'word_by_word' => ($features['word_by_word'] ?? false) !== true,
            'offline_audio' => ($features['offline_audio'] ?? false) !== true,
            'memorisation.advanced' => ($features['memorisation'] ?? 'essential') !== 'advanced',
            'analytics.advanced' => ($features['analytics'] ?? 'basic') !== 'advanced',
            'weak_ayahs' => ($features['weak_ayahs'] ?? false) !== true,
            'hifz_plan_write' => ($features['hifz_plan_write'] ?? false) !== true,
            'adaptive_assessment' => ($features['adaptive_assessment'] ?? false) !== true,
            'practice_plan_retest' => ($features['practice_plan_retest'] ?? false) !== true,
        ];
        foreach ($unavailable as $feature => $blocked) {
            if ($blocked) {
                $denials[] = [
                    'feature' => $feature,
                    'reason' => 'feature_unavailable',
                    'upgrade' => $this->catalogue->upgradeTargets($feature, $effective),
                ];
            }
        }

        foreach (['ai_assessment' => 'ai_checks_per_day', 'find_ayah' => 'ayah_searches_per_day'] as $usageKey => $capability) {
            $meter = $usage[$usageKey] ?? null;
            if (is_array($meter) && ($meter['unlimited'] ?? false) !== true && isset($meter['limit'], $meter['used']) && (int) $meter['used'] >= (int) $meter['limit']) {
                $denials[] = [
                    'feature' => $usageKey,
                    'reason' => 'quota_exhausted',
                    'upgrade' => $this->catalogue->upgradeTargets($capability, $effective),
                ];
            }
        }

        $saved = $usage['saved_sessions'] ?? null;
        if (is_array($saved) && ($saved['unlimited'] ?? false) !== true && isset($saved['limit'], $saved['used']) && (int) $saved['used'] >= (int) $saved['limit']) {
            $denials[] = [
                'feature' => 'saved_sessions',
                'reason' => 'capacity_exhausted',
                'upgrade' => $this->catalogue->upgradeTargets('saved_sessions', $effective),
            ];
        }

        return $denials;
    }

    private function personalSavedSessionCount(User $user): int
    {
        $record = MemorisationSyncState::query()->where('user_id', $user->id)->first(['state']);
        if (! is_string($record?->state) || $record->state === '') {
            return 0;
        }

        $state = json_decode($record->state, true);

        return MemorisationEngineState::countSavedSessions(is_array($state) ? $state : null);
    }

    private function iso(mixed $value): ?string
    {
        return $value instanceof Carbon ? $value->toIso8601String() : null;
    }

    /**
     * @return list<AccessGrant>
     */
    private function memoryGrants(User $user, BillingRecord $record): array
    {
        $grants = [];
        $plan = $record->purchased_plan ?: $this->catalogue->canonicalPlanForTier($user->subscription_tier);
        $status = strtolower((string) $record->status);
        if ($status === 'lifetime' && in_array($plan, ['premium', 'premium_plus'], true)) {
            $grants[] = new AccessGrant([
                'source' => AccessGrant::SOURCE_LIFETIME,
                'plan' => $plan,
                'scope' => 'personal',
                'ends_at' => null,
            ]);
        } elseif (in_array($plan, ['premium', 'premium_plus'], true) && SubscriptionAccess::userGrantsStripeAccess($user)) {
            $grants[] = new AccessGrant([
                'source' => $status === 'trialing' ? AccessGrant::SOURCE_TRIAL : AccessGrant::SOURCE_PAID,
                'plan' => $plan,
                'scope' => 'personal',
                'ends_at' => SubscriptionAccess::verifiedAccessEndsAt($user),
            ]);
        }

        $admin = SubscriptionAccess::adminComplimentaryTier($user);
        if ($admin !== null) {
            $grants[] = new AccessGrant([
                'source' => AccessGrant::SOURCE_COMPLIMENTARY,
                'plan' => $this->catalogue->canonicalPlanForTier($admin),
                'scope' => 'personal',
                'ends_at' => $user->admin_complimentary_until,
            ]);
        }
        if (SubscriptionAccess::hasComplimentaryPro($user)) {
            $grants[] = new AccessGrant([
                'source' => AccessGrant::SOURCE_COMPLIMENTARY,
                'plan' => 'premium_plus',
                'scope' => 'personal',
                'ends_at' => $user->complimentary_pro_until,
            ]);
        }

        return $grants;
    }
}
