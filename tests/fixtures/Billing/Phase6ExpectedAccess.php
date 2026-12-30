<?php

/**
 * Independent expected access for Phase 6. These values are written from the
 * revised Phase 3.5 policy, not read from config/catalogue.php.
 *
 * Policy revision: Phase 3.5 matrix + catalogue 2 + HEAD c86f3759,
 * expanded to the granular capability list used by Phase 5 compare copy.
 */
return [
    'policy_revision' => 'phase-3.5-catalogue-2-head-c86f3759',
    'prices' => [
        'premium_monthly_pence' => 299,
        'premium_yearly_pence' => 2691,
        'premium_plus_monthly_pence' => 499,
        'premium_plus_yearly_pence' => 4491,
        'live' => [
            'premium_monthly' => 'price_1UZsO6GnjnR8GCMXSV6BF8Ql',
            'premium_yearly' => 'price_1UZslNGnjnR8GCMX8laCHfmS',
            'premium_plus_monthly' => 'price_1UkS0BGnjnR8GCMXaOcWCS45',
            'premium_plus_yearly' => 'price_1UkS0CGnjnR8GCMXpTTT8jqy',
            'lifetime' => 'price_1UZslOGnjnR8GCMXZhXOb4X6',
            'legacy_premium_monthly' => 'price_1UY4m2GnjnR8GCMXwdZmzBoU',
            'legacy_premium_yearly' => 'price_1UY4m3GnjnR8GCMXVLwuQOx4',
            'legacy_pro_monthly' => 'price_1UY4m0GnjnR8GCMXlzedCo7N',
            'legacy_pro_yearly' => 'price_1UY4m1GnjnR8GCMXeNk1veNH',
        ],
        'sandbox' => [
            'premium_monthly' => 'price_1UsBibKHwZ9fhmRp6VtMLyKK',
            'premium_yearly' => 'price_1UsBibKHwZ9fhmRpfRtd6Fbw',
            'premium_plus_monthly' => 'price_1UsBicKHwZ9fhmRpNuEKvimW',
            'premium_plus_yearly' => 'price_1UsBicKHwZ9fhmRpZMO8yN9a',
        ],
    ],
    'allowances' => [
        'free' => ['ai_checks_per_day' => 5, 'ayah_searches_per_day' => 5, 'saved_sessions' => 5],
        'premium' => ['ai_checks_per_day' => 20, 'ayah_searches_per_day' => 10, 'saved_sessions' => 10],
        'premium_plus' => ['ai_checks_per_day' => null, 'ayah_searches_per_day' => null, 'saved_sessions' => null],
    ],
    'booleans' => [
        'complete_hide_reveal' => ['free' => true, 'premium' => true, 'premium_plus' => true],
        'ordinary_playback' => ['free' => true, 'premium' => true, 'premium_plus' => true],
        'own_recording_playback' => ['free' => true, 'premium' => true, 'premium_plus' => true],
        'correction_highlights' => ['free' => true, 'premium' => true, 'premium_plus' => true],
        'assessment_history' => ['free' => true, 'premium' => true, 'premium_plus' => true],
        'translation' => ['free' => true, 'premium' => true, 'premium_plus' => true],
        'transliteration' => ['free' => true, 'premium' => true, 'premium_plus' => true],
        'focus_mode' => ['free' => true, 'premium' => true, 'premium_plus' => true],
        'talqin_mode' => ['free' => true, 'premium' => true, 'premium_plus' => true],
        'blur_progressive_hiding' => ['free' => false, 'premium' => true, 'premium_plus' => true],
        'word_reveal_masking' => ['free' => false, 'premium' => true, 'premium_plus' => true],
        'memory_word_cues' => ['free' => false, 'premium' => true, 'premium_plus' => true],
        'join_ayahs' => ['free' => false, 'premium' => true, 'premium_plus' => true],
        'analytics.advanced' => ['free' => false, 'premium' => true, 'premium_plus' => true],
        'attempt_comparisons' => ['free' => false, 'premium' => true, 'premium_plus' => true],
        'weak_ayahs' => ['free' => false, 'premium' => true, 'premium_plus' => true],
        'analytics_exports' => ['free' => false, 'premium' => true, 'premium_plus' => true],
        'word_by_word' => ['free' => false, 'premium' => true, 'premium_plus' => true],
        'offline_audio' => ['free' => false, 'premium' => false, 'premium_plus' => true],
        'reports.basic_pdf' => ['free' => true, 'premium' => true, 'premium_plus' => true],
        'achievements.all' => ['free' => false, 'premium' => false, 'premium_plus' => true],
        'practice_plan_retest' => ['free' => false, 'premium' => false, 'premium_plus' => true],
    ],
    'not_implemented' => [
        'privacy_export',
    ],
    'unclassified' => [
        'session_voice_assistant',
        'ai_recall_mode',
    ],
    'exceptions' => [
        'lifetime' => 'Preserve stored lifetime grant. Do not convert to a recurring subscription.',
        'legacy_premium_prices' => 'Inactive £9.99/£17.99 keep the existing Premium Plus contract.',
        'unresolved_legacy_pro' => 'Inactive £5.99/£53.91 and live lifetime keep stored tier.',
        'classroom' => 'Classroom assigned AI uses the teacher allowance, not personal Plus.',
        'complimentary' => 'Complimentary and beta grants survive paid expiry until their own clock.',
    ],
];
