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

    public static function resolve(User $user): string
    {
        if ($user->isSuperAdmin()) {
            return self::PREMIUM_PLUS_ACTIVE;
        }

        $status = strtolower(trim((string) ($user->subscription_status ?: 'free')));
        $tier = $user->billingSubscriptionTier();
        $paid = SubscriptionAccess::grantsPaidAccess($user);

        if ($status === 'lifetime' || str_contains(strtolower((string) $user->subscription_plan), 'lifetime')) {
            return self::LIFETIME_ACCESS;
        }

        if ($status === 'paused') {
            return self::PAUSED;
        }

        if (in_array($status, ['unpaid', 'past_due'], true) && $paid) {
            return self::PAYMENT_FAILED;
        }

        if (in_array($status, ['incomplete', 'incomplete_expired'], true)) {
            return $paid ? self::PAYMENT_PROCESSING : self::EXPIRED;
        }

        if ($user->subscription_cancel_at_period_end && $paid) {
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
     * @return array{lifecycle: string, tier: string, paid_access: bool, status: string, plan: string}
     */
    public static function payload(User $user): array
    {
        return [
            'lifecycle' => self::resolve($user),
            'tier' => $user->billingSubscriptionTier(),
            'paid_access' => $user->hasPaidAccess(),
            'status' => strtolower((string) ($user->subscription_status ?: 'free')),
            'plan' => (string) ($user->subscription_plan ?: 'free'),
        ];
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