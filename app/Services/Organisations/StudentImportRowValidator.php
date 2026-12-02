<?php

namespace App\Services\Organisations;

use App\Support\Imports\StudentImportFieldAliases;

final class StudentImportRowValidator
{
    /**
     * Known lesson categories. Hifz is its own category, not a synonym of Sabaq.
     * Anything else stays optional and is not applied.
     *
     * @var array<string, list<string>>
     */
    private const CATEGORIES = [
        'sabaq' => ['sabaq', 'sabak', 'new lesson', 'new memorisation', 'new memorization', 'حفظ جديد', 'سبق', 'درس جديد'],
        'sabqi' => ['sabqi', 'sabakki', 'recent revision', 'سبقي', 'مراجعة قريبة'],
        'manzil' => ['manzil', 'منازل'],
        'nazra' => ['nazra', 'nazrah', 'نظرة', 'نظره'],
        'hifz' => ['hifz', 'hifdh', 'حفظ'],
        'tajweed' => ['tajweed', 'tajwid', 'تجويد'],
        'revision' => ['revision', 'revise', 'murajaah', "muraja'ah", 'مراجعة'],
    ];

    /**
     * Accounts require a unique email. Name-only rows stay reviewable so a teacher
     * can add an email or exclude them. Optional columns never block a valid email.
     *
     * @param  array<string, mixed>  $fields
     * @return array{normalized: array<string, string|null>, errors: list<string>, warnings: list<string>, valid: bool}
     */
    public function validate(array $fields): array
    {
        $canonical = StudentImportFieldAliases::canonicalizeRow($fields);
        $errors = [];
        $warnings = [];

        if ($canonical['email'] === null && $canonical['name'] === null) {
            $errors[] = 'Row must include at least a student email or name.';
        }

        if ($canonical['email'] !== null && ! filter_var($canonical['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Student email is not valid.';
        }

        if ($canonical['parent_email'] !== null && ! filter_var($canonical['parent_email'], FILTER_VALIDATE_EMAIL)) {
            $canonical['parent_email'] = null;
            $warnings[] = 'Parent or guardian email was ignored because it is not valid.';
        }

        if ($canonical['email'] === null && $canonical['name'] !== null) {
            $errors[] = 'Email is required before students can be enrolled.';
        }

        $category = $canonical['learning_category'];
        if ($category !== null) {
            $known = $this->knownCategory($category);
            if ($known === null) {
                $warnings[] = 'Learning category was kept for review and was not applied to lessons.';
            } else {
                $canonical['learning_category'] = $known;
            }
        }

        $valid = $errors === [] && $canonical['email'] !== null;

        return [
            'normalized' => $canonical,
            'errors' => $errors,
            'warnings' => $warnings,
            'valid' => $valid,
        ];
    }

    private function knownCategory(string $value): ?string
    {
        $needle = mb_strtolower(trim($value), 'UTF-8');
        foreach (self::CATEGORIES as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if ($needle === mb_strtolower($alias, 'UTF-8')) {
                    return $canonical;
                }
            }
        }

        return null;
    }
}
