<?php

namespace App\Enums;

enum AssignmentSuggestionIntent: string
{
    case Progression = 'progression';
    case Consolidation = 'consolidation';
    case TargetedRevision = 'targeted_revision';
    case FullSurahRevision = 'full_surah_revision';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
