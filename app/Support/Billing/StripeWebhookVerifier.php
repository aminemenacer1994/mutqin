<?php

namespace App\Support\Billing;

use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Raw-body webhook verification via the official Stripe SDK.
 */
final class StripeWebhookVerifier
{
    /**
     * @return array<string, mixed>
     */
    public function parse(string $payload, string $signature, ?string $secret): array
    {
        $secret = is_string($secret) ? trim($secret) : '';

        if ($secret === '') {
            if (! app()->environment('testing')) {
                abort(503, 'Webhook secret not configured');
            }

            $event = json_decode($payload, true);
            if (! is_array($event)) {
                abort(400, 'Invalid payload');
            }

            return $event;
        }

        try {
            $constructed = Webhook::constructEvent($payload, $signature, $secret, 300);
        } catch (UnexpectedValueException|SignatureVerificationException) {
            abort(400, 'Invalid signature');
        }

        $event = json_decode(json_encode($constructed), true);
        if (! is_array($event)) {
            abort(400, 'Invalid payload');
        }

        return $event;
    }

    /**
     * @param  array<string, mixed>  $event
     */
    public function assertAccountAndMode(array $event): void
    {
        if (array_key_exists('livemode', $event)) {
            $expectedLive = (bool) config(
                'services.stripe.webhook_expects_livemode',
                BillingStripeEnvironment::webhookExpectsLivemode()
            );
            if ((bool) $event['livemode'] !== $expectedLive) {
                abort(400, 'Wrong Stripe mode');
            }
        }

        $expectedAccount = trim((string) config('services.stripe.account_id', ''));
        $eventAccount = trim((string) ($event['account'] ?? ''));
        if ($expectedAccount !== '' && $eventAccount !== '' && $eventAccount !== $expectedAccount) {
            abort(400, 'Wrong Stripe account');
        }
    }
}
