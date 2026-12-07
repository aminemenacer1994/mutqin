<?php

namespace App\Services\Billing;

use App\Enums\AccountRole;
use App\Models\User;
use App\Support\Billing\EntitlementCache;
use App\Support\Billing\SubscriptionAccess;
use Illuminate\Support\Carbon;

/**
 * Subscription status from the stored billing row. Stripe writes stay in
 * StripeSubscriptionSync. This service does not grant the super-admin override.
 */
class SubscriptionService
{
    public function __construct(private readonly EntitlementCache $cache) {}

    public function status(User $user): string
    {
        $status = strtolower(trim((string) ($user->subscription_status ?: 'free')));

        return $status !== '' ? $status : 'free';
    }

    public function grantsPaidAccess(User $user): bool
    {
        return SubscriptionAccess::grantsPaidAccess($user);
    }

    public function billingTier(User $user): string
    {
        return $user->billingSubscriptionTier();
    }

    public function onTrial(User $user): bool
    {
        if ($this->status($user) !== 'trialing') {
            return false;
        }

        $trialEnd = $user->subscription_trial_ends_at;
        if ($trialEnd instanceof Carbon && ! $trialEnd->isFuture()) {
            return false;
        }

        return $this->grantsPaidAccess($user);
    }

    public function expired(User $user): bool
    {
        if ($this->status($user) === 'lifetime') {
            return false;
        }

        if ($this->grantsPaidAccess($user)) {
            return false;
        }

        return in_array($this->status($user), [
            'active',
            'trialing',
            'past_due',
            'canceled',
            'cancelled',
            'unpaid',
            'incomplete_expired',
            'paused',
        ], true);
    }

    public function resolveAudience(User $user, ?string $requested = null): string
    {
        $requested = strtolower(trim((string) $requested));
        if (in_array($requested, ['individual', 'teacher', 'institution'], true)) {
            return $requested;
        }

        $role = $user->account_role;
        $value = $role instanceof AccountRole ? $role->value : strtolower((string) $role);

        if ($value === AccountRole::Teacher->value) {
            return 'teacher';
        }

        return 'individual';
    }

    public function invalidate(User $user): int
    {
        return $this->cache->invalidate($user);
    }
}
