<?php

namespace App\Support;

use App\Models\User;
use App\Services\Billing\EntitlementService;

/**
 * Advanced analytics follows the subscription catalog (Premium and above).
 * Super admins are granted inside EntitlementService before the plan is read.
 */
final class AdvancedAnalyticsAccess
{
    public const ALLOWED_EMAIL = 'menacer72@gmail.com';

    public static function visible(?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        return app(EntitlementService::class)->can($user, 'analytics.advanced');
    }
}
