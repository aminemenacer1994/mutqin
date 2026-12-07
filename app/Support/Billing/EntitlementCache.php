<?php

namespace App\Support\Billing;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * Version token for entitlement snapshots. Subscription writes bump the
 * version so the next read cannot reuse a snapshot from before the change.
 */
final class EntitlementCache
{
    public function version(User $user): int
    {
        return max(1, (int) Cache::get($this->key($user), 1));
    }

    public function invalidate(User $user): int
    {
        $next = $this->version($user) + 1;
        Cache::forever($this->key($user), $next);

        return $next;
    }

    private function key(User $user): string
    {
        return 'entitlements:version:'.$user->id;
    }
}
