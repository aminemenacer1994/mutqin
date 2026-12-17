<?php

namespace App\Enums;

enum TeacherHomeworkProgressStatus: string
{
    case Improving = 'improving';
    case OnTrack = 'on_track';
    case RequiresSupport = 'requires_support';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }
}