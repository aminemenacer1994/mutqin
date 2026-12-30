<?php

namespace App\Support\Billing;

use App\Models\User;

/**
 * Server-side Premium Plus trial eligibility. The once-per-account marker is
 * written when Stripe confirms a trial subscription, not when Checkout starts.
 * Refresh, role changes, repeat checkout, and plan changes never clear it.
 */
final class TrialEligibility
{
    public static function eligible(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return false;
        }

        if ($user->premium_plus_trial_used_at !== null || $user->subscription_trial_started_at !== null) {
            return false;
        }

        if ($user->subscription_trial_ends_at !== null) {
            return false;
        }

        if (filled($user->stripe_subscription_id)) {
            return false;
        }

        return true;
    }

    public static function consume(User $user): void
    {
        if ($user->premium_plus_trial_used_at !== null) {
            return;
        }

        $user->forceFill(['premium_plus_trial_used_at' => now()])->save();
    }
}
