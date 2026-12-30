<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Support\Billing\Catalogue;
use App\Support\Billing\SubscriptionAccess;
use App\Support\Billing\SubscriptionLifecycle;
use Illuminate\Support\Carbon;

/**
 * Compact Plan & billing payload. Purchased plan, effective access, and
 * grant source stay separate. Amounts come from the catalogue.
 */
final class BillingSummaryPresenter
{
    public function __construct(
        private readonly AccessResolver $resolver,
        private readonly Catalogue $catalogue,
        private readonly EntitlementService $entitlements,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function present(?User $user): array
    {
        $catalogue = $this->catalogue->uiPayload();
        if (! $user instanceof User) {
            return [
                'catalogue' => $catalogue,
                'authenticated' => false,
                'trial_eligible' => false,
                'trial_operational' => $this->trialOperational(),
            ];
        }

        $access = $this->resolver->resolve($user);
        $lifecycle = SubscriptionLifecycle::payload($user);
        $purchased = (string) ($access['purchased_plan'] ?? 'free');
        $effective = (string) ($access['effective_plan'] ?? 'free');
        $source = (string) ($access['access_source'] ?? 'free');
        $planKey = (string) ($user->subscription_plan ?: 'free');
        $interval = $this->intervalFor($planKey, $access);
        $price = $this->priceFor($purchased, $interval, $planKey);
        $status = (string) ($lifecycle['lifecycle'] ?? SubscriptionLifecycle::FREE);
        $trial = is_array($access['trial'] ?? null) ? $access['trial'] : [];
        $usage = is_array($access['usage'] ?? null) ? $access['usage'] : [];

        return [
            'catalogue' => $catalogue,
            'catalogue_version' => $this->catalogue->version(),
            'authenticated' => true,
            'purchased_plan' => $purchased,
            'purchased_plan_label' => $this->planLabel($purchased),
            'effective_plan' => $effective,
            'effective_plan_label' => $this->planLabel($effective),
            'access_source' => $source,
            'access_source_label' => $this->sourceLabel($source, $status),
            'status' => $status,
            'status_label' => $this->statusLabel($status, $lifecycle),
            'price_label' => $price['label'],
            'interval' => $interval,
            'interval_label' => $price['interval_label'],
            'renewal_label' => $this->renewalLabel($user, $status, $lifecycle, $trial),
            'access_ends_at' => $lifecycle['access_ends_at'] ?? null,
            'trial' => [
                'eligible' => (bool) ($trial['eligible'] ?? false) && $this->trialOperational(),
                'active' => (bool) ($trial['active'] ?? false),
                'ends_at' => $trial['ends_at'] ?? null,
                'has_payment_method' => $trial['has_payment_method'] ?? null,
                'subsequent_outcome' => $trial['subsequent_outcome'] ?? null,
            ],
            'trial_eligible' => (bool) ($trial['eligible'] ?? false) && $this->trialOperational(),
            'trial_operational' => $this->trialOperational(),
            'usage' => [
                'ai_assessment' => $this->meter($usage['ai_assessment'] ?? []),
                'find_ayah' => $this->meter($usage['find_ayah'] ?? []),
                'saved_sessions' => $this->meter($usage['saved_sessions'] ?? [], true),
            ],
            'reset' => $access['reset'] ?? $catalogue['reset'],
            'primary_action' => $this->primaryAction($user, $purchased, $effective, $status, $lifecycle),
            'can_manage_billing' => $user->hasVerifiedEmail() && $user->hasBillableStripeCustomer(),
            'refund' => app(BillingRefundService::class)->preview($user),
            'needs_reconcile' => $status === SubscriptionLifecycle::NEEDS_RECONCILE,
            'lifecycle' => $lifecycle,
            'denials' => $access['denials'] ?? [],
        ];
    }

    public function trialOperational(): bool
    {
        return (bool) config('billing.annual_billing_enabled', true)
            && (int) config('catalogue.access_matrix.premium_plus.trial_days', 0) === 7
            && filled(config('billing.plans.premium_plus_monthly.price_id'))
            && filled(config('services.stripe.secret_key'));
    }

    /**
     * @param  array<string, mixed>  $meter
     * @return array<string, mixed>
     */
    private function meter(array $meter, bool $capacity = false): array
    {
        $unlimited = ($meter['unlimited'] ?? false) === true;
        $used = array_key_exists('used', $meter) ? $meter['used'] : null;

        return [
            'used' => $used,
            'limit' => $unlimited ? null : ($meter['limit'] ?? null),
            'unlimited' => $unlimited,
            'remaining' => $unlimited || $used === null || ! isset($meter['limit'])
                ? null
                : max(0, (int) $meter['limit'] - (int) $used),
            'capacity' => $capacity,
            'resets_at' => $capacity ? null : ($meter['resets_at'] ?? null),
            'loading' => $used === null,
        ];
    }

    /**
     * @param  array<string, mixed>  $access
     */
    private function intervalFor(string $planKey, array $access): string
    {
        if (str_contains($planKey, 'lifetime') || ($access['billing_status'] ?? '') === 'lifetime') {
            return 'lifetime';
        }
        if (str_contains($planKey, 'year')) {
            return 'year';
        }
        if ($planKey === 'free' || $planKey === '') {
            return 'none';
        }

        return 'month';
    }

    /**
     * @return array{label: string, interval_label: string}
     */
    private function priceFor(string $purchased, string $interval, string $planKey): array
    {
        if ($interval === 'lifetime' || str_contains($planKey, 'lifetime')) {
            return [
                'label' => __('profile.renewal_lifetime'),
                'interval_label' => __('profile.lifetime'),
            ];
        }
        if ($purchased === 'free' || $interval === 'none') {
            return [
                'label' => __('profile.free_forever'),
                'interval_label' => '',
            ];
        }

        $plan = $this->catalogue->uiPayload()['plans'][$purchased] ?? null;
        $cadence = $interval === 'year' ? 'year' : 'month';
        $display = is_array($plan) ? (string) ($plan['prices'][$cadence]['formatted'] ?? '') : '';

        return [
            'label' => $display,
            'interval_label' => $cadence === 'year' ? __('profile.yearly') : __('profile.monthly'),
        ];
    }

    private function planLabel(string $plan): string
    {
        return match ($plan) {
            'premium' => __('billing.premium'),
            'premium_plus' => __('billing.premium_plus'),
            default => __('billing.free'),
        };
    }

    private function sourceLabel(string $source, string $status): string
    {
        if ($source === 'beta') {
            return __('billing.access_source_beta');
        }

        return match ($source) {
            'lifetime' => __('billing.access_source_lifetime'),
            'trial' => __('billing.access_source_trial'),
            'complimentary' => __('billing.access_source_complimentary'),
            'paid' => __('billing.access_source_paid'),
            'super_admin' => __('profile.role_super_admin'),
            default => $status === SubscriptionLifecycle::LIFETIME_ACCESS
                ? __('billing.access_source_lifetime')
                : __('billing.access_source_plan'),
        };
    }

    /**
     * @param  array<string, mixed>  $lifecycle
     */
    private function statusLabel(string $status, array $lifecycle): string
    {
        return match ($status) {
            SubscriptionLifecycle::TRIAL_ACTIVE => __('billing.status_trial'),
            SubscriptionLifecycle::PAYMENT_PROCESSING => __('billing.status_pending'),
            SubscriptionLifecycle::PAYMENT_FAILED => __('billing.status_payment_failed'),
            SubscriptionLifecycle::CANCELLATION_SCHEDULED => __('billing.status_cancellation_scheduled'),
            SubscriptionLifecycle::PAUSED => __('billing.status_paused'),
            SubscriptionLifecycle::EXPIRED => __('billing.status_expired'),
            SubscriptionLifecycle::LIFETIME_ACCESS => __('billing.status_lifetime'),
            SubscriptionLifecycle::NEEDS_RECONCILE => __('billing.status_needs_reconcile'),
            SubscriptionLifecycle::DOWNGRADE_SCHEDULED => __('billing.status_downgrade_scheduled'),
            SubscriptionLifecycle::PREMIUM_ACTIVE, SubscriptionLifecycle::PREMIUM_PLUS_ACTIVE => __('profile.status_active'),
            default => __('profile.status_free'),
        };
    }

    /**
     * @param  array<string, mixed>  $lifecycle
     * @param  array<string, mixed>  $trial
     */
    private function renewalLabel(User $user, string $status, array $lifecycle, array $trial): string
    {
        if ($status === SubscriptionLifecycle::LIFETIME_ACCESS || str_contains((string) $user->subscription_plan, 'lifetime')) {
            return __('profile.renewal_lifetime');
        }
        if (! empty($trial['active']) && ! empty($trial['ends_at'])) {
            return __('billing.trial_ends_on', ['date' => $this->formatDate((string) $trial['ends_at'])]);
        }
        if ($status === SubscriptionLifecycle::CANCELLATION_SCHEDULED) {
            $end = $lifecycle['cancel_at'] ?? $lifecycle['access_ends_at'] ?? null;

            return $end
                ? __('billing.access_ends_on', ['date' => $this->formatDate((string) $end)])
                : __('billing.status_cancellation_scheduled');
        }
        if (in_array($status, [SubscriptionLifecycle::PAUSED, SubscriptionLifecycle::EXPIRED, SubscriptionLifecycle::PAYMENT_FAILED], true)) {
            $end = $lifecycle['access_ends_at'] ?? null;

            return $end
                ? __('billing.access_ends_on', ['date' => $this->formatDate((string) $end)])
                : $this->statusLabel($status, $lifecycle);
        }
        if (! empty($lifecycle['access_ends_at']) && SubscriptionAccess::grantsPaidAccess($user)) {
            return __('profile.renewal_on', ['date' => $this->formatDate((string) $lifecycle['access_ends_at'])]);
        }

        return __('profile.free_forever');
    }

    /**
     * @param  array<string, mixed>  $lifecycle
     * @return array{id: string, label: string, href: string|null, method: string}
     */
    private function primaryAction(User $user, string $purchased, string $effective, string $status, array $lifecycle): array
    {
        if ($user->isSuperAdmin()) {
            return ['id' => 'none', 'label' => '', 'href' => null, 'method' => 'none'];
        }
        if ($status === SubscriptionLifecycle::NEEDS_RECONCILE) {
            return ['id' => 'retry', 'label' => __('billing.retry_billing'), 'href' => route('pricing'), 'method' => 'get'];
        }
        if (in_array($status, [SubscriptionLifecycle::PAYMENT_PROCESSING, SubscriptionLifecycle::PAYMENT_FAILED], true)
            && $user->hasBillableStripeCustomer()) {
            return ['id' => 'manage', 'label' => __('billing.manage_billing'), 'href' => route('billing.portal'), 'method' => 'post'];
        }
        if ($purchased === 'free' || $effective === 'free' || $status === SubscriptionLifecycle::EXPIRED) {
            return ['id' => 'view_plans', 'label' => __('profile.view_plans'), 'href' => route('pricing'), 'method' => 'get'];
        }
        if ($effective === 'premium') {
            return ['id' => 'upgrade', 'label' => __('billing.upgrade_cta_plus'), 'href' => route('pricing'), 'method' => 'get'];
        }
        if ($user->hasBillableStripeCustomer()) {
            return ['id' => 'manage', 'label' => __('billing.manage_billing'), 'href' => route('billing.portal'), 'method' => 'post'];
        }

        return ['id' => 'view_plans', 'label' => __('profile.view_plans'), 'href' => route('pricing'), 'method' => 'get'];
    }

    private function formatDate(string $iso): string
    {
        return Carbon::parse($iso)->timezone(config('app.timezone'))->format('j M Y, H:i T');
    }
}
