<?php

namespace App\Support\Billing;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Paid access is derived from stored Stripe state, never from the browser.
 *
 * active, trialing — access while the period has not ended (a missing period end
 * still counts, so older rows are not cut off).
 * past_due — access until the current period end, plus billing.payment_grace_days.
 * canceled with cancel_at_period_end — access until that period end.
 * unpaid, incomplete, incomplete_expired, paused, and a finished cancellation — Free.
 */
final class SubscriptionAccess
{
    public const ENTITLED_STATUSES = ['active', 'trialing', 'lifetime'];

    public static function grantsPaidAccess(User $user): bool
    {
        if (self::complimentaryTier($user) !== null) {
            return true;
        }

        return self::statusGrantsAccess(
            (string) $user->subscription_status,
            $user->subscription_current_period_ends_at,
            (bool) $user->subscription_cancel_at_period_end,
        );
    }

    /**
     * Paid Stripe tier only. Complimentary access is applied separately so an
     * admin grant cannot be mistaken for a paid subscription.
     */
    public static function stripeTier(User $user): string
    {
        if (! self::statusGrantsAccess(
            (string) $user->subscription_status,
            $user->subscription_current_period_ends_at,
            (bool) $user->subscription_cancel_at_period_end,
        )) {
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
        return self::higherTier(self::stripeTier($user), self::complimentaryTier($user) ?? 'free');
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

    public static function statusGrantsAccess(string $status, ?Carbon $periodEnd, bool $cancelAtPeriodEnd): bool
    {
        $status = strtolower($status);

        if (in_array($status, self::ENTITLED_STATUSES, true)) {
            return $periodEnd === null || $periodEnd->isFuture();
        }

        if ($status === 'past_due') {
            if ($periodEnd === null) {
                return false;
            }

            $graceDays = max(0, (int) config('billing.payment_grace_days', 0));

            return $periodEnd->copy()->addDays($graceDays)->isFuture();
        }

        if (in_array($status, ['canceled', 'cancelled'], true) && $cancelAtPeriodEnd) {
            return $periodEnd !== null && $periodEnd->isFuture();
        }

        return false;
    }
}
