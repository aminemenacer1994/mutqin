<?php

namespace App\Support\Analytics;

use App\Models\User;
use App\Support\AdminEmails;
use App\Support\AdvancedAnalyticsAccess;

/**
 * Full analytics retention for the named beta operator, only on beta.mutqin.ai.
 */
final class BetaOperatorAnalytics
{
    public static function retainsFullHistory(?User $user): bool
    {
        if (! $user instanceof User) {
            return false;
        }

        if (! AnalyticsEnvironment::isTeacherBeta()) {
            return false;
        }

        return AdminEmails::normalize((string) $user->email) === AdvancedAnalyticsAccess::ALLOWED_EMAIL;
    }
}
