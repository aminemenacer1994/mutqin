<?php

namespace App\Enums;

enum MushafAnnotationCategory: string
{
    case MissingWord = 'missing_word';
    case SubstitutedWord = 'substituted_word';
    case ExtraWord = 'extra_word';
    case RepeatedWord = 'repeated_word';
    case AyahTransition = 'ayah_transition';
    case Memorisation = 'memorisation';
    case Tajweed = 'tajweed';
    case Makharij = 'makharij';
    case Pronunciation = 'pronunciation';
    case Hesitation = 'hesitation';
    case Fluency = 'fluency';
    case Other = 'other';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }
}