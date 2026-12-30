<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Support\Billing\SubscriptionAccess;
use App\Support\MutqinLog;
use App\Support\TeacherBeta;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Self-serve refund of the latest paid subscription invoice inside the
 * configured window. Lifetime refunds stay unresolved and are not offered.
 */
final class BillingRefundService
{
    public function __construct(
        private readonly StripeApi $stripe,
        private readonly BillingProjector $projector,
    ) {}

    /**
     * @return array{
     *     eligible: bool,
     *     reason: string|null,
     *     invoice_id: string|null,
     *     amount_label: string|null,
     *     paid_at: string|null,
     *     window_days: int,
     *     plan_label: string|null
     * }
     */
    public function preview(User $user): array
    {
        $windowDays = $this->windowDays();
        $empty = [
            'eligible' => false,
            'reason' => null,
            'invoice_id' => null,
            'amount_label' => null,
            'paid_at' => null,
            'window_days' => $windowDays,
            'plan_label' => null,
        ];

        if (TeacherBeta::blocksBillingFor($user) || $user->isSuperAdmin()) {
            return array_merge($empty, ['reason' => 'unavailable']);
        }

        if (! $user->hasVerifiedEmail() || ! $user->hasBillableStripeCustomer()) {
            return array_merge($empty, ['reason' => 'no_payment']);
        }

        if ($this->isLifetime($user)) {
            return array_merge($empty, ['reason' => 'lifetime']);
        }

        if (! config('services.stripe.secret_key')) {
            return array_merge($empty, ['reason' => 'unavailable']);
        }

        $invoice = $this->latestPaidInvoice($user);
        if ($invoice === null) {
            return array_merge($empty, ['reason' => 'no_payment']);
        }

        $amountPaid = (int) ($invoice['amount_paid'] ?? 0);
        $paidAt = $this->paidAt($invoice);
        $invoiceId = (string) ($invoice['id'] ?? '');

        if ($amountPaid <= 0 || $invoiceId === '') {
            return array_merge($empty, ['reason' => 'no_payment']);
        }

        if ($this->invoiceRefunded($invoice)) {
            return array_merge($empty, [
                'reason' => 'already_refunded',
                'invoice_id' => $invoiceId,
                'amount_label' => $this->amountLabel($invoice),
                'paid_at' => $paidAt?->timezone(config('app.timezone'))->format('j M Y'),
            ]);
        }

        if ($paidAt === null || $paidAt->lt(now()->subDays($windowDays))) {
            return array_merge($empty, [
                'reason' => 'window_closed',
                'invoice_id' => $invoiceId,
                'amount_label' => $this->amountLabel($invoice),
                'paid_at' => $paidAt?->timezone(config('app.timezone'))->format('j M Y'),
            ]);
        }

        if (! SubscriptionAccess::grantsPaidAccess($user) && strtolower((string) $user->subscription_status) !== 'canceled') {
            return array_merge($empty, ['reason' => 'no_payment']);
        }

        return [
            'eligible' => true,
            'reason' => null,
            'invoice_id' => $invoiceId,
            'amount_label' => $this->amountLabel($invoice),
            'paid_at' => $paidAt->timezone(config('app.timezone'))->format('j M Y'),
            'window_days' => $windowDays,
            'plan_label' => $this->planLabel($user),
        ];
    }

    /**
     * @return array{amount_label: string, invoice_id: string}
     */
    public function refund(User $user): array
    {
        $preview = $this->preview($user);
        if (! $preview['eligible'] || ! is_string($preview['invoice_id'])) {
            abort(422, __('billing.refund_unavailable'));
        }

        $invoice = $this->stripe->get('invoices/'.$preview['invoice_id']);
        if (($invoice['customer'] ?? null) !== $user->stripe_customer_id) {
            abort(403);
        }

        $refundPayload = ['reason' => 'requested_by_customer'];
        [$paymentIntent, $charge] = $this->invoicePaymentIds($invoice);
        if ($paymentIntent !== null) {
            $refundPayload['payment_intent'] = $paymentIntent;
        } elseif ($charge !== null) {
            $refundPayload['charge'] = $charge;
        } else {
            abort(422, __('billing.refund_unavailable'));
        }

        $this->stripe->post('refunds', $refundPayload, [
            'Idempotency-Key' => 'refund-'.$user->id.'-'.$preview['invoice_id'],
        ]);

        $subscriptionId = $this->invoiceSubscriptionId($invoice) ?: (string) $user->stripe_subscription_id;
        if ($subscriptionId !== '') {
            try {
                $this->stripe->delete('subscriptions/'.$subscriptionId);
            } catch (HttpException $e) {
                MutqinLog::warning('billing.refund.cancel_failed', [
                    'user_id' => $user->id,
                    'subscription_id' => $subscriptionId,
                    'status' => $e->getStatusCode(),
                ]);
            }
        }

        $this->revokePaidAccess($user->fresh() ?? $user);

        MutqinLog::info('billing.refund.completed', [
            'user_id' => $user->id,
            'invoice_id' => $preview['invoice_id'],
        ]);

        return [
            'amount_label' => (string) $preview['amount_label'],
            'invoice_id' => $preview['invoice_id'],
        ];
    }

    public function revokePaidAccess(User $user): void
    {
        if ($this->isLifetime($user)) {
            return;
        }

        $user->forceFill([
            'subscription_status' => 'canceled',
            'subscription_tier' => 'free',
            'subscription_plan' => 'free',
            'subscription_cancel_at_period_end' => false,
            'subscription_cancel_at' => now(),
            'subscription_current_period_ends_at' => now(),
            'subscription_trial_ends_at' => null,
            'subscription_grace_ends_at' => null,
            'subscription_payment_action_required' => false,
        ])->save();

        $this->projector->project($user->fresh() ?? $user);
    }

    public function windowDays(): int
    {
        return max(0, (int) config('billing.refund_window_days', 14));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function latestPaidInvoice(User $user): ?array
    {
        try {
            $payload = $this->stripe->get('invoices', [
                'customer' => $user->stripe_customer_id,
                'status' => 'paid',
                'limit' => 6,
            ]);
        } catch (\Throwable $e) {
            MutqinLog::warning('billing.refund.preview_failed', [
                'user_id' => $user->id,
                'message' => $e->getMessage(),
            ]);

            return null;
        }

        foreach ($payload['data'] ?? [] as $invoice) {
            if (! is_array($invoice)) {
                continue;
            }
            if ((int) ($invoice['amount_paid'] ?? 0) <= 0) {
                continue;
            }
            if (($invoice['metadata']['type'] ?? '') === 'donation') {
                continue;
            }

            return $invoice;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function invoiceRefunded(array $invoice): bool
    {
        [$paymentIntent, $chargeId] = $this->invoicePaymentIds($invoice);
        if ($chargeId === null) {
            if ($paymentIntent !== null) {
                try {
                    $intent = $this->stripe->get('payment_intents/'.$paymentIntent);
                    $chargeId = $this->id($intent['latest_charge'] ?? null);
                } catch (\Throwable) {
                    return false;
                }
            }
        }
        if ($chargeId === null) {
            return false;
        }

        try {
            $charge = $this->stripe->get('charges/'.$chargeId);
        } catch (\Throwable) {
            return false;
        }

        return ($charge['refunded'] ?? false) === true
            || (int) ($charge['amount_refunded'] ?? 0) >= (int) ($charge['amount'] ?? 0);
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function paidAt(array $invoice): ?Carbon
    {
        $stamp = $invoice['status_transitions']['paid_at'] ?? $invoice['created'] ?? null;
        if (! is_numeric($stamp)) {
            return null;
        }

        return Carbon::createFromTimestamp((int) $stamp);
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function amountLabel(array $invoice): string
    {
        $minor = (int) ($invoice['amount_paid'] ?? 0);
        $currency = strtolower((string) ($invoice['currency'] ?? config('billing.currency', 'gbp')));
        $symbol = $currency === 'gbp'
            ? (string) config('billing.currency_symbol', '£')
            : strtoupper($currency).' ';

        return $symbol.number_format($minor / 100, 2, '.', '');
    }

    private function planLabel(User $user): string
    {
        $tier = strtolower((string) $user->subscription_tier);

        return $tier === 'pro' || $tier === 'premium_plus'
            ? __('billing.premium_plus')
            : __('billing.premium');
    }

    private function isLifetime(User $user): bool
    {
        return strtolower((string) $user->subscription_status) === 'lifetime'
            || str_contains(strtolower((string) $user->subscription_plan), 'lifetime');
    }

    /**
     * Later Stripe invoice payloads omit top-level payment_intent/charge.
     * The paid Invoice Payment then carries those IDs.
     *
     * @param  array<string, mixed>  $invoice
     * @return array{0: string|null, 1: string|null}
     */
    private function invoicePaymentIds(array $invoice): array
    {
        $paymentIntent = $this->id($invoice['payment_intent'] ?? null);
        $charge = $this->id($invoice['charge'] ?? null);
        if ($paymentIntent !== null || $charge !== null) {
            return [$paymentIntent, $charge];
        }

        $invoiceId = (string) ($invoice['id'] ?? '');
        if ($invoiceId === '') {
            return [null, null];
        }

        try {
            $payload = $this->stripe->get('invoice_payments', [
                'invoice' => $invoiceId,
                'status' => 'paid',
                'limit' => 5,
            ]);
        } catch (\Throwable) {
            return [null, null];
        }

        foreach ($payload['data'] ?? [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $payment = is_array($row['payment'] ?? null) ? $row['payment'] : [];
            $paymentIntent = $this->id($payment['payment_intent'] ?? null);
            $charge = $this->id($payment['charge'] ?? null);
            if ($paymentIntent !== null || $charge !== null) {
                return [$paymentIntent, $charge];
            }
        }

        return [null, null];
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function invoiceSubscriptionId(array $invoice): string
    {
        $direct = $this->id($invoice['subscription'] ?? null);
        if ($direct !== null) {
            return $direct;
        }

        return $this->id($invoice['parent']['subscription_details']['subscription'] ?? null) ?? '';
    }

    private function id(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id'] ?? null;
        }

        $id = trim((string) $value);

        return $id !== '' ? $id : null;
    }
}
