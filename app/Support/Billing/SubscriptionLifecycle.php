<?php

namespace App\Support\Billing;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Authoritative subscription lifecycle label for UI and client sync.
 * Access still comes from SubscriptionAccess and stored Stripe rows.
 */
final class SubscriptionLifecycle
{
    public const FREE = 'free';

    public const TRIAL_ACTIVE = 'trial_active';

    public const PREMIUM_ACTIVE = 'premium_active';

    public const PREMIUM_PLUS_ACTIVE = 'premium_plus_active';

    public const PAYMENT_PROCESSING = 'payment_processing';

    public const PAYMENT_FAILED = 'payment_failed';

    public const CANCELLATION_SCHEDULED = 'cancellation_scheduled';

    public const DOWNGRADE_SCHEDULED = 'downgrade_scheduled';

    public const UPGRADE_SCHEDULED = 'upgrade_scheduled';

    public const PAUSED = 'paused';

    public const EXPIRED = 'expired';

    public const LIFETIME_ACCESS = 'lifetime_access';

    public const NEEDS_RECONCILE = 'needs_reconcile';

    public static function resolve(User $user): string
    {
        if ($user->isSuperAdmin()) {
            return self::PREMIUM_PLUS_ACTIVE;
        }

        $status = strtolower(trim((string) ($user->subscription_status ?: 'free')));
        $tier = SubscriptionAccess::higherTier(
            SubscriptionAccess::stripeTier($user),
            SubscriptionAccess::complimentaryTier($user) ?? 'free',
        );
        $paid = SubscriptionAccess::userGrantsStripeAccess($user)
            || SubscriptionAccess::complimentaryTier($user) !== null;

        if ($status === 'lifetime' || str_contains(strtolower((string) $user->subscription_plan), 'lifetime')) {
            return self::LIFETIME_ACCESS;
        }

        if (! SubscriptionAccess::isKnownStatus($status) || self::unknownMapping($user)) {
            return self::NEEDS_RECONCILE;
        }

        if ($status === 'paused') {
            return self::PAUSED;
        }

        if ((bool) $user->subscription_payment_action_required || in_array($status, ['incomplete'], true)) {
            return $paid ? self::PAYMENT_PROCESSING : self::PAYMENT_PROCESSING;
        }

        if (in_array($status, ['unpaid', 'past_due'], true) && $paid) {
            return self::PAYMENT_FAILED;
        }

        if (in_array($status, ['incomplete_expired'], true)) {
            return $paid ? self::PAYMENT_PROCESSING : self::EXPIRED;
        }

        if (SubscriptionAccess::cancellationScheduled($user) && $paid) {
            return self::CANCELLATION_SCHEDULED;
        }

        if ($paid && $user->subscription_scheduled_plan && $user->subscription_scheduled_at instanceof Carbon) {
            $scheduledTier = self::tierFromPlanKey((string) $user->subscription_scheduled_plan);
            $currentRank = self::tierRank($tier);
            $scheduledRank = self::tierRank($scheduledTier);
            if ($scheduledRank < $currentRank) {
                return self::DOWNGRADE_SCHEDULED;
            }
            if ($scheduledRank > $currentRank) {
                return self::UPGRADE_SCHEDULED;
            }
        }

        if ($status === 'trialing' && $paid) {
            return self::TRIAL_ACTIVE;
        }

        if ($paid) {
            return $tier === 'premium' ? self::PREMIUM_ACTIVE : self::PREMIUM_PLUS_ACTIVE;
        }

        if (self::wasPreviouslySubscribed($user)) {
            return self::EXPIRED;
        }

        return self::FREE;
    }

    /**
     * Policy state used by Phase 3 access/UI. Complimentary grants can keep a
     * paid policy state after the Stripe subscription ends.
     */
    public static function policyState(User $user): string
    {
        $lifecycle = self::resolve($user);
        $paid = SubscriptionAccess::grantsPaidAccess($user);

        return match ($lifecycle) {
            self::FREE => 'free',
            self::TRIAL_ACTIVE => 'eligible_trial',
            self::PREMIUM_ACTIVE, self::PREMIUM_PLUS_ACTIVE, self::LIFETIME_ACCESS => 'active_paid',
            self::PAYMENT_PROCESSING => 'pending',
            self::PAYMENT_FAILED => 'failed_renewal',
            self::CANCELLATION_SCHEDULED => 'cancellation_scheduled',
            self::PAUSED, self::EXPIRED => $paid ? 'active_paid' : 'ended',
            self::NEEDS_RECONCILE => 'unknown',
            default => $paid ? 'active_paid' : 'free',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function payload(User $user): array
    {
        $ends = SubscriptionAccess::verifiedAccessEndsAt($user);

        return [
            'lifecycle' => self::resolve($user),
            'policy_state' => self::policyState($user),
            'tier' => SubscriptionAccess::higherTier(
                SubscriptionAccess::stripeTier($user),
                SubscriptionAccess::complimentaryTier($user) ?? 'free',
            ),
            'paid_access' => SubscriptionAccess::grantsPaidAccess($user),
            'status' => strtolower((string) ($user->subscription_status ?: 'free')),
            'plan' => (string) ($user->subscription_plan ?: 'free'),
            'access_ends_at' => $ends?->toIso8601String(),
            'cancel_at' => $user->subscription_cancel_at?->toIso8601String(),
            'cancel_at_period_end' => (bool) $user->subscription_cancel_at_period_end,
            'collection_paused' => (bool) $user->subscription_collection_paused,
            'payment_action_required' => (bool) $user->subscription_payment_action_required,
            'trial_eligible' => TrialEligibility::eligible($user),
            'has_payment_method' => $user->subscription_has_payment_method,
        ];
    }

    private static function unknownMapping(User $user): bool
    {
        $priceId = trim((string) $user->stripe_price_id);
        if ($priceId === '') {
            return false;
        }

        $catalogue = app(Catalogue::class);
        $mapping = $catalogue->mappingStatus($priceId);

        return $mapping === null || $mapping === 'unresolved_tier';
    }

    private static function wasPreviouslySubscribed(User $user): bool
    {
        $status = strtolower((string) $user->subscription_status);

        return in_array($status, [
            'canceled',
            'cancelled',
            'unpaid',
            'past_due',
            'incomplete_expired',
            'paused',
        ], true) || $user->stripe_subscription_id || $user->stripe_customer_id;
    }

    private static function tierFromPlanKey(string $planKey): string
    {
        $planKey = strtolower($planKey);
        if (str_contains($planKey, 'plus') || str_starts_with($planKey, 'pro')) {
            return 'pro';
        }
        if (str_contains($planKey, 'premium')) {
            return 'premium';
        }

        return 'free';
    }

    private static function tierRank(string $tier): int
    {
        return match (strtolower($tier)) {
            'premium' => 1,
            'pro' => 2,
            default => 0,
        };
    }
}
