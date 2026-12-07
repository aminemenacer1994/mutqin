<?php

namespace App\Policies;

use App\Models\User;
use App\Services\Billing\EntitlementService;

/**
 * Feature permission. Unrecognised features are denied.
 */
class FeatureEntitlementPolicy
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    public function use(User $user, string $feature): bool
    {
        return $this->entitlements->can($user, $feature);
    }
}
