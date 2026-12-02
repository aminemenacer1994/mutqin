<?php

namespace App\Services\Teacher\AssignmentImport;

/**
 * Maps imported assignment types onto the activity and Hifz stage the teacher form already stores.
 * A supplied value that is not a known type or stage is rejected rather than replaced.
 */
final class AssignmentImportTypeMapper
{
    /**
     * @var array<string, array{activity: string, stage: string|null, recording: bool}>
     */
    private const TYPES = [
        'nazra' => ['activity' => 'nazra', 'stage' => null, 'recording' => false],
        'hifz' => ['activity' => 'hifz', 'stage' => null, 'recording' => true],
        'sabaq' => ['activity' => 'hifz', 'stage' => 'sabaq', 'recording' => true],
        'sabqi' => ['activity' => 'hifz', 'stage' => 'sabqi', 'recording' => true],
        'manzil' => ['activity' => 'hifz', 'stage' => 'manzil', 'recording' => true],
        'tajweed' => ['activity' => 'tajweed', 'stage' => null, 'recording' => true],
        'revision' => ['activity' => 'revision', 'stage' => null, 'recording' => false],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const TYPE_ALIASES = [
        'nazra' => ['nazra', 'nazrah', 'نظرة', 'نظره'],
        'hifz' => ['hifz', 'hifdh', 'حفظ'],
        'sabaq' => ['sabaq', 'sabak', 'new lesson', 'new memorisation', 'new memorization', 'سبق', 'درس جديد'],
        'sabqi' => ['sabqi', 'sabakki', 'recent revision', 'سبقي', 'مراجعة قريبة'],
        'manzil' => ['manzil', 'منازل'],
        'tajweed' => ['tajweed', 'tajwid', 'تجويد'],
        'revision' => ['revision', 'revise', 'murajaah', "muraja'ah", 'مراجعة'],
    ];

    /**
     * @var array<string, list<string>>
     */
    private const CATEGORY_ALIASES = [
        'sabaq' => ['sabaq', 'sabak', 'new lesson', 'new memorisation', 'new memorization', 'سبق', 'درس جديد', 'حفظ جديد'],
        'sabqi' => ['sabqi', 'sabakki', 'recent revision', 'سبقي', 'مراجعة قريبة'],
        'manzil' => ['manzil', 'منازل'],
        'nazra' => ['nazra', 'nazrah', 'نظرة', 'نظره'],
        'hifz' => ['hifz', 'hifdh', 'حفظ'],
        'tajweed' => ['tajweed', 'tajwid', 'تجويد'],
        'revision' => ['revision', 'revise', 'murajaah', "muraja'ah", 'مراجعة'],
    ];

    /**
     * @return array{
     *     ok: bool,
     *     errors: list<string>,
     *     assignment_type: string|null,
     *     activity: string|null,
     *     hifz_category: string|null,
     *     recording_required: bool|null,
     *     learning_category: string|null
     * }
     */
    public function map(?string $typeRaw, ?string $categoryRaw): array
    {
        $errors = [];
        $typeBlank = $typeRaw === null || trim($typeRaw) === '';
        $categoryBlank = $categoryRaw === null || trim($categoryRaw) === '';
        $type = $typeBlank ? null : $this->match(self::TYPE_ALIASES, (string) $typeRaw);
        $category = $categoryBlank ? null : $this->match(self::CATEGORY_ALIASES, (string) $categoryRaw);

        if (! $typeBlank && $type === null) {
            $errors[] = 'Assignment type is not a supported Nazra, Hifz, Sabaq, Sabqi, Manzil, Tajweed, or Revision type.';
        }
        if (! $categoryBlank && $category === null) {
            $errors[] = 'Learning category is not a supported category.';
        }
        if ($typeBlank && $categoryBlank) {
            $errors[] = 'Assignment type is required.';
        }
        if ($type === null && $category !== null && isset(self::TYPES[$category])) {
            $type = $category;
        }

        $empty = [
            'ok' => false,
            'errors' => $errors,
            'assignment_type' => $type,
            'activity' => null,
            'hifz_category' => null,
            'recording_required' => null,
            'learning_category' => $category,
        ];
        if ($errors !== [] || $type === null) {
            return $empty;
        }

        $spec = self::TYPES[$type];
        $categoryStage = in_array($category, ['sabaq', 'sabqi', 'manzil'], true) ? $category : null;
        $categoryActivity = in_array($category, ['nazra', 'hifz', 'tajweed', 'revision'], true) ? $category : null;

        if ($spec['stage'] !== null && $categoryStage !== null && $spec['stage'] !== $categoryStage) {
            $errors[] = 'Assignment type and learning category name different stages.';
        }
        if ($categoryActivity !== null && $categoryActivity !== $spec['activity']) {
            $errors[] = 'Assignment type and learning category do not match.';
        }
        if ($spec['activity'] === 'hifz' && $spec['stage'] === null && $categoryStage === null) {
            $errors[] = 'Learning category is required for Hifz. Choose Sabaq, Sabqi, or Manzil.';
        }
        if ($errors !== []) {
            $empty['errors'] = $errors;

            return $empty;
        }

        return [
            'ok' => true,
            'errors' => [],
            'assignment_type' => $type,
            'activity' => $spec['activity'],
            'hifz_category' => $spec['stage'] ?? $categoryStage ?? 'sabqi',
            'recording_required' => $spec['recording'],
            'learning_category' => $category,
        ];
    }

    /**
     * @param  array<string, list<string>>  $aliases
     */
    private function match(array $aliases, string $value): ?string
    {
        $needle = mb_strtolower(trim($value), 'UTF-8');
        foreach ($aliases as $canonical => $options) {
            foreach ($options as $option) {
                if ($needle === mb_strtolower($option, 'UTF-8')) {
                    return $canonical;
                }
            }
        }

        return null;
    }
}
