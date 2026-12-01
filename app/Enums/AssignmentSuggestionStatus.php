<?php

namespace App\Enums;

enum AssignmentSuggestionStatus: string
{
    case Suggested = 'suggested';
    case Dismissed = 'dismissed';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
