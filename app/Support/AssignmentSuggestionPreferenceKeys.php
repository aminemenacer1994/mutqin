<?php

namespace App\Support;

/** Allowed personalised smart-suggestion preference keys. */
final class AssignmentSuggestionPreferenceKeys
{
    public const ENABLED = 'enabled';

    public const MEMORISATION_REPETITIONS = 'memorisation_repetitions';

    public const REVISION_REPETITIONS = 'revision_repetitions';

    public const LEARNING_PACE = 'learning_pace';

    public const REVISION_FREQUENCY = 'revision_frequency';

    public const SURAH_PROGRESSION = 'surah_progression';

    public const ADAPT_TO_PERFORMANCE = 'adapt_to_performance';

    public const LEARNING_PACES = ['slow', 'steady', 'fast'];

    public const REVISION_FREQUENCIES = ['low', 'normal', 'high'];

    public const SURAH_PROGRESSIONS = ['learning_plan', 'quran_path'];

    /**
     * @return list<string>
     */
    public static function patchable(): array
    {
        return [
            self::ENABLED,
            self::MEMORISATION_REPETITIONS,
            self::REVISION_REPETITIONS,
            self::LEARNING_PACE,
            self::REVISION_FREQUENCY,
            self::SURAH_PROGRESSION,
            self::ADAPT_TO_PERFORMANCE,
        ];
    }
}