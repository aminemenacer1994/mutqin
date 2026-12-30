<?php

namespace App\Support\Billing;

use App\Models\User;
use App\Services\Billing\AccessResolver;
use Illuminate\Support\Carbon;

/**
 * Paid access is derived from stored Stripe state, never from the browser.
 *
 * active, trialing — access while the verified clock has not ended.
 * past_due — access until the stored grace expiry; retries never restart it.
 * scheduled cancellation — access until cancel_at or the item/subscription period end.
 * unpaid, incomplete, incomplete_expired, paused, and a finished cancellation — Free
 * unless another valid grant remains.
 * Collection pause is not a subscription pause.
 */
final class SubscriptionAccess
{
    public const ENTITLED_STATUSES = ['active', 'trialing', 'lifetime'];

    public const ENDED_STATUSES = [
        'free',
        'unpaid',
        'incomplete',
        'incomplete_expired',
        'paused',
        'canceled',
        'cancelled',
    ];

    public static function grantsPaidAccess(User $user): bool
    {
        if (self::complimentaryTier($user) !== null) {
            return true;
        }

        return self::userGrantsStripeAccess($user);
    }

    /**
     * Paid Stripe tier only. Complimentary access is applied separately so an
     * admin grant cannot be mistaken for a paid subscription.
     */
    public static function stripeTier(User $user): string
    {
        if (! self::userGrantsStripeAccess($user)) {
            return 'free';
        }

        $tier = strtolower((string) ($user->subscription_tier ?? 'free'));

        return in_array($tier, ['premium', 'pro'], true) ? $tier : 'free';
    }

    /** Referral Pro and admin complimentary access, without reading Stripe columns. */
    public static function complimentaryTier(User $user): ?string
    {
        $referral = self::hasComplimentaryPro($user) ? 'pro' : null;
        $admin = self::adminComplimentaryTier($user);
        if ($admin === null) {
            return $referral;
        }
        if ($referral === null) {
            return $admin;
        }

        return self::higherTier($admin, $referral);
    }

    public static function effectiveTier(User $user): string
    {
        return app(AccessResolver::class)->resolve($user)['grant_tier'] ?? 'free';
    }

    public static function higherTier(string $left, string $right): string
    {
        $rank = ['free' => 0, 'premium' => 1, 'pro' => 2];

        return ($rank[$left] ?? 0) >= ($rank[$right] ?? 0) ? $left : $right;
    }

    /** Local complimentary Pro (e.g. referral reward). Not cleared by Stripe sync. */
    public static function hasComplimentaryPro(User $user): bool
    {
        $until = $user->complimentary_pro_until;
        if (! $until instanceof Carbon) {
            return false;
        }

        return $until->isFuture();
    }

    /** Admin-granted access. Stored apart from Stripe and from referral Pro. */
    public static function adminComplimentaryTier(User $user): ?string
    {
        $until = $user->admin_complimentary_until;
        if (! $until instanceof Carbon || ! $until->isFuture()) {
            return null;
        }

        $tier = strtolower((string) $user->admin_complimentary_tier);

        return in_array($tier, ['premium', 'pro'], true) ? $tier : null;
    }

    public static function userGrantsStripeAccess(User $user): bool
    {
        return self::statusGrantsAccess(
            (string) $user->subscription_status,
            $user->subscription_current_period_ends_at,
            (bool) $user->subscription_cancel_at_period_end,
            $user->subscription_cancel_at,
            $user->subscription_trial_ends_at,
            $user->subscription_grace_ends_at,
            in_array((string) $user->subscription_tier, ['premium', 'pro'], true),
        );
    }

    public static function cancellationScheduled(User $user): bool
    {
        if ((bool) $user->subscription_cancel_at_period_end) {
            return true;
        }

        $cancelAt = $user->subscription_cancel_at;

        return $cancelAt instanceof Carbon && $cancelAt->isFuture();
    }

    public static function verifiedAccessEndsAt(User $user): ?Carbon
    {
        $status = strtolower((string) $user->subscription_status);
        if ($status === 'trialing' && $user->subscription_trial_ends_at instanceof Carbon) {
            return $user->subscription_trial_ends_at;
        }
        if ($status === 'past_due') {
            return self::graceEndsAt($user->subscription_current_period_ends_at, $user->subscription_grace_ends_at);
        }
        if ($user->subscription_cancel_at instanceof Carbon) {
            return $user->subscription_cancel_at;
        }

        return $user->subscription_current_period_ends_at;
    }

    public static function statusGrantsAccess(
        string $status,
        ?Carbon $periodEnd,
        bool $cancelAtPeriodEnd,
        ?Carbon $cancelAt = null,
        ?Carbon $trialEndsAt = null,
        ?Carbon $graceEndsAt = null,
        bool $establishedPaid = false,
    ): bool {
        $status = strtolower($status);
        $scheduledEnd = self::scheduledCancellationEnd($periodEnd, $cancelAtPeriodEnd, $cancelAt);

        if (in_array($status, self::ENTITLED_STATUSES, true)) {
            if ($status === 'trialing' && $trialEndsAt instanceof Carbon && ! $trialEndsAt->isFuture()) {
                return false;
            }
            if ($scheduledEnd instanceof Carbon) {
                return $scheduledEnd->isFuture();
            }

            return $periodEnd === null || $periodEnd->isFuture();
        }

        if ($status === 'past_due') {
            $graceEnd = self::graceEndsAt($periodEnd, $graceEndsAt);

            return $graceEnd !== null && $graceEnd->isFuture();
        }

        if (in_array($status, ['canceled', 'cancelled'], true)) {
            if ($scheduledEnd instanceof Carbon) {
                return $scheduledEnd->isFuture();
            }

            return $cancelAtPeriodEnd && $periodEnd !== null && $periodEnd->isFuture();
        }

        if (in_array($status, ['unpaid', 'incomplete', 'incomplete_expired', 'paused', 'free', ''], true)) {
            return false;
        }

        // Unknown status: keep established paid access until a verified clock ends.
        // Never invent a higher tier from an unrecognised status.
        if ($establishedPaid) {
            if ($scheduledEnd instanceof Carbon) {
                return $scheduledEnd->isFuture();
            }

            return $periodEnd === null || $periodEnd->isFuture();
        }

        return false;
    }

    public static function scheduledCancellationEnd(?Carbon $periodEnd, bool $cancelAtPeriodEnd, ?Carbon $cancelAt): ?Carbon
    {
        if ($cancelAt instanceof Carbon) {
            return $cancelAt;
        }
        if ($cancelAtPeriodEnd) {
            return $periodEnd;
        }

        return null;
    }

    public static function graceEndsAt(?Carbon $periodEnd, ?Carbon $storedGraceEndsAt): ?Carbon
    {
        if ($storedGraceEndsAt instanceof Carbon) {
            return $storedGraceEndsAt;
        }
        if ($periodEnd === null) {
            return null;
        }

        $graceDays = max(0, (int) config('billing.payment_grace_days', 0));

        return $periodEnd->copy()->addDays($graceDays);
    }

    public static function isKnownStatus(string $status): bool
    {
        $status = strtolower($status);

        return in_array($status, array_merge(
            self::ENTITLED_STATUSES,
            self::ENDED_STATUSES,
            ['past_due'],
        ), true);
    }
}
