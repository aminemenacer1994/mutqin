<?php

namespace App\Support;

use App\Models\TeacherAssignment;
use App\Models\TeacherAssignmentRecipient;

/**
 * Maps assignment activity and hifz stage to performance category buckets.
 * Homework tracks include generic hifz; formal reports fold that into sabaq.
 */
final class PerformanceCategoryResolver
{
    /** @var list<string> */
    public const REPORT_CATEGORY_KEYS = ['sabaq', 'sabqi', 'manzil', 'nazra', 'tajweed', 'memorisation'];

    public static function homeworkTrack(?string $activity, ?string $hifzCategory): ?string
    {
        return HomeworkTrack::resolve($activity, $hifzCategory);
    }

    public static function forReport(?string $activity, ?string $hifzCategory): ?string
    {
        $track = self::homeworkTrack($activity, $hifzCategory);
        if ($track === null) {
            return null;
        }
        if ($track === 'hifz') {
            return 'sabaq';
        }
        if (in_array($track, self::REPORT_CATEGORY_KEYS, true)) {
            return $track;
        }

        return null;
    }

    public static function forRecipient(TeacherAssignmentRecipient $recipient): ?string
    {
        $assignment = $recipient->assignment;
        if (! $assignment instanceof TeacherAssignment) {
            return null;
        }

        return self::forReport(
            (string) ($assignment->activity ?? ''),
            (string) ($assignment->hifz_category ?? ''),
        );
    }

    public static function isRevisionActivity(?string $activity, ?string $hifzCategory): bool
    {
        $track = self::homeworkTrack($activity, $hifzCategory);

        return HomeworkTrack::isRevision($activity, $track);
    }
}