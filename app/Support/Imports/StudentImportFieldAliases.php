<?php

namespace App\Support\Imports;

/**
 * Maps heterogeneous headers (including Arabic) onto canonical import fields.
 */
final class StudentImportFieldAliases
{
    /**
     * @var array<string, list<string>>
     */
    private const ALIASES = [
        'email' => [
            'email', 'e-mail', 'e_mail', 'mail', 'student email', 'student_email',
            'بريد', 'البريد', 'البريد الإلكتروني', 'بريد الطالب', 'ايميل', 'إيميل',
        ],
        'name' => [
            'name', 'student', 'student name', 'student_name', 'full name', 'full_name',
            'learner', 'pupil',
            'الاسم', 'اسم', 'اسم الطالب', 'الطالب', 'الاسم الكامل',
        ],
        'first_name' => [
            'first name', 'first_name', 'given name', 'given_name',
            'الاسم الأول', 'الاسم الاول',
        ],
        'last_name' => [
            'last name', 'last_name', 'family name', 'family_name', 'surname',
            'اسم العائلة', 'اللقب', 'اسم الأب',
        ],
        'name_ar' => [
            'arabic name', 'name_ar', 'name ar', 'arabic_name',
            'الاسم بالعربية', 'الاسم العربي', 'الاسم بالعربي',
        ],
        'parent_email' => [
            'parent email', 'parent_email', 'guardian email', 'guardian_email',
            'parent', 'guardian', 'ولي الأمر', 'ولي الامر', 'بريد ولي الأمر',
        ],
        'phone' => [
            'phone', 'mobile', 'cell', 'telephone', 'tel', 'contact',
            'هاتف', 'جوال', 'رقم الجوال', 'رقم الهاتف',
        ],
        'notes' => [
            'notes', 'note', 'comments', 'comment', 'remarks',
            'ملاحظات', 'ملاحظة', 'تعليقات',
        ],
        'class_name' => [
            'class', 'class name', 'class_name', 'classroom', 'group', 'circle',
            'الصف', 'الفصل', 'الحلقة', 'المجموعة', 'الصف الدراسي', 'اسم الحلقة',
        ],
        'learning_category' => [
            'learning category', 'learning_category', 'category', 'hifz category', 'hifz_category',
            'track', 'التصنيف', 'فئة التعلم', 'فئة الحفظ', 'نوع الحفظ', 'نوع التعلم',
        ],
        'level' => [
            'level', 'student level', 'المستوى', 'المستوى الدراسي',
        ],
        'memorisation_target' => [
            'memorisation target', 'memorisation_target', 'memorization target', 'quran position',
            'موضع الحفظ', 'موضع القرآن',
        ],
    ];

    /**
     * @param  array<string, mixed>  $rawRow
     * @return array<string, string|null>
     */
    public static function canonicalizeRow(array $rawRow): array
    {
        $mapped = [];
        foreach ($rawRow as $header => $value) {
            $key = self::canonicalKey((string) $header);
            if ($key === null) {
                continue;
            }
            $stringValue = self::stringValue($value);
            if ($stringValue === null || $stringValue === '') {
                continue;
            }
            if (! array_key_exists($key, $mapped)) {
                $mapped[$key] = $stringValue;
            }
        }

        $name = self::collapseSpaces($mapped['name'] ?? null);
        if ($name === null) {
            $composed = self::collapseSpaces(trim(implode(' ', array_filter([
                $mapped['first_name'] ?? null,
                $mapped['last_name'] ?? null,
            ], static fn (?string $part): bool => $part !== null && $part !== ''))));
            $name = $composed;
        }

        $nameAr = self::collapseSpaces($mapped['name_ar'] ?? null);
        if ($name === null && $nameAr !== null) {
            $name = $nameAr;
        }

        return [
            'email' => StudentImportTextNormalizer::normalizeEmail($mapped['email'] ?? null),
            'name' => $name,
            'name_ar' => $nameAr,
            'parent_email' => StudentImportTextNormalizer::normalizeEmail($mapped['parent_email'] ?? null),
            'phone' => isset($mapped['phone']) ? mb_substr($mapped['phone'], 0, 64) : null,
            'notes' => isset($mapped['notes']) ? mb_substr($mapped['notes'], 0, 2000) : null,
            'class_name' => self::collapseSpaces($mapped['class_name'] ?? null),
            'learning_category' => self::collapseSpaces($mapped['learning_category'] ?? null),
            'level' => self::collapseSpaces($mapped['level'] ?? null),
            'memorisation_target' => self::collapseSpaces($mapped['memorisation_target'] ?? null),
        ];
    }

    public static function canonicalKey(string $header): ?string
    {
        $needle = self::normalizeHeader($header);
        if ($needle === '') {
            return null;
        }

        foreach (self::ALIASES as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if ($needle === self::normalizeHeader($alias)) {
                    return $canonical;
                }
            }
        }

        return null;
    }

    private static function normalizeHeader(string $header): string
    {
        $header = trim($header);
        $header = preg_replace('/[\x{200E}\x{200F}\x{202A}-\x{202E}\x{FEFF}]/u', '', $header) ?? $header;
        $header = mb_strtolower($header, 'UTF-8');
        $header = preg_replace('/[\s_\-:]+/u', ' ', $header) ?? $header;
        $header = preg_replace('/\s+/u', ' ', $header) ?? $header;

        return trim($header);
    }

    private static function collapseSpaces(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $collapsed = preg_replace('/\s+/u', ' ', trim($value));
        $collapsed = is_string($collapsed) ? trim($collapsed) : '';

        return $collapsed === '' ? null : $collapsed;
    }

    private static function stringValue(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        if (is_bool($value)) {
            return null;
        }
        if (is_scalar($value)) {
            $text = trim((string) $value);

            return $text === '' ? null : $text;
        }

        return null;
    }
}
