<?php

namespace App\Support\Billing;

/**
 * Versioned catalogue lookups. Plans are never inferred from names or amounts.
 */
final class Catalogue
{
    public function version(): int
    {
        return max(1, (int) config('catalogue.version', 1));
    }

    /**
     * @return list<string>
     */
    public function plans(): array
    {
        $plans = config('catalogue.plans', ['free', 'premium', 'premium_plus']);

        return is_array($plans) ? array_values($plans) : ['free', 'premium', 'premium_plus'];
    }

    public function canonicalPlanForTier(?string $tier): string
    {
        $tier = strtolower(trim((string) $tier));
        $plan = config('catalogue.tier_plans.'.$tier);

        return is_string($plan) && $plan !== '' ? $plan : 'free';
    }

    public function tierForCanonicalPlan(?string $plan): string
    {
        $plan = strtolower(trim((string) $plan));
        $tier = config('catalogue.plan_tiers.'.$plan);

        return is_string($tier) && $tier !== '' ? $tier : 'free';
    }

    /**
     * @return array<string, mixed>|null
     */
    public function price(?string $priceId): ?array
    {
        $priceId = trim((string) $priceId);
        if ($priceId === '') {
            return null;
        }

        $indexed = config('catalogue.price_index.'.$priceId);
        if (is_array($indexed)) {
            return $indexed;
        }

        foreach (['live', 'test'] as $mode) {
            $row = config('catalogue.prices.'.$mode.'.'.$priceId);
            if (is_array($row)) {
                return $row;
            }
        }

        return $this->envPrice($priceId);
    }

    public function canonicalPlanForPrice(?string $priceId): ?string
    {
        $row = $this->price($priceId);
        if ($row === null) {
            return null;
        }

        $plan = $row['canonical_plan'] ?? null;

        return is_string($plan) && $plan !== '' ? $plan : null;
    }

    public function mappingStatus(?string $priceId): ?string
    {
        $row = $this->price($priceId);
        if ($row === null) {
            return null;
        }

        $status = $row['mapping'] ?? null;

        return is_string($status) ? $status : null;
    }

    public function isLifetimePrice(?string $priceId): bool
    {
        $row = $this->price($priceId);

        return is_array($row) && (($row['interval'] ?? null) === 'lifetime' || ($row['kind'] ?? null) === 'one_time');
    }

    public function legacyKeyForPrice(?string $priceId): ?string
    {
        $row = $this->price($priceId);
        $key = is_array($row) ? ($row['legacy_key'] ?? null) : null;

        return is_string($key) && $key !== '' ? $key : null;
    }

    public function higherPlan(string $left, string $right): string
    {
        $rank = ['free' => 0, 'premium' => 1, 'premium_plus' => 2];

        return ($rank[$left] ?? 0) >= ($rank[$right] ?? 0) ? $left : $right;
    }

    /**
     * Display payload for pricing and billing UI. Amounts come from the
     * catalogue matrix, never from frontend constants.
     *
     * @return array<string, mixed>
     */
    public function uiPayload(): array
    {
        $symbol = (string) config('billing.currency_symbol', '£');
        $plans = [];
        foreach ($this->plans() as $plan) {
            $row = $this->accessMatrix($plan);
            $month = (int) ($row['prices']['month'] ?? 0);
            $year = (int) ($row['prices']['year'] ?? 0);
            $plans[$plan] = [
                'id' => $plan,
                'name' => (string) ($row['name'] ?? $plan),
                'trial_days' => (int) ($row['trial_days'] ?? 0),
                'prices' => [
                    'month' => $this->priceDisplay($month, $symbol),
                    'year' => $this->priceDisplay($year, $symbol),
                ],
                'yearly_monthly_equivalent' => $this->priceDisplay($year > 0 ? (int) round($year / 12) : 0, $symbol),
                'features' => $this->resolvedFeatures($plan),
                'allowances' => [
                    'ai_checks_per_day' => $this->allowance($plan, 'ai_checks_per_day'),
                    'saved_sessions' => $this->allowance($plan, 'saved_sessions'),
                    'ayah_searches_per_day' => $this->allowance($plan, 'ayah_searches_per_day'),
                ],
            ];
        }

        $premiumMonth = (int) config('catalogue.access_matrix.premium.prices.month', 0);
        $premiumYear = (int) config('catalogue.access_matrix.premium.prices.year', 0);
        $plusMonth = (int) config('catalogue.access_matrix.premium_plus.prices.month', 0);
        $plusYear = (int) config('catalogue.access_matrix.premium_plus.prices.year', 0);

        return [
            'version' => $this->version(),
            'currency' => strtolower((string) config('billing.currency', 'gbp')),
            'currency_symbol' => $symbol,
            'annual_enabled' => (bool) config('billing.annual_billing_enabled'),
            'lifetime_enabled' => (bool) config('billing.lifetime_billing_enabled'),
            'annual_savings_percent' => $this->annualSavingsPercent($premiumMonth, $premiumYear),
            'plus_annual_savings_percent' => $this->annualSavingsPercent($plusMonth, $plusYear),
            'plans' => $plans,
            'reset' => [
                'timezone' => (string) config('catalogue.reset_timezone', 'UTC'),
                'daily_at' => (string) config('catalogue.daily_reset', '00:00'),
            ],
        ];
    }

    /**
     * @return array{pence: int, display: string, formatted: string}
     */
    public function priceDisplay(int $pence, ?string $symbol = null): array
    {
        $symbol ??= (string) config('billing.currency_symbol', '£');
        $display = number_format($pence / 100, $pence % 100 === 0 ? 0 : 2, '.', '');

        return [
            'pence' => $pence,
            'display' => $display,
            'formatted' => $symbol.$display,
        ];
    }

    public function annualSavingsPercent(int $monthlyPence, int $yearlyPence): int
    {
        $fullYear = $monthlyPence * 12;
        if ($fullYear <= 0 || $yearlyPence <= 0) {
            return 0;
        }

        return (int) round((1 - ($yearlyPence / $fullYear)) * 100);
    }

    /**
     * @return array<string, mixed>
     */
    public function accessMatrix(?string $plan = null): array
    {
        $matrix = config('catalogue.access_matrix', []);
        if (! is_array($matrix)) {
            return [];
        }

        if ($plan === null) {
            return $matrix;
        }

        $row = $matrix[$plan] ?? null;

        return is_array($row) ? $row : [];
    }

    /**
     * Resolved features for a canonical plan, including inherited rows.
     *
     * @return array<string, mixed>
     */
    public function resolvedFeatures(string $plan): array
    {
        $plan = strtolower(trim($plan));
        $row = $this->accessMatrix($plan);
        if ($row === []) {
            return [];
        }

        $parentKey = $row['inherits'] ?? null;
        $parent = is_string($parentKey) && $parentKey !== ''
            ? $this->resolvedFeatures($parentKey)
            : [];
        $own = is_array($row['features'] ?? null) ? $row['features'] : [];

        return array_replace($parent, $own);
    }

    /**
     * @return array{limit: int|null, unlimited: bool}
     */
    public function allowance(string $plan, string $key): array
    {
        $features = $this->resolvedFeatures($plan);
        if (! array_key_exists($key, $features)) {
            return ['limit' => 0, 'unlimited' => false];
        }

        $value = $features[$key];
        if ($value === null) {
            return ['limit' => null, 'unlimited' => true];
        }

        return ['limit' => max(0, (int) $value), 'unlimited' => false];
    }

    public function mappedCapability(string $control): ?string
    {
        $map = config('catalogue.feature_map.'.$control);

        return is_string($map) && $map !== '' ? $map : null;
    }

    /**
     * @return list<string>
     */
    public function upgradeTargets(string $capability, string $currentPlan): array
    {
        $row = config('catalogue.upgrade_targets.'.$capability.'.'.$currentPlan, []);

        return is_array($row) ? array_values(array_filter($row, 'is_string')) : [];
    }

    /**
     * Checkout and tests may override billing.plans.*.price_id. Those IDs are
     * accepted only when they match a configured checkout plan key.
     *
     * @return array<string, mixed>|null
     */
    private function envPrice(string $priceId): ?array
    {
        foreach (config('billing.plans', []) as $key => $plan) {
            if (! is_array($plan)) {
                continue;
            }
            $ids = array_filter([
                $plan['price_id'] ?? null,
                ...((array) ($plan['legacy_price_ids'] ?? [])),
            ]);
            if (! in_array($priceId, $ids, true)) {
                continue;
            }

            $canonical = match (true) {
                str_starts_with((string) $key, 'premium_plus') => 'premium_plus',
                str_starts_with((string) $key, 'legacy_premium') => 'premium_plus',
                str_starts_with((string) $key, 'premium') => 'premium',
                default => null,
            };

            return [
                'mode' => 'configured',
                'currency' => strtolower((string) config('billing.currency', 'gbp')),
                'interval' => (string) ($plan['interval'] ?? 'month'),
                'canonical_plan' => $canonical,
                'legacy_key' => (string) $key,
                'status' => ! empty($plan['purchasable']) ? 'active' : 'inactive',
                'kind' => (string) ($plan['price_type'] ?? 'recurring'),
                'mapping' => $canonical === null ? 'unresolved_tier' : 'configured_checkout',
            ];
        }

        return null;
    }
}
