<?php

namespace App\Support\Analytics;

use App\Support\TeacherBeta;

/**
 * Coarse deployment label for first-party analytics and PostHog.
 *
 * Laravel Cloud uses APP_ENV=production on beta.mutqin.ai, so host-based
 * teacher beta must not be stored as production.
 */
final class AnalyticsEnvironment
{
    public const TEACHER_BETA = 'teacher_beta';

    public const PRODUCTION = 'production';

    public const LOCAL = 'local';

    public const TESTING = 'testing';

    public const OTHER = 'other';

    public static function isTeacherBeta(): bool
    {
        if (TeacherBeta::provisioningEnabled()) {
            return true;
        }

        try {
            return TeacherBeta::enforced();
        } catch (\Throwable) {
            return false;
        }
    }

    public static function label(): string
    {
        if (self::isTeacherBeta()) {
            return self::TEACHER_BETA;
        }

        if (app()->environment('production')) {
            return self::PRODUCTION;
        }

        if (app()->environment('testing')) {
            return self::TESTING;
        }

        if (app()->environment('local')) {
            return self::LOCAL;
        }

        return self::OTHER;
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    public static function stamp(?array $payload): ?array
    {
        if (! self::isTeacherBeta()) {
            return $payload;
        }

        $stamped = is_array($payload) ? $payload : [];
        $stamped['environment'] = self::TEACHER_BETA;
        $host = TeacherBeta::host();
        if ($host !== '') {
            $stamped['app_host'] = $host;
        }

        return $stamped;
    }
}
