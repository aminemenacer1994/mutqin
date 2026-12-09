<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Support\Billing\EntitlementCache;
use App\Support\Billing\SubscriptionLifecycle;
use Illuminate\Support\Carbon;

final class CheckoutConfirmationPresenter
{
    public function __construct(private readonly EntitlementService $entitlements) {}

    /**
     * @param  array<string, mixed>|null  $session  Stripe checkout session payload
     * @return array<string, mixed>
     */
    public function present(User $user, ?array $session = null): array
    {
        $planKey = $this->planKeyFromSession($session) ?: strtolower((string) ($user->subscription_plan ?: 'free'));
        $plan = is_array(config("billing.plans.$planKey")) ? config("billing.plans.$planKey") : [];
        $tier = strtolower((string) ($plan['tier'] ?? $user->billingSubscriptionTier()));
        $confirmed = $this->sessionConfirmed($session) && $user->hasPaidAccess();
        $processing = $session !== null && ! $confirmed;

        if ($session === null) {
            return [
                'state' => 'pending',
                'headline' => __('billing.confirmation_missing_session'),
                'subcopy' => __('billing.confirmation_missing_session_body'),
                'plan_label' => $this->planLabel($planKey, $tier),
                'amount_paid' => null,
                'frequency_label' => null,
                'next_billing_label' => null,
                'trial_end_label' => null,
                'unlocked_features' => [],
                'lifecycle' => SubscriptionLifecycle::payload($user),
                'entitlements_version' => app(EntitlementCache::class)->version($user),
                'session_id' => '',
            ];
        }

        $amountPaid = $this->formatAmount($session, $plan);
        $frequency = $this->frequencyLabel($planKey, $plan, $session);
        $nextBilling = $this->nextBillingLabel($user, $planKey, $session);

        $headline = $this->headline($user, $tier, $confirmed, $processing, $session);
        $subcopy = $this->subcopy($user, $confirmed, $processing);

        return [
            'state' => $confirmed ? 'confirmed' : ($processing ? 'processing' : 'pending'),
            'headline' => $headline,
            'subcopy' => $subcopy,
            'plan_label' => $this->planLabel($planKey, $tier),
            'amount_paid' => $amountPaid,
            'frequency_label' => $frequency,
            'next_billing_label' => $nextBilling,
            'trial_end_label' => $this->trialEndLabel($user, $session),
            'unlocked_features' => $confirmed ? $this->unlockedFeatures($user, $tier) : [],
            'lifecycle' => SubscriptionLifecycle::payload($user),
            'entitlements_version' => app(EntitlementCache::class)->version($user),
            'session_id' => is_array($session) ? (string) ($session['id'] ?? '') : '',
        ];
    }

    /**
     * @param  array<string, mixed>|null  $session
     */
    private function sessionConfirmed(?array $session): bool
    {
        if ($session === null) {
            return false;
        }

        return ($session['status'] ?? '') === 'complete'
            && in_array((string) ($session['payment_status'] ?? ''), ['paid', 'no_payment_required'], true);
    }

    /**
     * @param  array<string, mixed>|null  $session
     */
    private function planKeyFromSession(?array $session): ?string
    {
        if ($session === null) {
            return null;
        }

        $meta = strtolower(trim((string) ($session['metadata']['plan'] ?? '')));

        return $meta !== '' ? $meta : null;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>|null  $session
     */
    private function formatAmount(?array $session, array $plan): ?string
    {
        if (is_array($session) && isset($session['amount_total'])) {
            $currency = strtoupper((string) ($session['currency'] ?? config('billing.currency', 'GBP')));
            $symbol = config('billing.currency_symbol', '£');
            $amount = ((int) $session['amount_total']) / 100;

            return $symbol.number_format($amount, 2, '.', '').' '.$currency;
        }

        if (($plan['display_amount'] ?? null) !== null && (string) $plan['display_amount'] !== '') {
            return config('billing.currency_symbol', '£').$plan['display_amount'];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $plan
     * @param  array<string, mixed>|null  $session
     */
    private function frequencyLabel(string $planKey, array $plan, ?array $session): string
    {
        if (is_array($session) && ($session['mode'] ?? '') === 'payment') {
            return __('billing.confirmation_frequency_once');
        }

        return match (true) {
            str_contains($planKey, 'lifetime') => __('billing.confirmation_frequency_once'),
            ($plan['interval'] ?? '') === 'year' => __('billing.confirmation_frequency_yearly'),
            default => __('billing.confirmation_frequency_monthly'),
        };
    }

    /**
     * @param  array<string, mixed>|null  $session
     */
    private function nextBillingLabel(User $user, string $planKey, ?array $session): ?string
    {
        if (str_contains($planKey, 'lifetime') || (is_array($session) && ($session['mode'] ?? '') === 'payment')) {
            return null;
        }

        $end = $user->subscription_current_period_ends_at;
        if ($end instanceof Carbon) {
            return __('billing.confirmation_next_billing', [
                'date' => $end->timezone(config('app.timezone'))->format('j M Y'),
            ]);
        }

        return null;
    }

    private function trialEndLabel(User $user, ?array $session): ?string
    {
        $trialEnd = $user->subscription_trial_ends_at;
        if ($trialEnd instanceof Carbon && strtolower((string) $user->subscription_status) === 'trialing') {
            return __('billing.confirmation_trial_ends', [
                'date' => $trialEnd->timezone(config('app.timezone'))->format('j M Y'),
            ]);
        }

        if (is_array($session) && isset($session['subscription'])) {
            return null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $session
     */
    private function headline(User $user, string $tier, bool $confirmed, bool $processing, ?array $session): string
    {
        if (strtolower((string) $user->subscription_status) === 'trialing' || $this->sessionIsTrial($session)) {
            return __('billing.confirmation_trial_started');
        }

        if ($confirmed) {
            return $tier === 'premium'
                ? __('billing.confirmation_premium_active')
                : __('billing.confirmation_premium_plus_active');
        }

        return __('billing.confirmation_processing_headline');
    }

    private function subcopy(User $user, bool $confirmed, bool $processing): string
    {
        if ($confirmed) {
            return __('billing.confirmation_welcome');
        }

        if ($processing) {
            return __('billing.confirmation_processing_body');
        }

        return __('billing.activating');
    }

    /**
     * @param  array<string, mixed>|null  $session
     */
    private function sessionIsTrial(?array $session): bool
    {
        if ($session === null) {
            return false;
        }

        return (int) ($session['subscription_data']['trial_period_days'] ?? 0) > 0
            || ((string) ($session['payment_status'] ?? '')) === 'no_payment_required';
    }

    private function planLabel(string $planKey, string $tier): string
    {
        $plan = config("billing.plans.$planKey");
        if (is_array($plan) && ! empty($plan['name'])) {
            return (string) $plan['name'];
        }

        return match ($tier) {
            'premium' => __('billing.premium'),
            'pro' => __('billing.premium_plus'),
            default => __('billing.free'),
        };
    }

    /**
     * @return list<string>
     */
    private function unlockedFeatures(User $user, string $tier): array
    {
        $snapshot = $this->entitlements->snapshot($user);
        $lines = [];

        if ($tier === 'premium' || $tier === 'pro') {
            $lines[] = __('billing.confirmation_feature_advanced_analytics');
            $lines[] = __('billing.confirmation_feature_weak_ayah');
        }
        if ($tier === 'pro') {
            $lines[] = __('billing.confirmation_feature_unlimited_checks');
            $lines[] = __('billing.confirmation_feature_offline');
        } elseif ($tier === 'premium') {
            $lines[] = __('billing.confirmation_feature_higher_limits');
        }

        if (($snapshot['features']['memorisation'] ?? '') === 'advanced') {
            $lines[] = __('billing.confirmation_feature_memorisation');
        }

        return array_values(array_unique(array_filter($lines)));
    }
}