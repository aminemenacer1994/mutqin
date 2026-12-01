<?php

namespace App\Support;

/**
 * Helpers for printable weekly student reports (Dompdf + UTF-8).
 */
final class ReportPdfText
{
    public static function containsArabic(string $text): bool
    {
        return (bool) preg_match('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{08A0}-\x{08FF}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $text);
    }

    public static function markArabic(string $text): string
    {
        if ($text === '' || ! self::containsArabic($text)) {
            return e($text);
        }

        $escaped = e($text);

        return '<span class="ar" dir="rtl">'.$escaped.'</span>';
    }

    public static function formatDate(?string $iso, string $fallback = ''): string
    {
        if ($iso === null || trim($iso) === '') {
            return $fallback;
        }

        $formatted = AppDateTime::formatDisplayDate($iso);
        if ($formatted === '') {
            return $fallback;
        }

        return $formatted;
    }
}