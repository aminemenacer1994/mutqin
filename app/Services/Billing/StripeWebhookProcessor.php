<?php

namespace App\Services\Billing;

use App\Models\BillingRecord;
use App\Models\User;
use App\Support\MutqinLog;
use Illuminate\Support\Facades\DB;

/**
 * Applies a verified Stripe event. Subscription snapshots are replaced with a
 * live retrieve whenever a secret key is configured.
 */
final class StripeWebhookProcessor
{
    private bool $retrievedAuthoritative = false;

    public function __construct(
        private readonly StripeApi $stripe,
        private readonly StripeSubscriptionSync $sync,
        private readonly BillingRefundService $refunds,
    ) {}

    /**
     * @param  array<string, mixed>  $event
     */
    public function handle(array $event): void
    {
        $object = is_array($event['data']['object'] ?? null) ? $event['data']['object'] : [];
        $eventType = (string) ($event['type'] ?? 'unknown');
        $eventCreated = isset($event['created']) ? (int) $event['created'] : null;
        $donation = ($object['metadata']['type'] ?? '') === 'donation';

        if ($donation) {
            return;
        }

        if (in_array($eventType, ['charge.refunded', 'charge.refund.updated'], true)) {
            $this->recordRefundForReconciliation($object);

            return;
        }

        if ($eventType === 'checkout.session.async_payment_failed') {
            MutqinLog::info('billing.webhook.async_payment_failed', [
                'session_id' => $object['id'] ?? null,
            ]);

            return;
        }

        $lifetimeSession = null;
        $subscriptionPayload = null;
        $authoritative = false;

        $checkoutEvents = [
            'checkout.session.completed',
            'checkout.session.async_payment_succeeded',
        ];

        if (in_array($eventType, $checkoutEvents, true)) {
            $session = $this->currentCheckoutSession($object);
            if ($this->sync->isLifetimeCheckout($session)) {
                if ($this->checkoutPaid($session)) {
                    $lifetimeSession = $session;
                }
            } elseif ($this->checkoutPaid($session)) {
                $subscriptionId = (string) ($session['subscription'] ?? '');
                if ($subscriptionId !== '') {
                    $subscriptionPayload = $this->currentSubscription(['id' => $subscriptionId]);
                    $authoritative = $this->retrievedAuthoritative;
                }
            }
        } elseif (in_array($eventType, [
            'customer.subscription.created',
            'customer.subscription.updated',
            'customer.subscription.deleted',
            'customer.subscription.paused',
            'customer.subscription.resumed',
            'customer.subscription.trial_will_end',
        ], true)) {
            $subscriptionPayload = $this->currentSubscription($object);
            $authoritative = $this->retrievedAuthoritative;
        } elseif (in_array($eventType, [
            'invoice.paid',
            'invoice.payment_failed',
            'invoice.payment_action_required',
        ], true)) {
            $subscriptionId = $this->invoiceSubscriptionId($object);
            if ($subscriptionId !== '') {
                $subscriptionPayload = $this->currentSubscription(['id' => $subscriptionId]);
                $authoritative = $this->retrievedAuthoritative;
                if ($eventType === 'invoice.payment_action_required' && is_array($subscriptionPayload)) {
                    $subscriptionPayload['payment_action_required'] = true;
                }
            }
        }

        $user = is_array($lifetimeSession)
            ? $this->resolveUserForCheckoutSession($lifetimeSession)
            : (is_array($subscriptionPayload)
                ? $this->resolveUserForSubscription($subscriptionPayload)
                : null);

        DB::transaction(function () use ($user, $lifetimeSession, $subscriptionPayload, $eventCreated, $authoritative): void {
            if ($user && is_array($lifetimeSession)) {
                $this->sync->applyLifetime($user, $lifetimeSession, $eventCreated);
            } elseif ($user && is_array($subscriptionPayload)) {
                $this->sync->apply($user, $subscriptionPayload, $eventCreated, $authoritative);
            }
        });
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    public function currentSubscription(array $object): array
    {
        $this->retrievedAuthoritative = false;
        $id = (string) ($object['id'] ?? '');
        if ($id === '' || ! $this->canRetrieve()) {
            return $object;
        }

        try {
            $fresh = $this->stripe->get('subscriptions/'.$id);
            if (($fresh['id'] ?? null) === $id) {
                $this->retrievedAuthoritative = true;

                return $fresh;
            }
        } catch (\Throwable $e) {
            if (! app()->environment('testing')) {
                throw $e;
            }
        }

        return $object;
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    private function currentCheckoutSession(array $object): array
    {
        $id = (string) ($object['id'] ?? '');
        if ($id === '' || ! $this->canRetrieve()) {
            return $object;
        }

        try {
            $fresh = $this->stripe->get('checkout/sessions/'.$id);
            if (($fresh['id'] ?? null) === $id) {
                return $fresh;
            }
        } catch (\Throwable $e) {
            if (! app()->environment('testing')) {
                throw $e;
            }
        }

        return $object;
    }

    /**
     * Invoice payloads keep the subscription ID on `subscription` or, on later
     * API versions, `parent.subscription_details.subscription`.
     *
     * @param  array<string, mixed>  $invoice
     */
    public function invoiceSubscriptionId(array $invoice): string
    {
        $direct = $invoice['subscription'] ?? null;
        if (is_array($direct)) {
            $direct = $direct['id'] ?? null;
        }
        if (is_string($direct) && $direct !== '') {
            return $direct;
        }

        $nested = $invoice['parent']['subscription_details']['subscription'] ?? null;
        if (is_array($nested)) {
            $nested = $nested['id'] ?? null;
        }

        return is_string($nested) ? $nested : '';
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function checkoutPaid(array $session): bool
    {
        $status = (string) ($session['status'] ?? 'complete');

        return $status === 'complete'
            && in_array((string) ($session['payment_status'] ?? ''), ['paid', 'no_payment_required'], true);
    }

    private function canRetrieve(): bool
    {
        return filled(config('services.stripe.secret_key'));
    }

    /**
     * Lifetime refund handling stays unresolved. Record the event and keep the
     * stored grant until an approved refund policy exists.
     *
     * @param  array<string, mixed>  $charge
     */
    private function recordRefundForReconciliation(array $charge): void
    {
        $customerId = $charge['customer'] ?? null;
        if (is_array($customerId)) {
            $customerId = $customerId['id'] ?? null;
        }

        $user = is_string($customerId) && $customerId !== ''
            ? User::query()->where('stripe_customer_id', $customerId)->first()
            : null;

        MutqinLog::info('billing.webhook.refund_recorded', [
            'charge_id' => $charge['id'] ?? null,
            'user_id' => $user?->id,
            'policy' => $user && strtolower((string) $user->subscription_status) === 'lifetime'
                ? 'unresolved_lifetime_refund'
                : 'subscription_refund',
        ]);

        if ($user && strtolower((string) $user->subscription_status) === 'lifetime') {
            BillingRecord::query()
                ->where('owner_user_id', $user->id)
                ->where('scope', 'personal')
                ->update(['sync_state' => 'needs_reconcile']);

            return;
        }

        $fullyRefunded = ($charge['refunded'] ?? false) === true
            || ((int) ($charge['amount'] ?? 0) > 0 && (int) ($charge['amount_refunded'] ?? 0) >= (int) ($charge['amount'] ?? 0));

        if ($user && $fullyRefunded) {
            $this->refunds->revokePaidAccess($user);
        }
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function resolveUserForCheckoutSession(array $session): ?User
    {
        $userId = $session['metadata']['user_id'] ?? $session['client_reference_id'] ?? null;
        $user = $userId ? User::find($userId) : null;
        if ($user) {
            return $user;
        }

        return $this->resolveUserForSubscription($session);
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function resolveUserForSubscription(array $subscription): ?User
    {
        $userId = $subscription['metadata']['user_id'] ?? null;
        $customerId = $subscription['customer'] ?? null;
        if (is_array($customerId)) {
            $customerId = $customerId['id'] ?? null;
        }
        $user = $userId ? User::find($userId) : null;
        $user ??= $customerId ? User::where('stripe_customer_id', $customerId)->first() : null;

        if (! $user && is_string($customerId) && $customerId !== '') {
            $user = $this->resolveUserByStripeCustomerId($customerId);
        }

        return $user;
    }

    private function resolveUserByStripeCustomerId(string $customerId): ?User
    {
        $user = User::where('stripe_customer_id', $customerId)->first();
        if ($user) {
            return $user;
        }

        if (! $this->canRetrieve()) {
            return null;
        }

        try {
            $customer = $this->stripe->get('customers/'.$customerId);
        } catch (\Throwable) {
            return null;
        }

        $email = strtolower(trim((string) ($customer['email'] ?? '')));
        if ($email === '') {
            return null;
        }

        return User::whereRaw('LOWER(email) = ?', [$email])->first();
    }
}
