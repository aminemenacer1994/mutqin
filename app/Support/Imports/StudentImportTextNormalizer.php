<?php

namespace App\Support\Imports;

/**
 * Shared UTF-8 / BOM / whitespace normalisation for import file contents.
 */
final class StudentImportTextNormalizer
{
    /**
     * @param  list<string>|null  $encodings
     */
    public static function toUtf8(string $contents, ?array $encodings = null): array
    {
        $encodings ??= ['UTF-8', 'UTF-16', 'UTF-16LE', 'UTF-16BE', 'ISO-8859-6', 'ISO-8859-1', 'Windows-1252'];
        $encoding = mb_detect_encoding($contents, $encodings, true) ?: 'UTF-8';

        if ($encoding !== 'UTF-8') {
            $converted = mb_convert_encoding($contents, 'UTF-8', $encoding);
            if ($converted !== false) {
                $contents = $converted;
            }
        }

        $contents = self::stripBom($contents);

        return [$contents, $encoding];
    }

    public static function stripBom(string $contents): string
    {
        return preg_replace("/^\xEF\xBB\xBF/", '', $contents) ?? $contents;
    }

    public static function normalizeEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $email = trim($email);
        $email = preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{FEFF}]/u', '', $email) ?? $email;
        $email = trim($email);

        if ($email === '') {
            return null;
        }

        return mb_strtolower($email, 'UTF-8');
    }

    public static function isMarkdownSeparatorRow(array $cells): bool
    {
        if ($cells === []) {
            return false;
        }

        foreach ($cells as $cell) {
            $value = trim((string) $cell);
            if ($value === '') {
                continue;
            }
            if (! preg_match('/^:?-{3,}:?$/', $value)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $cells
     * @return list<string>
     */
    public static function trimPipeTableCells(array $cells): array
    {
        if ($cells !== [] && trim((string) $cells[0]) === '') {
            array_shift($cells);
        }
        if ($cells !== [] && trim((string) $cells[array_key_last($cells)]) === '') {
            array_pop($cells);
        }

        return array_map(static fn ($cell) => trim((string) $cell), $cells);
    }
}
