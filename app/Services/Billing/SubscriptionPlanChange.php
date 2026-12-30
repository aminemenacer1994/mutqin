<?php

namespace App\Services\Billing;

use App\Models\User;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Changes an existing Stripe subscription.
 * Upgrades bill immediately with Stripe proration and apply only after payment.
 * Downgrades and shorter intervals wait until the current period ends.
 */
final class SubscriptionPlanChange
{
    public function __construct(
        private readonly StripeApi $stripe,
        private readonly StripeSubscriptionSync $sync,
    ) {}

    /**
     * @return array{ok: bool, message: string}
     */
    public function change(User $user, string $targetPlanKey): array
    {
        $subscriptionId = (string) $user->stripe_subscription_id;
        $target = config("billing.plans.$targetPlanKey");
        $priceId = is_array($target) ? (string) ($target['price_id'] ?? '') : '';

        if ($subscriptionId === '' || $priceId === '' || ! is_array($target)) {
            return ['ok' => false, 'message' => 'billing.stripe_unavailable'];
        }

        try {
            $this->assertPrice($targetPlanKey, $priceId);
            $subscription = $this->stripe->get('subscriptions/'.$subscriptionId);
            $direction = $this->directionFor((string) $user->subscription_plan, $targetPlanKey);

            if ($direction === 'downgrade') {
                $this->scheduleAtPeriodEnd($user, $subscription, $targetPlanKey, $priceId);

                return ['ok' => true, 'message' => 'billing.downgrade_scheduled'];
            }

            $this->upgradeAfterPayment($user, $subscription, $targetPlanKey, $priceId);
            $fresh = $user->fresh() ?? $user;
            $pending = strtolower((string) $fresh->subscription_plan) !== $targetPlanKey;

            return [
                'ok' => true,
                'message' => $pending ? 'billing.upgrade_pending' : 'billing.upgrade_applied',
            ];
        } catch (HttpException $e) {
            if ($e->getStatusCode() === 409) {
                return ['ok' => false, 'message' => 'billing.price_mismatch'];
            }

            return ['ok' => false, 'message' => 'billing.stripe_unavailable'];
        }
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function upgradeAfterPayment(User $user, array $subscription, string $targetPlanKey, string $priceId): void
    {
        $scheduleId = $this->scheduleId($subscription);
        if ($scheduleId !== null) {
            $this->stripe->post('subscription_schedules/'.$scheduleId.'/release');
        }

        $itemId = (string) ($subscription['items']['data'][0]['id'] ?? '');
        abort_if($itemId === '', 502, 'Stripe subscription has no item.');

        $updated = $this->stripe->post('subscriptions/'.$subscription['id'], [
            'items[0][id]' => $itemId,
            'items[0][price]' => $priceId,
            'proration_behavior' => 'always_invoice',
            'payment_behavior' => 'pending_if_incomplete',
            'metadata[plan]' => $targetPlanKey,
        ]);

        $this->sync->apply($user, $updated, time(), true);
        $user->fresh()?->forceFill([
            'subscription_scheduled_plan' => null,
            'subscription_scheduled_at' => null,
        ])->save();
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function scheduleAtPeriodEnd(User $user, array $subscription, string $targetPlanKey, string $priceId): void
    {
        $scheduleId = $this->scheduleId($subscription);
        $schedule = $scheduleId !== null
            ? $this->stripe->get('subscription_schedules/'.$scheduleId)
            : $this->stripe->post('subscription_schedules', [
                'from_subscription' => (string) $subscription['id'],
            ]);

        $phase = is_array($schedule['phases'][0] ?? null) ? $schedule['phases'][0] : [];
        $currentPrice = $this->phasePriceId($phase) ?: $this->itemPriceId($subscription);
        $start = $phase['start_date'] ?? ($subscription['current_period_start'] ?? ($subscription['items']['data'][0]['current_period_start'] ?? null));
        $end = $phase['end_date'] ?? ($subscription['current_period_end'] ?? ($subscription['items']['data'][0]['current_period_end'] ?? ($subscription['cancel_at'] ?? null)));
        abort_if($currentPrice === null || $start === null || $end === null, 502, 'Stripe schedule is missing a phase.');

        $scheduleId = (string) ($schedule['id'] ?? '');
        abort_if($scheduleId === '', 502, 'Stripe schedule was not created.');

        $this->stripe->post('subscription_schedules/'.$scheduleId, [
            'end_behavior' => 'release',
            'phases[0][start_date]' => $start,
            'phases[0][end_date]' => $end,
            'phases[0][proration_behavior]' => 'none',
            'phases[0][items][0][price]' => $currentPrice,
            'phases[0][items][0][quantity]' => 1,
            'phases[1][proration_behavior]' => 'none',
            'phases[1][items][0][price]' => $priceId,
            'phases[1][items][0][quantity]' => 1,
        ]);

        $user->forceFill([
            'subscription_scheduled_plan' => $targetPlanKey,
            'subscription_scheduled_at' => Carbon::createFromTimestamp((int) $end),
        ])->save();
    }

    public function directionFor(string $currentKey, string $targetKey): string
    {
        $currentTier = $this->tierRank($currentKey);
        $targetTier = $this->tierRank($targetKey);
        if ($targetTier !== $currentTier) {
            return $targetTier > $currentTier ? 'upgrade' : 'downgrade';
        }

        $currentInterval = $this->intervalRank($currentKey);
        $targetInterval = $this->intervalRank($targetKey);
        if ($targetInterval === $currentInterval) {
            return 'upgrade';
        }

        return $targetInterval > $currentInterval ? 'upgrade' : 'downgrade';
    }

    private function tierRank(string $planKey): int
    {
        $tier = (string) (config("billing.plans.$planKey.tier") ?? '');

        return match ($tier) {
            'pro' => 2,
            'premium' => 1,
            default => 0,
        };
    }

    private function intervalRank(string $planKey): int
    {
        return (config("billing.plans.$planKey.interval") ?? '') === 'year' ? 2 : 1;
    }

    private function assertPrice(string $planKey, string $priceId): void
    {
        if (! config('billing.verify_price_on_checkout')) {
            return;
        }

        $plan = config("billing.plans.$planKey");
        $price = $this->stripe->get('prices/'.$priceId);
        $amount = (int) ($price['unit_amount'] ?? -1);
        $currency = strtolower((string) ($price['currency'] ?? ''));
        $interval = (string) ($price['recurring']['interval'] ?? '');
        $expectedAmount = (int) ($plan['expected_unit_amount'] ?? -1);
        $expectedCurrency = strtolower((string) ($plan['expected_currency'] ?? 'gbp'));
        $expectedInterval = (string) ($plan['interval'] ?? '');
        $livemode = (bool) ($price['livemode'] ?? false);
        $secretIsLive = (bool) config('services.stripe.livemode');

        $matches = ($price['active'] ?? false) === true
            && $amount === $expectedAmount
            && $currency === $expectedCurrency
            && $interval === $expectedInterval
            && $livemode === $secretIsLive
            && ($price['type'] ?? '') === (string) ($plan['price_type'] ?? 'recurring');

        abort_unless($matches, 409, 'Stripe price does not match the public plan.');
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function scheduleId(array $subscription): ?string
    {
        $schedule = $subscription['schedule'] ?? null;
        if (is_string($schedule) && $schedule !== '') {
            return $schedule;
        }
        if (is_array($schedule) && ! empty($schedule['id'])) {
            return (string) $schedule['id'];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $phase
     */
    private function phasePriceId(array $phase): ?string
    {
        $price = $phase['items'][0]['price'] ?? null;
        if (is_string($price) && $price !== '') {
            return $price;
        }
        if (is_array($price) && ! empty($price['id'])) {
            return (string) $price['id'];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function itemPriceId(array $subscription): ?string
    {
        $price = $subscription['items']['data'][0]['price'] ?? null;
        if (is_string($price) && $price !== '') {
            return $price;
        }
        if (is_array($price) && ! empty($price['id'])) {
            return (string) $price['id'];
        }

        return null;
    }
}
