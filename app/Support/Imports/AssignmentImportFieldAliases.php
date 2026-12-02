<?php

namespace App\Support\Imports;

/**
 * Maps assignment import headers onto canonical fields. Empty cells stay empty.
 */
final class AssignmentImportFieldAliases
{
    /**
     * @var array<string, list<string>>
     */
    private const ALIASES = [
        'student' => [
            'student', 'learner', 'pupil', 'الطالب',
        ],
        'student_email' => [
            'email', 'e-mail', 'student email', 'student_email',
            'بريد', 'البريد', 'البريد الإلكتروني', 'بريد الطالب',
        ],
        'student_name' => [
            'name', 'student name', 'student_name', 'full name', 'full_name',
            'اسم', 'اسم الطالب', 'الاسم',
        ],
        'student_id' => [
            'student id', 'student_id', 'learner id', 'learner_id', 'رقم الطالب',
        ],
        'class_name' => [
            'class', 'class name', 'class_name', 'classroom', 'group', 'circle', 'halaqa',
            'الصف', 'الفصل', 'الحلقة', 'المجموعة',
        ],
        'title' => [
            'title', 'assignment title', 'assignment_title', 'assignment', 'task title', 'task',
            'العنوان', 'عنوان الواجب', 'الواجب',
        ],
        'learning_category' => [
            'learning category', 'learning_category', 'category', 'hifz category', 'hifz_category',
            'التصنيف', 'فئة التعلم', 'فئة الحفظ',
        ],
        'assignment_type' => [
            'assignment type', 'assignment_type', 'type', 'activity', 'task type', 'task_type',
            'النوع', 'نوع الواجب',
        ],
        'surah' => [
            'surah', 'surah name', 'surah_name', 'chapter', 'سورة', 'اسم السورة',
        ],
        'surah_number' => [
            'surah number', 'surah_number', 'chapter number', 'chapter_number', 'رقم السورة',
        ],
        'ayah_start' => [
            'ayah start', 'ayah_start', 'starting ayah', 'starting_ayah', 'start ayah', 'start', 'from', 'from ayah',
            'من', 'بداية', 'آية البداية',
        ],
        'ayah_end' => [
            'ayah end', 'ayah_end', 'ending ayah', 'ending_ayah', 'end ayah', 'end', 'to', 'to ayah',
            'إلى', 'الى', 'نهاية', 'آية النهاية',
        ],
        'repetition_target' => [
            'repetition count', 'repetition_count', 'repetitions', 'repetition', 'repeats', 'repeat', 'repetition target', 'repetition_target',
            'عدد التكرار', 'التكرار',
        ],
        'instructions' => [
            'instructions', 'instruction', 'feedback', 'notes', 'note',
            'تعليمات', 'التعليمات', 'ملاحظات',
        ],
        'due_date' => [
            'due date', 'due_date', 'due', 'due at', 'due_at', 'deadline',
            'تاريخ الاستحقاق', 'تاريخ التسليم', 'الاستحقاق',
        ],
        'priority' => [
            'priority', 'الأولوية',
        ],
        'recording_required' => [
            'recording required', 'recording_required', 'recording', 'تسجيل',
        ],
        'reciter' => [
            'reciter', 'qari', 'القارئ',
        ],
        'speed' => [
            'speed', 'playback speed', 'playback_speed', 'السرعة',
        ],
        'technique' => [
            'technique', 'method', 'الأسلوب',
        ],
        'listening_repetitions' => [
            'listening repetitions', 'listening_repetitions', 'playback repetitions', 'playback_repetitions',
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
            if ($key === null || array_key_exists($key, $mapped)) {
                continue;
            }
            $mapped[$key] = self::stringValue($value);
        }

        $canonical = [];
        foreach (array_keys(self::ALIASES) as $key) {
            $canonical[$key] = $mapped[$key] ?? null;
        }

        return $canonical;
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
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_int($value)) {
            return (string) $value;
        }
        if (is_float($value)) {
            return floor($value) === $value ? (string) (int) $value : (string) $value;
        }

        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }
}
