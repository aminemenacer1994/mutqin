<?php

namespace App\Support\Billing;

/**
 * Resolves which Stripe keys/mode this process uses. Sandbox checkout is local
 * QA only and must never change live webhook verification in production.
 */
final class BillingStripeEnvironment
{
    public static function sandboxCheckoutRequested(): bool
    {
        return filter_var(env('BILLING_SANDBOX_CHECKOUT', false), FILTER_VALIDATE_BOOL);
    }

    /**
     * True when isolated sandbox checkout is fully configured (never on production).
     */
    public static function sandboxCheckoutActive(): bool
    {
        if (! self::sandboxCheckoutRequested()) {
            return false;
        }

        if (self::isProduction()) {
            return false;
        }

        $sandbox = trim((string) env('STRIPE_SANDBOX_SECRET_KEY', ''));

        return $sandbox !== '' && str_starts_with($sandbox, 'sk_test_');
    }

    /**
     * BILLING_SANDBOX_CHECKOUT=true without a test secret, or enabled in production.
     */
    public static function sandboxCheckoutMisconfigured(): bool
    {
        if (! self::sandboxCheckoutRequested()) {
            return false;
        }

        if (self::isProduction()) {
            return true;
        }

        return trim((string) env('STRIPE_SANDBOX_SECRET_KEY', '')) === '';
    }

    public static function resolveSecretKey(): string
    {
        if (self::sandboxCheckoutActive()) {
            return trim((string) env('STRIPE_SANDBOX_SECRET_KEY', ''));
        }

        return trim((string) env('STRIPE_SECRET_KEY', ''));
    }

    public static function resolvePublishableKey(): string
    {
        if (self::sandboxCheckoutActive()) {
            $sandbox = trim((string) env('STRIPE_SANDBOX_PUBLISHABLE_KEY', ''));

            return $sandbox !== '' ? $sandbox : trim((string) env('STRIPE_PUBLISHABLE_KEY', ''));
        }

        return trim((string) env('STRIPE_PUBLISHABLE_KEY', ''));
    }

    public static function resolveWebhookSecret(): string
    {
        if (self::sandboxCheckoutActive()) {
            $sandbox = trim((string) env('STRIPE_SANDBOX_WEBHOOK_SECRET', ''));

            return $sandbox !== '' ? $sandbox : trim((string) env('STRIPE_WEBHOOK_SECRET', ''));
        }

        return trim((string) env('STRIPE_WEBHOOK_SECRET', ''));
    }

    public static function livemode(): bool
    {
        return str_starts_with(self::resolveSecretKey(), 'sk_live_');
    }

    /**
     * Live Stripe webhooks must match STRIPE_SECRET_KEY live/test mode, not a
     * stray BILLING_SANDBOX_CHECKOUT flag without sandbox credentials.
     */
    public static function webhookExpectsLivemode(): bool
    {
        if (self::sandboxCheckoutActive()) {
            return false;
        }

        return str_starts_with(trim((string) env('STRIPE_SECRET_KEY', '')), 'sk_live_');
    }

    private static function isProduction(): bool
    {
        return strtolower(trim((string) env('APP_ENV', 'production'))) === 'production';
    }
}