<?php

namespace App\Support\Imports;

/**
 * Maps learning-plan import headers onto canonical fields. Empty cells stay empty.
 */
final class LearningPlanImportFieldAliases
{
    /**
     * @var array<string, list<string>>
     */
    private const ALIASES = [
        'plan_title' => ['plan title', 'plan_title', 'title', 'plan', 'العنوان', 'عنوان الخطة'],
        'learning_objective' => ['learning objective', 'learning_objective', 'objective', 'goal', 'student goal', 'الهدف'],
        'learning_requirements' => ['learning requirements', 'learning_requirements', 'requirements', 'student requirements', 'notes', 'متطلبات'],
        'cadence' => ['cadence', 'schedule', 'plan cadence', 'وتيرة', 'الوتيرة', 'الجدول'],
        'starts_on' => ['starts on', 'starts_on', 'start date', 'start_date', 'تاريخ البداية'],
        'ends_on' => ['ends on', 'ends_on', 'end date', 'end_date', 'تاريخ النهاية'],
    ];

    /**
     * @return list<string>
     */
    public static function taskKeys(): array
    {
        return [
            'assignment_type',
            'learning_category',
            'surah',
            'surah_number',
            'ayah_start',
            'ayah_end',
            'repetition_target',
            'instructions',
            'due_date',
            'priority',
        ];
    }

    /**
     * @return list<string>
     */
    public static function planKeys(): array
    {
        return [
            'plan_title', 'student', 'student_email', 'student_name', 'student_id', 'class_name',
            'learning_objective', 'learning_requirements', 'cadence', 'starts_on', 'ends_on',
        ];
    }

    /**
     * @param  array<string, mixed>  $rawRow
     * @return array<string, string|null>
     */
    public static function canonicalizeRow(array $rawRow): array
    {
        $base = AssignmentImportFieldAliases::canonicalizeRow($rawRow);
        $extra = [];
        foreach ($rawRow as $header => $value) {
            if (is_array($value)) {
                continue;
            }
            $key = self::canonicalKey((string) $header);
            $text = self::stringValue($value);
            if ($key === null || $text === null || array_key_exists($key, $extra)) {
                continue;
            }
            $extra[$key] = $text;
        }

        foreach (array_keys(self::ALIASES) as $key) {
            $base[$key] = $extra[$key] ?? null;
        }
        if ($base['plan_title'] === null && $base['title'] !== null) {
            $base['plan_title'] = $base['title'];
        }

        return $base;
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
        $header = mb_strtolower(trim($header), 'UTF-8');
        $header = str_replace(['_', '-'], ' ', $header);
        $header = preg_replace('/\s+/u', ' ', $header) ?? $header;

        return trim($header);
    }

    private static function stringValue(mixed $value): ?string
    {
        if ($value === null || is_array($value)) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
