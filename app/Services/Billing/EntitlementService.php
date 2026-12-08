<?php

namespace App\Services\Billing;

use App\Models\User;
use App\Services\UserAiReciteUsageService;
use App\Support\Billing\EntitlementCache;
use App\Support\Billing\PlanCatalog;
use Illuminate\Support\Facades\Log;

/**
 * Feature access for a user. The super-admin override is decided here,
 * before the stored subscription is read. Unknown features are denied.
 */
class EntitlementService
{
    public const SOURCE_SUPER_ADMIN = 'super_admin';

    public const SOURCE_UNRESTRICTED = 'unrestricted';

    public const SOURCE_PLAN = 'plan';

    public const SOURCE_DENIED = 'denied';

    public function __construct(
        private readonly PlanCatalog $catalog,
        private readonly SubscriptionService $subscriptions,
        private readonly UsageService $usage,
        private readonly EntitlementCache $cache,
        private readonly UserAiReciteUsageService $aiUsage,
    ) {}

    public function overridesSubscription(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function effectiveTier(User $user): string
    {
        if ($this->overridesSubscription($user) || $this->hostUnrestricted()) {
            return 'pro';
        }

        return $user->billingSubscriptionTier();
    }

    public function hasPremiumAccess(User $user): bool
    {
        if ($this->overridesSubscription($user) || $this->hostUnrestricted()) {
            return true;
        }

        $tier = $user->billingSubscriptionTier();

        return in_array($tier, ['premium', 'pro'], true) && $user->hasPaidAccess();
    }

    public function hasProAccess(User $user): bool
    {
        if ($this->overridesSubscription($user) || $this->hostUnrestricted()) {
            return true;
        }

        return $user->billingSubscriptionTier() === 'pro';
    }

    public function can(User $user, string $feature, ?string $audience = null): bool
    {
        return $this->decision($user, $feature, $audience)['allowed'];
    }

    /**
     * @return array{
     *     allowed: bool,
     *     feature: string,
     *     recognised: bool,
     *     unlimited: bool,
     *     limit: int|null,
     *     level: string|null,
     *     consumes_allowance: bool,
     *     upgrade_prompt: bool,
     *     source: string,
     *     plan: string,
     *     audience: string,
     *     version: int
     * }
     */
    public function decision(User $user, string $feature, ?string $audience = null): array
    {
        $audience = $this->subscriptions->resolveAudience($user, $audience);
        $billingPlan = $this->catalog->planKeyForTier($user->billingSubscriptionTier(), $audience);
        $parsed = $this->catalog->parse($feature);
        $version = $this->cache->version($user);

        if ($parsed === null) {
            $this->logDenied($user, $feature, $audience);

            return $this->row($feature, false, false, false, null, null, false, false, self::SOURCE_DENIED, $billingPlan, $audience, $version);
        }

        if ($this->overridesSubscription($user)) {
            $features = $this->catalog->unionOfAllPlans();

            return $this->grantedRow($feature, $parsed, $features, self::SOURCE_SUPER_ADMIN, $billingPlan, $audience, $version, false);
        }

        if ($this->hostUnrestricted()) {
            $features = $this->catalog->unionOfAllPlans();

            return $this->grantedRow($feature, $parsed, $features, self::SOURCE_UNRESTRICTED, $billingPlan, $audience, $version, false);
        }

        $features = $this->catalog->resolvedFeatures($billingPlan);
        if (! $this->catalog->grants($features, $feature)) {
            return $this->row(
                $feature,
                true,
                false,
                false,
                $this->limitFromFeatures($features, $parsed),
                $this->levelFromFeatures($features, $parsed),
                false,
                true,
                self::SOURCE_PLAN,
                $billingPlan,
                $audience,
                $version,
            );
        }

        $fromCatalog = $this->audiencePlanConfigured($audience);
        $limit = $this->meterLimit($user, $parsed, $features, $fromCatalog);
        $unlimited = $parsed['kind'] === 'meter' && $limit === null;
        if ($parsed['kind'] === 'meter' && $limit !== null && ! $this->meterRemaining($user, $parsed, $limit, $fromCatalog)) {
            return $this->row($feature, true, false, false, $limit, null, true, true, self::SOURCE_PLAN, $billingPlan, $audience, $version);
        }

        if ($parsed['kind'] === 'capacity') {
            $unlimited = $fromCatalog
                ? $this->catalog->featureValue($features, (string) $parsed['key']) === null
                : $this->capacityLimit($user, (string) $parsed['key']) === null;
        }

        return $this->row(
            $feature,
            true,
            true,
            $unlimited,
            $parsed['kind'] === 'meter' ? $limit : $this->limitFromFeatures($features, $parsed),
            $this->levelFromFeatures($features, $parsed),
            $parsed['kind'] === 'meter' && $limit !== null,
            false,
            self::SOURCE_PLAN,
            $billingPlan,
            $audience,
            $version,
        );
    }

    /**
     * Server payload for the signed-in shell. Quotas that change during the
     * day are not cached here; subscription changes bump the version.
     *
     * @return array<string, mixed>
     */
    public function snapshot(User $user, ?string $audience = null): array
    {
        $audience = $this->subscriptions->resolveAudience($user, $audience);
        $override = $this->overridesSubscription($user);
        $billingTier = $user->billingSubscriptionTier();
        $plan = $this->catalog->planKeyForTier($billingTier, $audience);
        $features = $override || $this->hostUnrestricted()
            ? $this->catalog->unionOfAllPlans()
            : $this->catalog->resolvedFeatures($plan);

        $tier = $override || $this->hostUnrestricted() ? 'pro' : $billingTier;
        $offlineAudio = ($features['offline_audio'] ?? false) === true;
        $offlineGraceUntil = $offlineAudio ? null : $this->offlineAudioGraceUntil($user);

        return [
            'audience' => $audience,
            'plan' => $plan,
            'tier' => $tier,
            'billing_tier' => $billingTier,
            'override' => $override ? self::SOURCE_SUPER_ADMIN : null,
            'upgrade_prompt' => ! $override && ! $this->hostUnrestricted() && $tier !== 'pro',
            'on_trial' => $override ? false : $this->subscriptions->onTrial($user),
            'expired' => $override ? false : $this->subscriptions->expired($user),
            'version' => $this->cache->version($user),
            'allowances' => [
                'ai_checks_per_day' => $this->publishedAllowance('ai_checks_per_day', 'ai_assessments_per_day', $features, $tier, $override, $audience),
                'saved_sessions' => $this->publishedAllowance('saved_sessions', 'saved_sessions', $features, $tier, $override, $audience),
                'ayah_searches_per_day' => $this->publishedAllowance('ayah_searches_per_day', 'find_ayah_per_day', $features, $tier, $override, $audience),
            ],
            'features' => [
                'memorisation' => $features['memorisation'] ?? 'essential',
                'translation' => ($features['translation'] ?? false) === true,
                'transliteration' => ($features['transliteration'] ?? false) === true,
                'word_by_word' => ($features['word_by_word'] ?? false) === true,
                'analytics' => $features['analytics'] ?? 'basic',
                'achievements' => $features['achievements'] ?? 'basic',
                'offline_audio' => $offlineAudio,
                'reports' => [
                    'basic_pdf' => ($features['reports_basic_pdf'] ?? false) === true,
                    'advanced_pdf' => ($features['reports_advanced_pdf'] ?? false) === true,
                    'csv' => ($features['reports_csv'] ?? false) === true,
                    'complete_progress' => ($features['reports_complete_progress'] ?? false) === true,
                    'achievements_all' => ($features['reports_achievements_all'] ?? false) === true,
                ],
            ],
            'offline_audio_grace_days' => $this->offlineAudioGraceDays(),
            'offline_audio_grace_until' => $offlineGraceUntil?->toIso8601String(),
            'offline_audio_playback' => $offlineAudio || $offlineGraceUntil !== null,
        ];
    }

    public function offlineAudioGraceDays(): int
    {
        return max(0, (int) config('billing.offline_audio_grace_days', 7));
    }

    /**
     * Playback of audio already saved on the device, after Premium Plus ends.
     * New downloads stay closed. Null means there is no grace window.
     */
    public function offlineAudioGraceUntil(User $user): ?\Illuminate\Support\Carbon
    {
        if ($this->can($user, 'offline_audio')) {
            return null;
        }

        $storedTier = strtolower(trim((string) ($user->subscription_tier ?? '')));
        if ($storedTier !== 'pro') {
            return null;
        }

        $ended = $user->subscription_current_period_ends_at;
        if (! $ended instanceof \DateTimeInterface) {
            return null;
        }

        $until = \Illuminate\Support\Carbon::parse($ended)->addDays($this->offlineAudioGraceDays());

        return $until->isFuture() ? $until : null;
    }

    /**
     * @param  array{kind: string, key: string, level: string|null, counter: string|null}  $parsed
     * @param  array<string, mixed>  $features
     * @return array<string, mixed>
     */
    private function grantedRow(string $feature, array $parsed, array $features, string $source, string $plan, string $audience, int $version, bool $consumes): array
    {
        if (! $this->catalog->grants($features, $feature)) {
            return $this->row($feature, true, false, false, null, null, false, false, self::SOURCE_DENIED, $plan, $audience, $version);
        }

        $limit = $parsed['kind'] === 'meter' ? null : $this->limitFromFeatures($features, $parsed);

        return $this->row(
            $feature,
            true,
            true,
            $parsed['kind'] === 'meter' || $parsed['kind'] === 'capacity',
            $limit,
            $this->levelFromFeatures($features, $parsed),
            $consumes,
            false,
            $source,
            $plan,
            $audience,
            $version,
        );
    }

    /**
     * @param  array{kind: string, key: string, level: string|null, counter: string|null}  $parsed
     * @param  array<string, mixed>  $features
     */
    private function meterLimit(User $user, array $parsed, array $features, bool $fromCatalog): ?int
    {
        if ($parsed['kind'] !== 'meter') {
            return null;
        }

        if ($fromCatalog) {
            return $this->catalogNumber($this->catalog->featureValue($features, (string) $parsed['key']));
        }

        if ($parsed['counter'] === 'ai_assessment') {
            return $this->aiUsage->resolvedDailyLimit($user);
        }

        if ($this->hasProAccess($user)) {
            return null;
        }

        $tier = $this->hasPremiumAccess($user) ? 'premium' : 'free';
        $value = $this->catalog->numericAllowance($tier, 'find_ayah_per_day');
        if ($value === null) {
            return null;
        }

        return $value > 0 ? $value : 0;
    }

    /**
     * @param  array{kind: string, key: string, level: string|null, counter: string|null}  $parsed
     */
    private function meterRemaining(User $user, array $parsed, int $limit, bool $fromCatalog): bool
    {
        if ($parsed['counter'] === 'ai_assessment' && ! $fromCatalog) {
            return $this->aiUsage->inspect($user)['allowed'] === true;
        }

        if ($parsed['counter'] === 'ai_assessment') {
            return $this->aiUsage->dailyCheckCount($user) < $limit;
        }

        $counter = (string) ($parsed['counter'] ?? $parsed['key']);

        return $this->usage->consumedToday($user, $counter) < $limit;
    }

    private function capacityLimit(User $user, string $key): ?int
    {
        if ($key !== 'saved_sessions') {
            return 0;
        }

        if ($this->hasProAccess($user)) {
            return null;
        }

        $tier = $this->hasPremiumAccess($user) ? 'premium' : 'free';
        $allowance = $this->catalog->numericAllowance($tier, 'saved_sessions');

        return $allowance === null ? null : $allowance;
    }

    /**
     * @param  array<string, mixed>  $features
     */
    private function publishedAllowance(string $featureKey, string $limitKey, array $features, string $tier, bool $override, string $audience): ?int
    {
        if ($override || $this->hostUnrestricted() || $tier === 'pro' || $this->audiencePlanConfigured($audience)) {
            if ($override || $this->hostUnrestricted() || $tier === 'pro') {
                return null;
            }

            return $this->catalogNumber($this->catalog->featureValue($features, $featureKey));
        }

        return $this->catalog->numericAllowance($tier === 'premium' ? 'premium' : 'free', $limitKey);
    }

    private function audiencePlanConfigured(string $audience): bool
    {
        $override = config('plans.audiences.'.$audience.'.plan');

        return is_string($override) && $override !== '' && is_array(config('plans.plans.'.$override));
    }

    private function catalogNumber(mixed $value): ?int
    {
        if ($value === null) {
            return null;
        }

        return max(0, (int) $value);
    }

    /**
     * @param  array<string, mixed>  $features
     * @param  array{kind: string, key: string, level: string|null, counter: string|null}  $parsed
     */
    private function limitFromFeatures(array $features, array $parsed): ?int
    {
        if (! in_array($parsed['kind'], ['meter', 'capacity'], true)) {
            return null;
        }

        $value = $this->catalog->featureValue($features, (string) $parsed['key']);
        if ($value === null) {
            return null;
        }

        return max(0, (int) $value);
    }

    /**
     * @param  array<string, mixed>  $features
     * @param  array{kind: string, key: string, level: string|null, counter: string|null}  $parsed
     */
    private function levelFromFeatures(array $features, array $parsed): ?string
    {
        if ($parsed['kind'] !== 'level') {
            return null;
        }

        $value = $features[$parsed['key']] ?? null;

        return is_string($value) ? $value : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(
        string $feature,
        bool $recognised,
        bool $allowed,
        bool $unlimited,
        ?int $limit,
        ?string $level,
        bool $consumes,
        bool $upgrade,
        string $source,
        string $plan,
        string $audience,
        int $version,
    ): array {
        return [
            'allowed' => $allowed,
            'feature' => $feature,
            'recognised' => $recognised,
            'unlimited' => $unlimited,
            'limit' => $limit,
            'level' => $level,
            'consumes_allowance' => $consumes,
            'upgrade_prompt' => $upgrade && $allowed === false,
            'source' => $source,
            'plan' => $plan,
            'audience' => $audience,
            'version' => $version,
        ];
    }

    private function hostUnrestricted(): bool
    {
        return (bool) config('mutqin.unrestricted_subscription');
    }

    private function logDenied(User $user, string $feature, string $audience): void
    {
        Log::notice('billing.entitlement.denied', [
            'user_id' => $user->id,
            'feature' => substr($feature, 0, 64),
            'audience' => $audience,
            'reason' => 'unrecognised',
        ]);
    }
}
