<?php

namespace App\Services\Teacher\LearningPlanImport;

use App\Services\Teacher\AssignmentImport\AssignmentImportTypeMapper;
use App\Support\Imports\LearningPlanImportFieldAliases;
use App\Support\Quran\SurahNameResolver;
use App\Support\QuranMetadata;
use DateTimeImmutable;

/**
 * Checks one learning-plan row. Invalid cells are reported and left unchanged.
 */
final class LearningPlanImportRowValidator
{
    /**
     * @var array<string, list<string>>
     */
    private const CADENCE = [
        'daily' => ['daily', 'day', 'يومي', 'يوميا', 'يومياً'],
        'weekly' => ['weekly', 'week', 'أسبوعي', 'اسبوعي'],
        'monthly' => ['monthly', 'month', 'شهري'],
    ];

    public function __construct(
        private readonly SurahNameResolver $surahs = new SurahNameResolver,
        private readonly AssignmentImportTypeMapper $types = new AssignmentImportTypeMapper,
    ) {}

    /**
     * @param  array<string, mixed>  $fields
     * @return array{
     *     fields: array<string, string|null>,
     *     plan_errors: list<string>,
     *     task_errors: list<string>,
     *     metadata: bool,
     *     resolved_plan: array<string, string|null>,
     *     resolved_task: array<string, mixed>|null
     * }
     */
    public function validate(array $fields): array
    {
        $canonical = LearningPlanImportFieldAliases::canonicalizeRow($fields);
        $planErrors = [];
        $taskErrors = [];

        $title = $canonical['plan_title'];
        if ($title === null) {
            $planErrors[] = 'Learning plan title is required.';
        } elseif (mb_strlen($title) > 160) {
            $planErrors[] = 'Learning plan title must be 160 characters or fewer.';
        }

        $objective = $this->limited($canonical['learning_objective'], 500, 'Learning objective', $planErrors);
        $requirements = $this->limited($canonical['learning_requirements'], 2000, 'Student requirements', $planErrors);
        $cadence = $this->cadence($canonical['cadence'], $planErrors);
        $startsOn = $this->date($canonical['starts_on'], 'Start date', $planErrors, required: true);
        $endsOn = $this->date($canonical['ends_on'], 'End date', $planErrors, required: true);
        if ($startsOn !== null && $endsOn !== null && $endsOn < $startsOn) {
            $planErrors[] = 'End date must be on or after the start date.';
        }

        $hasStudent = $canonical['student'] !== null
            || $canonical['student_email'] !== null
            || $canonical['student_name'] !== null
            || $canonical['student_id'] !== null;
        if (! $hasStudent && $canonical['class_name'] === null) {
            $planErrors[] = 'Choose a student or a class.';
        }

        $metadata = $this->isMetadata($canonical);
        $task = null;
        if (! $metadata) {
            $task = $this->task($canonical, $startsOn, $endsOn, $taskErrors);
        }

        return [
            'fields' => $canonical,
            'plan_errors' => array_values(array_unique($planErrors)),
            'task_errors' => array_values(array_unique($taskErrors)),
            'metadata' => $metadata,
            'resolved_plan' => [
                'title' => $title,
                'objective' => $objective,
                'requirements' => $requirements,
                'cadence' => $cadence,
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
            ],
            'resolved_task' => $task,
        ];
    }

    /**
     * @param  array<string, string|null>  $fields
     * @param  list<string>  $errors
     * @return array<string, mixed>|null
     */
    private function task(array $fields, ?string $startsOn, ?string $endsOn, array &$errors): ?array
    {
        $instructions = $this->limited($fields['instructions'], 2000, 'Instructions', $errors);
        $mapped = $this->types->map($fields['assignment_type'], $fields['learning_category']);
        foreach ($mapped['errors'] as $error) {
            $errors[] = str_replace('Assignment type', 'Task type', $error);
        }

        $surah = $this->resolveSurah($fields, $errors);
        $start = $this->wholeNumber($fields['ayah_start'], 'Starting ayah', $errors, required: true);
        $end = $this->wholeNumber($fields['ayah_end'], 'Ending ayah', $errors, required: true);
        if ($surah !== null && $start !== null && $end !== null) {
            $count = QuranMetadata::ayahCount($surah);
            if ($start < 1 || $end < $start || $count === null || $end > $count) {
                $errors[] = $count === null
                    ? 'Choose a surah and an ayah range that exists.'
                    : 'Ayah range is outside '.$this->surahLabel($surah).', which has '.$count.' ayahs.';
            }
        }

        $repetition = $this->wholeNumber($fields['repetition_target'], 'Repetition count', $errors, required: false);
        if ($repetition !== null && ($repetition < 1 || $repetition > 50)) {
            $errors[] = 'Repetition count must be between 1 and 50.';
            $repetition = null;
        }

        $due = $this->date($fields['due_date'], 'Due date', $errors, required: true);
        if ($due !== null && $startsOn !== null && $endsOn !== null && ($due < $startsOn || $due > $endsOn)) {
            $errors[] = 'Due date is outside the plan start and end dates.';
        }

        $priority = $this->priority($fields['priority'], $errors);

        return [
            'assignment_type' => $mapped['assignment_type'],
            'learning_category' => $mapped['learning_category'],
            'activity' => $mapped['activity'],
            'hifz_category' => $mapped['hifz_category'],
            'surah_number' => $surah,
            'surah_name' => $surah !== null ? QuranMetadata::name($surah) : null,
            'ayah_start' => $start,
            'ayah_end' => $end,
            'repetition_target' => $repetition,
            'due_on' => $due,
            'instructions' => $instructions,
            'priority' => $priority,
        ];
    }

    /**
     * @param  array<string, string|null>  $fields
     */
    private function isMetadata(array $fields): bool
    {
        foreach (LearningPlanImportFieldAliases::taskKeys() as $key) {
            if (($fields[$key] ?? null) !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $errors
     */
    private function cadence(?string $value, array &$errors): ?string
    {
        if ($value === null || trim($value) === '') {
            $errors[] = 'Schedule must be daily, weekly, or monthly.';

            return null;
        }

        $needle = mb_strtolower(trim($value), 'UTF-8');
        foreach (self::CADENCE as $canonical => $aliases) {
            foreach ($aliases as $alias) {
                if ($needle === mb_strtolower($alias, 'UTF-8')) {
                    return $canonical;
                }
            }
        }

        $errors[] = 'Schedule must be daily, weekly, or monthly.';

        return null;
    }

    /**
     * @param  list<string>  $errors
     */
    private function limited(?string $value, int $max, string $label, array &$errors): ?string
    {
        if ($value === null) {
            return null;
        }
        if (mb_strlen($value) > $max) {
            $errors[] = $label.' must be '.$max.' characters or fewer.';

            return null;
        }

        return $value;
    }

    /**
     * @param  list<string>  $errors
     */
    private function date(?string $value, string $label, array &$errors, bool $required): ?string
    {
        if ($value === null || trim($value) === '') {
            if ($required) {
                $errors[] = $label.' is required.';
            }

            return null;
        }

        $value = $this->digits(trim($value));
        foreach (['Y-m-d', 'Y-m-d H:i', 'Y-m-d\TH:i', 'j M Y', 'j F Y'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $value);
            $parserErrors = DateTimeImmutable::getLastErrors();
            $warningCount = is_array($parserErrors) ? ($parserErrors['warning_count'] + $parserErrors['error_count']) : 0;
            if ($parsed instanceof DateTimeImmutable && $warningCount === 0 && $parsed->format($format) === $value) {
                return $parsed->format('Y-m-d');
            }
        }

        $errors[] = $label.' must be a real date in YYYY-MM-DD form.';

        return null;
    }

    /**
     * @param  array<string, string|null>  $fields
     * @param  list<string>  $errors
     */
    private function resolveSurah(array $fields, array &$errors): ?int
    {
        $label = $fields['surah'];
        $numberRaw = $fields['surah_number'];
        if ($label === null && $numberRaw === null) {
            $errors[] = 'Surah is required.';

            return null;
        }

        $fromLabel = null;
        if ($label !== null) {
            if (preg_match('/^\d+$/', $this->digits($label)) === 1) {
                $number = (int) $this->digits($label);
                if ($number < 1 || $number > 114) {
                    $errors[] = 'Surah number must be a whole number from 1 to 114.';
                } else {
                    $fromLabel = $number;
                }
            } else {
                $match = $this->surahs->resolve($label);
                if ($match['ambiguous'] !== []) {
                    $names = array_map(
                        fn (int $number) => QuranMetadata::name($number).' ('.$number.')',
                        $match['ambiguous'],
                    );
                    $errors[] = 'Surah name matches more than one surah: '.implode(', ', $names).'.';
                } elseif ($match['number'] === null) {
                    $errors[] = 'Surah name is not a supported English, transliterated, or Arabic surah.';
                } else {
                    $fromLabel = $match['number'];
                }
            }
        }

        $fromNumber = null;
        if ($numberRaw !== null) {
            $parsed = $this->digits($numberRaw);
            if (preg_match('/^\d+$/', $parsed) !== 1) {
                $errors[] = 'Surah number must be a whole number from 1 to 114.';
            } else {
                $fromNumber = (int) $parsed;
                if ($fromNumber < 1 || $fromNumber > 114) {
                    $errors[] = 'Surah number must be a whole number from 1 to 114.';
                    $fromNumber = null;
                }
            }
        }

        if ($label !== null && $fromLabel === null) {
            return null;
        }
        if ($fromLabel !== null && $fromNumber !== null && $fromLabel !== $fromNumber) {
            $errors[] = 'Surah name and surah number do not match.';

            return null;
        }

        return $fromLabel ?? $fromNumber;
    }

    /**
     * @param  list<string>  $errors
     */
    private function wholeNumber(?string $value, string $label, array &$errors, bool $required): ?int
    {
        if ($value === null || trim($value) === '') {
            if ($required) {
                $errors[] = $label.' is required.';
            }

            return null;
        }

        $parsed = $this->digits($value);
        if (preg_match('/^\d+$/', $parsed) !== 1) {
            $errors[] = $label.' must be a whole number.';

            return null;
        }

        return (int) $parsed;
    }

    /**
     * @param  list<string>  $errors
     */
    private function priority(?string $raw, array &$errors): ?string
    {
        if ($raw === null || trim($raw) === '') {
            return null;
        }

        $value = mb_strtolower(trim($raw), 'UTF-8');
        $map = [
            'low' => 'low',
            'normal' => 'normal',
            'high' => 'high',
            'منخفض' => 'low',
            'عادي' => 'normal',
            'مرتفع' => 'high',
        ];
        if (! isset($map[$value])) {
            $errors[] = 'Priority must be low, normal, or high.';

            return null;
        }

        return $map[$value];
    }

    private function digits(string $value): string
    {
        return strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }

    private function surahLabel(int $surah): string
    {
        return QuranMetadata::name($surah) ?? (string) $surah;
    }
}
