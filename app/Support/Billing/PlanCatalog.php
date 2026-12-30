<?php

namespace App\Support\Billing;

/**
 * Reads the subscription catalog. Numeric daily and capacity allowances are
 * served from billing.limits so existing environment overrides and tests keep
 * working. Those limits are filled from this catalog when configuration loads.
 */
final class PlanCatalog
{
    /**
     * @return array<string, mixed>
     */
    public function resolvedFeatures(string $planKey): array
    {
        $planKey = strtolower(trim($planKey));
        $catalogueFeatures = app(Catalogue::class)->resolvedFeatures($planKey);
        if ($catalogueFeatures !== []) {
            return $catalogueFeatures;
        }

        $plan = config("plans.plans.$planKey");
        if (! is_array($plan)) {
            return [];
        }

        $parentKey = $plan['inherits'] ?? null;
        $parent = is_string($parentKey) && $parentKey !== ''
            ? $this->resolvedFeatures($parentKey)
            : [];

        $own = is_array($plan['features'] ?? null) ? $plan['features'] : [];

        return array_replace($parent, $own);
    }

    /**
     * Widest entitlement across every catalog plan. Used for the super-admin
     * override so a feature added to the catalog is granted without a new branch.
     *
     * @return array<string, mixed>
     */
    public function unionOfAllPlans(): array
    {
        $merged = [];
        $plans = config('plans.plans', []);
        if (! is_array($plans)) {
            return $merged;
        }

        foreach (array_keys($plans) as $planKey) {
            $merged = $this->mergeWider($merged, $this->resolvedFeatures((string) $planKey));
        }

        return $merged;
    }

    public function planKeyForTier(string $tier, string $audience = 'individual'): string
    {
        $tier = strtolower(trim($tier));
        $base = (string) (config("plans.tier_plans.$tier") ?: 'free');
        if (! is_array(config("plans.plans.$base"))) {
            $base = 'free';
        }

        $audience = strtolower(trim($audience));
        $override = config("plans.audiences.$audience.plan");
        if (is_string($override) && $override !== '' && is_array(config("plans.plans.$override"))) {
            return $override;
        }

        return $base;
    }

    public function trialDays(string $planKey): int
    {
        return max(0, (int) config("plans.plans.$planKey.trial_days", 0));
    }

    /**
     * @return int|null null means unlimited
     */
    public function numericAllowance(string $tier, string $limitKey): ?int
    {
        $tier = strtolower(trim($tier));
        $path = "billing.limits.$tier.$limitKey";
        if (! config()->has($path)) {
            return null;
        }

        $value = config($path);
        if ($value === null) {
            return null;
        }

        return max(0, (int) $value);
    }

    public function recognises(string $feature): bool
    {
        return $this->parse($feature) !== null;
    }

    /**
     * @param  array<string, mixed>  $features
     */
    public function grants(array $features, string $feature): bool
    {
        $parsed = $this->parse($feature);
        if ($parsed === null) {
            return false;
        }

        $value = $this->featureValue($features, (string) $parsed['key']);

        return match ($parsed['kind']) {
            'core' => true,
            'boolean' => $value === true,
            'meter', 'capacity' => $this->allowanceOpen($value),
            'level' => $this->meetsLevel($features, (string) $parsed['key'], (string) $parsed['level']),
            default => false,
        };
    }

    /**
     * @param  array<string, mixed>  $features
     */
    public function meetsLevel(array $features, string $dimension, string $required): bool
    {
        $actual = $features[$dimension] ?? null;
        if (! is_string($actual) || $actual === '') {
            return false;
        }

        $actualRank = $this->levelRank($dimension, $actual);
        $requiredRank = $this->levelRank($dimension, $required);

        return $actualRank > 0 && $requiredRank > 0 && $actualRank >= $requiredRank;
    }

    /**
     * @return array{kind: string, key: string, level: string|null, counter: string|null}|null
     */
    public function parse(string $feature): ?array
    {
        $feature = strtolower(trim($feature));
        if ($feature === '') {
            return null;
        }

        $core = [
            'mushaf',
            'revision',
            'basic_progress',
            'mushaf_reading',
            'ordinary_playback',
            'ayah_range_repeat',
            'complete_hide_reveal',
            'own_attempt_results',
            'correction_highlights',
            'own_recording_playback',
            'basic_counters',
            'assessment_history',
            'surah_ayah_range_selection',
            'start_pause_resume',
            'reciter_selection',
            'playback_speed',
            'wording_match_score',
            'passage_date',
            'immediate_ai_highlights',
            'practice_time',
            'distinct_ayahs_practised',
            'practice_days_streak',
            'latest_score',
            'assessment_history_filters',
        ];
        if (in_array($feature, $core, true)) {
            return ['kind' => 'core', 'key' => $feature, 'level' => null, 'counter' => null];
        }

        $aliases = [
            'ai_assessment' => ['kind' => 'meter', 'key' => 'ai_checks_per_day', 'counter' => 'ai_assessment'],
            'ai_checks_per_day' => ['kind' => 'meter', 'key' => 'ai_checks_per_day', 'counter' => 'ai_assessment'],
            'find_ayah' => ['kind' => 'meter', 'key' => 'ayah_searches_per_day', 'counter' => 'find_ayah'],
            'ayah_searches_per_day' => ['kind' => 'meter', 'key' => 'ayah_searches_per_day', 'counter' => 'find_ayah'],
            'saved_sessions' => ['kind' => 'capacity', 'key' => 'saved_sessions', 'counter' => null],
            'translation' => ['kind' => 'boolean', 'key' => 'translation', 'counter' => null],
            'transliteration' => ['kind' => 'boolean', 'key' => 'transliteration', 'counter' => null],
            'word_by_word' => ['kind' => 'boolean', 'key' => 'word_by_word', 'counter' => null],
            'offline_audio' => ['kind' => 'boolean', 'key' => 'offline_audio', 'counter' => null],
            'premium_tools' => ['kind' => 'boolean', 'key' => 'word_by_word', 'counter' => null],
            'pro_tools' => ['kind' => 'boolean', 'key' => 'offline_audio', 'counter' => null],
            'memorisation' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'essential', 'counter' => null],
            'memorisation.essential' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'essential', 'counter' => null],
            'analytics' => ['kind' => 'level', 'key' => 'analytics', 'level' => 'basic', 'counter' => null],
            'achievements' => ['kind' => 'level', 'key' => 'achievements', 'level' => 'basic', 'counter' => null],
            'weak_ayah_insights' => ['kind' => 'boolean', 'key' => 'weak_ayahs', 'counter' => null],
            'weak_ayahs' => ['kind' => 'boolean', 'key' => 'weak_ayahs', 'counter' => null],
            'memorisation.advanced' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'advanced', 'counter' => null],
            'analytics.advanced' => ['kind' => 'level', 'key' => 'analytics', 'level' => 'advanced', 'counter' => null],
            'analytics.basic' => ['kind' => 'level', 'key' => 'analytics', 'level' => 'basic', 'counter' => null],
            'achievements.all' => ['kind' => 'level', 'key' => 'achievements', 'level' => 'all', 'counter' => null],
            'achievements.basic' => ['kind' => 'level', 'key' => 'achievements', 'level' => 'basic', 'counter' => null],
            'reports.basic_pdf' => ['kind' => 'boolean', 'key' => 'reports_basic_pdf', 'counter' => null],
            'reports.advanced_pdf' => ['kind' => 'boolean', 'key' => 'reports_advanced_pdf', 'counter' => null],
            'reports.csv' => ['kind' => 'boolean', 'key' => 'reports_csv', 'counter' => null],
            'reports.complete_progress' => ['kind' => 'boolean', 'key' => 'reports_complete_progress', 'counter' => null],
            'reports.achievements_all' => ['kind' => 'boolean', 'key' => 'reports_achievements_all', 'counter' => null],
            'hifz_plan_write' => ['kind' => 'boolean', 'key' => 'hifz_plan_write', 'counter' => null],
            'adaptive_assessment' => ['kind' => 'boolean', 'key' => 'adaptive_assessment', 'counter' => null],
            'practice_plan_retest' => ['kind' => 'boolean', 'key' => 'practice_plan_retest', 'counter' => null],
            'focus_mode' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'essential', 'counter' => null],
            'talqin_mode' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'essential', 'counter' => null],
            'blur_progressive_hiding' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'advanced', 'counter' => null],
            'partial_hiding' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'advanced', 'counter' => null],
            'word_reveal_masking' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'advanced', 'counter' => null],
            'join_ayahs' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'advanced', 'counter' => null],
            'memory_word_highlight' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'advanced', 'counter' => null],
            'memory_word_cues' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'advanced', 'counter' => null],
            'attempt_comparisons' => ['kind' => 'level', 'key' => 'analytics', 'level' => 'advanced', 'counter' => null],
            'analytics_exports' => ['kind' => 'boolean', 'key' => 'reports_advanced_pdf', 'counter' => null],
            'offline_audio_download' => ['kind' => 'boolean', 'key' => 'offline_audio', 'counter' => null],
            'adjustable_hidden_proportion' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'advanced', 'counter' => null],
            'selective_masking' => ['kind' => 'level', 'key' => 'memorisation', 'level' => 'advanced', 'counter' => null],
            'score_activity_charts' => ['kind' => 'level', 'key' => 'analytics', 'level' => 'advanced', 'counter' => null],
            'averages_period_changes' => ['kind' => 'level', 'key' => 'analytics', 'level' => 'advanced', 'counter' => null],
            'aggregate_surah_ayah_performance' => ['kind' => 'level', 'key' => 'analytics', 'level' => 'advanced', 'counter' => null],
            'word_deviation_patterns' => ['kind' => 'level', 'key' => 'analytics', 'level' => 'advanced', 'counter' => null],
            'revision_suggestions' => ['kind' => 'level', 'key' => 'analytics', 'level' => 'advanced', 'counter' => null],
            'analytics_reports' => ['kind' => 'level', 'key' => 'analytics', 'level' => 'advanced', 'counter' => null],
        ];

        if (! isset($aliases[$feature])) {
            $mapped = config('catalogue.feature_map.'.$feature);
            if (is_string($mapped) && $mapped !== '' && $mapped !== $feature) {
                return $this->parse($mapped);
            }

            return null;
        }

        return [
            'kind' => $aliases[$feature]['kind'],
            'key' => $aliases[$feature]['key'],
            'level' => $aliases[$feature]['level'] ?? null,
            'counter' => $aliases[$feature]['counter'] ?? null,
        ];
    }

    public function levelRank(string $dimension, string $level): int
    {
        return (int) config('plans.levels.'.$dimension.'.'.strtolower($level), 0);
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function mergeWider(array $base, array $extra): array
    {
        foreach ($extra as $key => $value) {
            if (! array_key_exists($key, $base)) {
                $base[$key] = $value;

                continue;
            }

            $base[$key] = $this->widerValue((string) $key, $base[$key], $value);
        }

        return $base;
    }

    private function widerValue(string $key, mixed $current, mixed $incoming): mixed
    {
        if (is_bool($current) || is_bool($incoming)) {
            return $current === true || $incoming === true;
        }

        if ($this->isUnlimited($current) || $this->isUnlimited($incoming)) {
            return null;
        }

        if (is_int($current) || is_int($incoming) || is_float($current) || is_float($incoming)) {
            return max((int) $current, (int) $incoming);
        }

        if (is_string($current) && is_string($incoming)) {
            $currentRank = $this->levelRank($key, $current);
            $incomingRank = $this->levelRank($key, $incoming);
            if ($currentRank > 0 || $incomingRank > 0) {
                return $incomingRank > $currentRank ? $incoming : $current;
            }
        }

        return $incoming;
    }

    /**
     * Null is a stored unlimited allowance. The null coalescing operator treats
     * that as missing, so callers must use this helper.
     */
    public function featureValue(array $features, string $key, mixed $default = 0): mixed
    {
        return array_key_exists($key, $features) ? $features[$key] : $default;
    }

    private function allowanceOpen(mixed $value): bool
    {
        return $this->isUnlimited($value) || (int) $value > 0;
    }

    private function isUnlimited(mixed $value): bool
    {
        return $value === null;
    }
}
