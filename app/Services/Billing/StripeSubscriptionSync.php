<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Services\Referrals\ReferralService;
use App\Support\Billing\Catalogue;
use App\Support\Billing\SubscriptionAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Writes Stripe subscription snapshots onto the user row.
 * Payload events are ignored when a newer event was already applied.
 * A live Stripe fetch is authoritative and replaces the stored snapshot.
 */
class StripeSubscriptionSync
{
    public function apply(User $user, array $subscription, ?int $eventCreated = null, bool $authoritative = false): bool
    {
        if ($this->isLifetimeUser($user)) {
            return false;
        }

        $eventCreated = $eventCreated !== null ? $eventCreated : 0;
        $stored = (int) ($user->subscription_state_at ?? 0);

        if (! $authoritative && $eventCreated > 0 && $stored > $eventCreated) {
            return false;
        }

        // Active items only. pending_update is the unpaid upgrade and must not grant the new tier.
        $priceId = $this->priceId($subscription);
        $planKey = $this->planKeyForPrice($priceId)
            ?? $this->knownPlanKey($subscription['metadata']['plan'] ?? null)
            ?? $user->subscription_plan;
        $plan = $planKey ? config("billing.plans.$planKey") : null;
        $status = strtolower((string) ($subscription['status'] ?? 'incomplete'));
        $periodStart = $this->periodTimestamp($subscription, 'current_period_start');
        $periodEnd = $this->periodTimestamp($subscription, 'current_period_end');
        $cancelAtPeriodEnd = (bool) ($subscription['cancel_at_period_end'] ?? false);
        $cancelAt = $this->timestamp($subscription['cancel_at'] ?? null);
        if ($cancelAt !== null && $periodEnd === null) {
            $periodEnd = $cancelAt;
        }
        if ($cancelAt !== null && $cancelAt->isFuture()) {
            $cancelAtPeriodEnd = true;
        }
        $trialStart = $this->trialTimestamp($subscription, 'trial_start');
        $trialEnd = $this->trialTimestamp($subscription, 'trial_end');
        $collectionPaused = $this->collectionPaused($subscription);
        $hasPaymentMethod = $this->hasPaymentMethod($subscription);
        $paymentActionRequired = $status === 'incomplete'
            || (bool) ($subscription['pending_update'] ?? false)
            || (bool) ($subscription['payment_action_required'] ?? false);
        $graceEndsAt = $this->graceEndsAt($user, $status, $periodEnd);
        $establishedPaid = in_array((string) $user->subscription_tier, ['premium', 'pro'], true);
        $entitled = SubscriptionAccess::statusGrantsAccess(
            $status,
            $periodEnd,
            $cancelAtPeriodEnd,
            $cancelAt,
            $trialEnd,
            $graceEndsAt,
            $establishedPaid,
        );

        $mappedPlan = app(Catalogue::class)->canonicalPlanForPrice($priceId);
        $mapping = app(Catalogue::class)->mappingStatus($priceId);
        $tier = 'free';
        if ($entitled) {
            if (is_string($mappedPlan) && $mappedPlan !== '') {
                $tier = app(Catalogue::class)->tierForCanonicalPlan($mappedPlan);
            } elseif ($mapping === 'unresolved_tier' && in_array((string) $user->subscription_tier, ['pro', 'premium'], true)) {
                $tier = (string) $user->subscription_tier;
            } elseif (is_array($plan) && isset($plan['tier']) && $priceId === null) {
                $tier = (string) $plan['tier'];
            } elseif ($mapping === null && $priceId !== null && in_array((string) $user->subscription_tier, ['pro', 'premium'], true)) {
                // Unknown price: keep the established stored tier. Never fall back to the highest plan.
                $tier = (string) $user->subscription_tier;
            } elseif (in_array((string) $user->subscription_tier, ['pro', 'premium'], true)) {
                $tier = (string) $user->subscription_tier;
            }

            $samePrice = $priceId !== null && $priceId === (string) $user->stripe_price_id;
            if ($samePrice && SubscriptionAccess::higherTier((string) $user->subscription_tier, $tier) === (string) $user->subscription_tier) {
                $tier = (string) $user->subscription_tier;
            }
        }

        $stateAt = $stored;
        if ($authoritative) {
            $stateAt = max($stored, $eventCreated, time());
        } elseif ($eventCreated > 0) {
            $stateAt = max($stored, $eventCreated);
        }

        $customerId = $subscription['customer'] ?? null;
        if (is_array($customerId)) {
            $customerId = $customerId['id'] ?? null;
        }

        $fill = [
            'stripe_customer_id' => $customerId ?: $user->stripe_customer_id,
            'stripe_subscription_id' => $subscription['id'] ?? $user->stripe_subscription_id,
            'stripe_price_id' => $priceId ?: $user->stripe_price_id,
            'subscription_plan' => $planKey,
            'subscription_tier' => $tier,
            'subscription_status' => $status,
            'subscription_cancel_at_period_end' => $cancelAtPeriodEnd,
            'subscription_cancel_at' => $cancelAt,
            'subscription_collection_paused' => $collectionPaused,
            'subscription_grace_ends_at' => $graceEndsAt,
            'subscription_has_payment_method' => $hasPaymentMethod ?? $user->subscription_has_payment_method,
            'subscription_payment_action_required' => $paymentActionRequired,
            'subscription_trial_ends_at' => $trialEnd ?? $user->subscription_trial_ends_at,
            'subscription_current_period_starts_at' => $periodStart,
            'subscription_current_period_ends_at' => $periodEnd,
            'subscription_state_at' => $stateAt > 0 ? $stateAt : $user->subscription_state_at,
        ];

        if ($status !== 'past_due') {
            $fill['subscription_grace_ends_at'] = null;
        }
        if (! in_array($status, ['incomplete', 'past_due'], true) && ! $paymentActionRequired) {
            $fill['subscription_payment_action_required'] = false;
        }

        // Grant the first Premium daily allowance from its activation moment.
        // This excludes checks already made as a Free user today. The durable
        // marker is never replaced, so cancel/reactivate cycles cannot reset it.
        if (in_array($tier, ['premium', 'pro'], true) && $user->premium_ai_allowance_started_at === null) {
            $activatedAt = now('UTC');
            $fill['premium_ai_allowance_started_at'] = $activatedAt;
            DB::table('feature_usage_counters')
                ->where('user_id', $user->id)
                ->where('feature', 'ai_assessment')
                ->whereDate('period_on', $activatedAt->toDateString())
                ->update(['consumed' => 0, 'updated_at' => now()]);
        }

        if ($trialStart !== null && $user->subscription_trial_started_at === null) {
            $fill['subscription_trial_started_at'] = $trialStart;
        }

        if (($trialStart !== null || $trialEnd !== null) && $user->premium_plus_trial_used_at === null) {
            $fill['premium_plus_trial_used_at'] = $trialStart ?? now();
        }

        $scheduled = strtolower((string) $user->subscription_scheduled_plan);
        if ($scheduled !== '' && $scheduled === strtolower((string) $planKey)) {
            $fill['subscription_scheduled_plan'] = null;
            $fill['subscription_scheduled_at'] = null;
        }

        $user->forceFill($fill)->save();
        app(BillingProjector::class)->project($user->fresh() ?? $user);

        if ($tier === 'pro') {
            app(ReferralService::class)->recordProConversionIfEligible($user->fresh() ?? $user);
        }

        return true;
    }

    /**
     * One-time Pro lifetime checkout. Later subscription webhooks cannot revoke it.
     *
     * @param  array<string, mixed>  $session
     */
    public function applyLifetime(User $user, array $session, ?int $eventCreated = null): bool
    {
        $eventCreated = $eventCreated !== null ? $eventCreated : time();
        $stored = (int) ($user->subscription_state_at ?? 0);
        $stateAt = max($stored, $eventCreated, time());

        $customerId = $session['customer'] ?? null;
        if (is_array($customerId)) {
            $customerId = $customerId['id'] ?? null;
        }

        $priceId = $this->lifetimePriceId($session)
            ?: (string) ($user->stripe_price_id ?: '');
        $mappedPlan = app(Catalogue::class)->canonicalPlanForPrice($priceId !== '' ? $priceId : null);
        $planKey = $this->knownPlanKey($session['metadata']['plan'] ?? null)
            ?? $this->planKeyForPrice($priceId)
            ?? $user->subscription_plan;
        $plan = $planKey ? config("billing.plans.$planKey") : null;
        $storedTier = in_array((string) $user->subscription_tier, ['premium', 'pro'], true)
            ? (string) $user->subscription_tier
            : null;
        $tier = $storedTier
            ?? (is_string($mappedPlan) ? app(Catalogue::class)->tierForCanonicalPlan($mappedPlan) : null)
            ?? (is_array($plan) && isset($plan['tier']) && app(Catalogue::class)->mappingStatus($priceId) !== 'unresolved_tier'
                ? (string) $plan['tier']
                : null)
            ?? 'free';
        if (! in_array($tier, ['premium', 'pro'], true)) {
            $tier = 'free';
        }
        if (! is_string($planKey) || $planKey === '') {
            $planKey = $tier === 'pro' ? 'pro_lifetime' : ($tier === 'premium' ? 'premium_lifetime' : 'pro_lifetime');
        }

        $user->forceFill([
            'stripe_customer_id' => $customerId ?: $user->stripe_customer_id,
            'stripe_subscription_id' => null,
            'stripe_price_id' => $priceId !== '' ? $priceId : $user->stripe_price_id,
            'subscription_plan' => $planKey,
            'subscription_tier' => $tier,
            'subscription_status' => 'lifetime',
            'subscription_cancel_at_period_end' => false,
            'subscription_cancel_at' => null,
            'subscription_collection_paused' => false,
            'subscription_grace_ends_at' => null,
            'subscription_payment_action_required' => false,
            'subscription_trial_ends_at' => $user->subscription_trial_ends_at,
            'subscription_current_period_starts_at' => now(),
            'subscription_current_period_ends_at' => null,
            'subscription_state_at' => $stateAt,
        ])->save();

        app(BillingProjector::class)->project($user->fresh() ?? $user);
        app(ReferralService::class)->recordProConversionIfEligible($user->fresh() ?? $user);

        return true;
    }

    public function isLifetimeCheckout(array $session): bool
    {
        $plan = strtolower((string) ($session['metadata']['plan'] ?? ''));
        $type = strtolower((string) ($session['metadata']['type'] ?? ''));

        return in_array($plan, ['pro_lifetime', 'premium_lifetime', 'premium_plus_lifetime'], true)
            || $type === 'lifetime';
    }

    private function isLifetimeUser(User $user): bool
    {
        if (strtolower((string) $user->subscription_status) !== 'lifetime') {
            return false;
        }

        $plan = strtolower((string) $user->subscription_plan);

        return $plan === '' || str_contains($plan, 'lifetime');
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function lifetimePriceId(array $session): ?string
    {
        $fromMeta = (string) ($session['metadata']['price_id'] ?? '');
        if ($fromMeta !== '') {
            return $fromMeta;
        }

        $lineItems = $session['line_items']['data'] ?? [];
        if (! is_array($lineItems) || $lineItems === []) {
            return null;
        }

        $price = $lineItems[0]['price'] ?? null;
        if (is_string($price) && $price !== '') {
            return $price;
        }
        if (is_array($price) && ! empty($price['id'])) {
            return (string) $price['id'];
        }

        return null;
    }

    public function planKeyForPrice(?string $priceId): ?string
    {
        if ($priceId === null || $priceId === '') {
            return null;
        }

        $catalogue = app(Catalogue::class);
        $legacyKey = $catalogue->legacyKeyForPrice($priceId);
        if (is_string($legacyKey) && $legacyKey !== '') {
            return $legacyKey;
        }

        foreach (config('billing.plans', []) as $key => $plan) {
            if (! is_array($plan)) {
                continue;
            }
            if (($plan['price_id'] ?? null) === $priceId) {
                return (string) $key;
            }
            $legacy = $plan['legacy_price_ids'] ?? [];
            if (is_array($legacy) && in_array($priceId, $legacy, true)) {
                return (string) $key;
            }
        }

        return null;
    }

    private function knownPlanKey(mixed $plan): ?string
    {
        $key = strtolower(trim((string) $plan));
        if ($key === '' || ! is_array(config("billing.plans.$key"))) {
            return null;
        }

        return $key;
    }

    private function priceId(array $subscription): ?string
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

    private function timestamp(mixed $value): ?Carbon
    {
        return $value ? Carbon::createFromTimestamp((int) $value) : null;
    }

    /**
     * Basil-style payloads keep period bounds on subscription items.
     *
     * @param  array<string, mixed>  $subscription
     */
    private function periodTimestamp(array $subscription, string $field): ?Carbon
    {
        $direct = $this->timestamp($subscription[$field] ?? null);
        if ($direct !== null) {
            return $direct;
        }

        $item = $subscription['items']['data'][0] ?? null;
        if (! is_array($item)) {
            return null;
        }

        return $this->timestamp($item[$field] ?? null);
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function trialTimestamp(array $subscription, string $field): ?Carbon
    {
        $direct = $this->timestamp($subscription[$field] ?? null);
        if ($direct !== null) {
            return $direct;
        }

        $item = $subscription['items']['data'][0] ?? null;
        if (! is_array($item)) {
            return null;
        }

        $trial = $item['current_trial'] ?? null;
        if (is_array($trial)) {
            $key = $field === 'trial_start' ? 'start' : 'end';

            return $this->timestamp($trial[$key] ?? $trial[$field] ?? null);
        }

        return $this->timestamp($item[$field] ?? null);
    }

    /**
     * Collection pause leaves the subscription status unchanged. Subscription
     * pause uses status=paused and is handled by access policy.
     *
     * @param  array<string, mixed>  $subscription
     */
    private function collectionPaused(array $subscription): bool
    {
        $pause = $subscription['pause_collection'] ?? null;

        return is_array($pause) && $pause !== [];
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function hasPaymentMethod(array $subscription): ?bool
    {
        $method = $subscription['default_payment_method'] ?? null;
        if (is_string($method) && $method !== '') {
            return true;
        }
        if (is_array($method) && ! empty($method['id'])) {
            return true;
        }
        if (array_key_exists('default_payment_method', $subscription) && $method === null) {
            return false;
        }

        return null;
    }

    private function graceEndsAt(User $user, string $status, ?Carbon $periodEnd): ?Carbon
    {
        if ($status !== 'past_due') {
            return null;
        }

        if ($user->subscription_grace_ends_at instanceof Carbon) {
            return $user->subscription_grace_ends_at;
        }

        return SubscriptionAccess::graceEndsAt($periodEnd, null);
    }
}
