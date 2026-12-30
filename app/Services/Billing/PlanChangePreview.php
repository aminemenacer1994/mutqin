<?php

namespace App\Services\Billing;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Preview upgrade/downgrade amount, effective date, and proration before confirmation.
 * Follows the existing policy: upgrades invoice immediately; downgrades wait until period end.
 */
final class PlanChangePreview
{
    public function __construct(
        private readonly StripeApi $stripe,
        private readonly SubscriptionPlanChange $changes,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function preview(User $user, string $targetPlanKey): array
    {
        $subscriptionId = (string) $user->stripe_subscription_id;
        $target = config("billing.plans.$targetPlanKey");
        $priceId = is_array($target) ? (string) ($target['price_id'] ?? '') : '';

        abort_if($subscriptionId === '' || $priceId === '' || ! is_array($target), 422, 'Plan change is not available.');

        $subscription = $this->stripe->get('subscriptions/'.$subscriptionId);
        $direction = $this->changes->directionFor((string) $user->subscription_plan, $targetPlanKey);
        $periodEnd = $this->periodEnd($subscription);
        $currency = strtolower((string) ($target['expected_currency'] ?? config('billing.currency', 'gbp')));
        $currentInterval = (string) (config('billing.plans.'.$user->subscription_plan.'.interval') ?? 'month');
        $targetInterval = (string) ($target['interval'] ?? 'month');
        $cadenceChange = $this->sameTier((string) $user->subscription_plan, $targetPlanKey) && $currentInterval !== $targetInterval;

        if ($direction === 'downgrade') {
            return [
                'ok' => true,
                'direction' => $cadenceChange ? 'cadence' : 'downgrade',
                'current_plan' => (string) $user->subscription_plan,
                'target_plan' => $targetPlanKey,
                'interval' => $targetInterval,
                'amount_due_pence' => 0,
                'amount_due' => $this->formatAmount(0, $currency),
                'later_charge' => $this->formatAmount((int) ($target['audited_unit_amount'] ?? 0), $currency),
                'currency' => $currency,
                'proration' => 'none',
                'effective' => 'period_end',
                'effective_at' => $periodEnd?->toIso8601String(),
                'keeps_access_until' => $periodEnd?->toIso8601String(),
                'payment_method_required' => true,
                'data_retained' => true,
                'restriction_note' => __('billing.downgrade_restriction_note'),
            ];
        }

        $itemId = (string) ($subscription['items']['data'][0]['id'] ?? '');
        abort_if($itemId === '', 502, 'Stripe subscription has no item.');

        $invoice = $this->previewUpgradeInvoice($subscriptionId, $itemId, $priceId);
        $amount = (int) ($invoice['amount_due'] ?? $invoice['total'] ?? 0);

        return [
            'ok' => true,
            'direction' => $cadenceChange ? 'cadence' : 'upgrade',
            'current_plan' => (string) $user->subscription_plan,
            'target_plan' => $targetPlanKey,
            'interval' => $targetInterval,
            'amount_due_pence' => $amount,
            'amount_due' => $this->formatAmount($amount, strtolower((string) ($invoice['currency'] ?? $currency))),
            'later_charge' => $this->formatAmount((int) ($target['audited_unit_amount'] ?? 0), $currency),
            'currency' => strtolower((string) ($invoice['currency'] ?? $currency)),
            'proration' => 'always_invoice',
            'effective' => 'immediate_after_payment',
            'effective_at' => now()->toIso8601String(),
            'keeps_access_until' => null,
            'payment_method_required' => true,
            'data_retained' => true,
            'restriction_note' => null,
        ];
    }

    private function sameTier(string $currentKey, string $targetKey): bool
    {
        $current = (string) (config("billing.plans.$currentKey.tier") ?? '');
        $target = (string) (config("billing.plans.$targetKey.tier") ?? '');

        return $current !== '' && $current === $target;
    }

    /**
     * @return array<string, mixed>
     */
    private function previewUpgradeInvoice(string $subscriptionId, string $itemId, string $priceId): array
    {
        try {
            return $this->stripe->post('invoices/create_preview', [
                'subscription' => $subscriptionId,
                'subscription_details[items][0][id]' => $itemId,
                'subscription_details[items][0][price]' => $priceId,
                'subscription_details[proration_behavior]' => 'always_invoice',
            ]);
        } catch (\Throwable) {
            return $this->stripe->get('invoices/upcoming', [
                'subscription' => $subscriptionId,
                'subscription_items[0][id]' => $itemId,
                'subscription_items[0][price]' => $priceId,
                'subscription_proration_behavior' => 'always_invoice',
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function periodEnd(array $subscription): ?Carbon
    {
        $direct = $subscription['current_period_end'] ?? null;
        if ($direct) {
            return Carbon::createFromTimestamp((int) $direct);
        }

        $itemEnd = $subscription['items']['data'][0]['current_period_end'] ?? null;

        return $itemEnd ? Carbon::createFromTimestamp((int) $itemEnd) : $this->cancelAt($subscription);
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function cancelAt(array $subscription): ?Carbon
    {
        $cancelAt = $subscription['cancel_at'] ?? null;

        return $cancelAt ? Carbon::createFromTimestamp((int) $cancelAt) : null;
    }

    private function formatAmount(int $pence, string $currency): string
    {
        $symbol = strtolower($currency) === 'gbp' ? (string) config('billing.currency_symbol', '£') : strtoupper($currency).' ';

        return $symbol.number_format($pence / 100, 2, '.', '');
    }
}
