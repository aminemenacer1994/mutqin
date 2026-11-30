<?php

namespace App\Support;

/**
 * One track for Sabaq, Sabqi, Manzil, Hifz, Nazra and Tajweed.
 * Revision follows the hifz stage when one is stored.
 */
final class HomeworkTrack
{
    /** @var list<string> */
    public const TRACKS = ['sabaq', 'sabqi', 'manzil', 'hifz', 'nazra', 'tajweed'];

    public static function resolve(?string $activity, ?string $hifzCategory): ?string
    {
        $activity = strtolower(trim((string) $activity));
        $stage = strtolower(trim((string) $hifzCategory));

        if ($activity === 'nazra') {
            return 'nazra';
        }
        if ($activity === 'tajweed') {
            return 'tajweed';
        }
        if ($activity === 'hifz' || $activity === 'examination') {
            return in_array($stage, ['sabaq', 'sabqi', 'manzil'], true) ? $stage : 'hifz';
        }
        if (in_array($activity, ['sabaq', 'sabqi', 'manzil'], true)) {
            return $activity;
        }
        if ($activity === 'revision') {
            if ($stage === 'manzil') {
                return 'manzil';
            }
            if ($stage === 'sabaq') {
                return 'sabaq';
            }

            return 'sabqi';
        }
        if (in_array($stage, self::TRACKS, true)) {
            return $stage;
        }

        return null;
    }

    public static function isRevision(?string $activity, ?string $track): bool
    {
        $activity = strtolower(trim((string) $activity));

        return $activity === 'revision' || in_array($track, ['sabqi', 'manzil'], true);
    }
}
