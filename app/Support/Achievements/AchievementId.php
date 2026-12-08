<?php

namespace App\Support\Achievements;

/** Stable achievement identifiers (never display names). */
final class AchievementId
{
    public const FIRST_STEPS = 'first_steps';

    public const CONSISTENT = 'consistent';

    public const REVISER = 'reviser';

    public const DEDICATED = 'dedicated';

    public const FOCUSED = 'focused';

    public const GROWING = 'growing';

    public const CHECKER = 'checker';

    public const MEMORISER = 'memoriser';

    public const EXPLORER = 'explorer';

    public const STEADFAST = 'steadfast';

    public const REVISION_FIRST = 'revision_first';

    public const AYAHS_10 = 'ayahs_10';

    public const AYAHS_50 = 'ayahs_50';

    public const AYAHS_100 = 'ayahs_100';

    public const AYAHS_500 = 'ayahs_500';

    public const SURAH_1 = 'surah_1';

    public const SURAH_5 = 'surah_5';

    public const SURAH_10 = 'surah_10';

    public const SURAH_20 = 'surah_20';

    public const REVISION_50 = 'revision_50';

    public const REVISION_100 = 'revision_100';

    public const CHECKS_20 = 'checks_20';

    public const CHECKS_50 = 'checks_50';

    public const CHECKS_100 = 'checks_100';

    /**
     * Known identifiers. Display order comes from the catalog, not this list.
     * New milestones are appended so older path helpers keep their previous order.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::FIRST_STEPS,
            self::CHECKER,
            self::CONSISTENT,
            self::MEMORISER,
            self::EXPLORER,
            self::DEDICATED,
            self::REVISER,
            self::GROWING,
            self::FOCUSED,
            self::STEADFAST,
            self::REVISION_FIRST,
            self::AYAHS_10,
            self::AYAHS_50,
            self::AYAHS_100,
            self::AYAHS_500,
            self::SURAH_1,
            self::SURAH_5,
            self::SURAH_10,
            self::SURAH_20,
            self::REVISION_50,
            self::REVISION_100,
            self::CHECKS_20,
            self::CHECKS_50,
            self::CHECKS_100,
        ];
    }

    public static function isKnown(string $id): bool
    {
        return in_array($id, self::all(), true);
    }
}
