<?php

namespace App\Support\Quran;

use App\Support\QuranMetadata;

/**
 * Resolves a surah from its number or from the English, translated, transliterated,
 * and Arabic names already stored in Qur'an metadata. Unknown names are not guessed.
 */
final class SurahNameResolver
{
    /**
     * Spellings teachers already use that the canonical metadata string does not contain.
     *
     * @var array<int, list<string>>
     */
    private const EXTRA_LATIN = [
        1 => ['fatiha', 'fatihah', 'fatihat', 'fateha', 'al fatiha'],
        2 => ['baqara', 'baqarah', 'bakara'],
        3 => ['imran', 'aal imran', 'ali imran', 'al imran'],
        9 => ['tawba', 'tawbah', 'tauba'],
        12 => ['yusuf', 'yusif'],
        18 => ['kahf', 'kahfi'],
        36 => ['yasin', 'yaseen', 'ya seen', 'ya sin', 'yassin'],
        55 => ['rahman', 'rahmaan', 'rehman'],
        67 => ['mulk'],
        112 => ['ikhlas', 'ikhlaas'],
        113 => ['falaq'],
        114 => ['nas', 'naas'],
    ];

    /** @var array<string, list<int>>|null */
    private ?array $index = null;

    /**
     * @return array{number: int|null, name: string|null, ambiguous: list<int>}
     */
    public function resolve(string $input): array
    {
        $empty = ['number' => null, 'name' => null, 'ambiguous' => []];
        $folded = $this->fold($input);
        $folded = $this->stripLabel($folded);
        if ($folded === '') {
            return $empty;
        }

        if (preg_match('/^\d+$/', $folded) === 1) {
            $number = (int) $folded;
            if ($number < 1 || $number > 114) {
                return $empty;
            }

            return [
                'number' => $number,
                'name' => QuranMetadata::name($number),
                'ambiguous' => [],
            ];
        }

        $matches = $this->index()[$folded] ?? [];
        if (count($matches) === 1) {
            $number = $matches[0];

            return [
                'number' => $number,
                'name' => QuranMetadata::name($number),
                'ambiguous' => [],
            ];
        }
        if (count($matches) > 1) {
            return ['number' => null, 'name' => null, 'ambiguous' => $matches];
        }

        return $empty;
    }

    /**
     * @return array<string, list<int>>
     */
    private function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $index = [];
        for ($number = 1; $number <= 114; $number++) {
            foreach ([
                QuranMetadata::name($number),
                QuranMetadata::translatedName($number),
                QuranMetadata::arabicName($number),
                (string) $number,
            ] as $label) {
                $this->add($index, $label, $number);
            }
            $arabic = QuranMetadata::arabicName($number);
            if (is_string($arabic)) {
                $bare = preg_replace('/^ال/u', '', $this->fold($arabic)) ?? '';
                $this->add($index, $bare, $number);
            }
            foreach (self::EXTRA_LATIN[$number] ?? [] as $alias) {
                $this->add($index, $alias, $number);
            }
        }

        $this->index = $index;

        return $index;
    }

    /**
     * @param  array<string, list<int>>  $index
     */
    private function add(array &$index, ?string $label, int $number): void
    {
        $key = $this->stripLabel($this->fold((string) $label));
        if ($key === '') {
            return;
        }
        $index[$key] ??= [];
        if (! in_array($number, $index[$key], true)) {
            $index[$key][] = $number;
        }

        $stripped = preg_replace('/^(al|ar|as|ash|at|an|ad|adh|az)\s+/', '', $key) ?? $key;
        if ($stripped !== '' && $stripped !== $key) {
            $existing = $index[$stripped] ?? [];
            if ($existing === [] || $existing === [$number]) {
                $index[$stripped] = [$number];
            }
        }
    }

    private function stripLabel(string $value): string
    {
        $previous = '';
        while ($value !== $previous) {
            $previous = $value;
            $value = preg_replace('/^(surah|surat|sura|chapter|سورة|سوره)\s*/u', '', $value) ?? $value;
        }

        return trim($value);
    }

    private function fold(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $value) ?? $value;
        $value = str_replace(['أ', 'إ', 'آ', 'ٱ'], 'ا', $value);
        $value = str_replace(['ة'], 'ه', $value);
        $value = str_replace(['ى'], 'ي', $value);
        $value = mb_strtolower($value, 'UTF-8');
        $value = str_replace(["'", '’', '`', 'ʿ', 'ʾ', '-', '_', '.', '·'], ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }
}
