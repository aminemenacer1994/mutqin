<?php

namespace App\Support;

/**
 * Google OAuth credential resolution (mirrors runtime env on Laravel Cloud).
 */
final class GoogleOAuthConfig
{
    public static function isConfigured(): bool
    {
        return self::configurationError() === null;
    }

    public static function configurationError(): ?string
    {
        $clientId = self::clientId();
        $clientSecret = self::clientSecret();

        if ($clientId === '' || $clientSecret === '') {
            return 'Google sign-in is not configured on this server. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET, then redeploy.';
        }

        if (! str_ends_with($clientId, '.apps.googleusercontent.com')) {
            return 'GOOGLE_CLIENT_ID looks invalid. Paste the full Client ID from Google Cloud Console (ends with .apps.googleusercontent.com).';
        }

        return null;
    }

    public static function clientId(): string
    {
        if (app()->environment('testing')) {
            return trim((string) config('services.google.client_id', ''));
        }

        return self::runtimeEnv('GOOGLE_CLIENT_ID')
            ?: trim((string) config('services.google.client_id', ''));
    }

    public static function clientSecret(): string
    {
        if (app()->environment('testing')) {
            return trim((string) config('services.google.client_secret', ''));
        }

        return self::runtimeEnv('GOOGLE_CLIENT_SECRET')
            ?: trim((string) config('services.google.client_secret', ''));
    }

    private static function runtimeEnv(string $key): string
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || $value === null) {
            return '';
        }

        return trim((string) $value);
    }
}