<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/** A letter inside a word, taken from its Arabic spelling rather than a Mushaf glyph. */
final class MushafLetterMark
{
    /**
     * @param  array<string, mixed>  $input
     * @return array{letter_index: int|null, letter_text: string|null}
     */
    public static function fromInput(array $input, string $granularity): array
    {
        $missing = ! array_key_exists('letter_index', $input)
            || $input['letter_index'] === ''
            || $input['letter_index'] === null;
        if ($granularity !== 'word' || $missing) {
            return ['letter_index' => null, 'letter_text' => null];
        }

        $index = (int) $input['letter_index'];
        $text = trim((string) ($input['letter_text'] ?? ''));
        if ($index < 0 || $index > 40 || $text === '' || mb_strlen($text) > 16) {
            throw ValidationException::withMessages([
                'letter_index' => 'Choose a letter from the word, or mark the whole word.',
            ]);
        }

        return ['letter_index' => $index, 'letter_text' => $text];
    }
}
