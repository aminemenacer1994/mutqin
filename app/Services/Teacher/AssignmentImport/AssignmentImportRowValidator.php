<?php

namespace App\Services\Teacher\AssignmentImport;

use App\Services\AskMutqin\CommandValidator;
use App\Support\Imports\AssignmentImportFieldAliases;
use App\Support\Quran\SurahNameResolver;
use App\Support\QuranMetadata;
use DateTimeImmutable;

/**
 * Checks one assignment row against Qur'an boundaries and supported assignment fields.
 * Invalid cells are reported and left unchanged.
 */
final class AssignmentImportRowValidator
{
    private const TECHNIQUES = ['talqin', 'focus', 'blur'];

    public function __construct(
        private readonly SurahNameResolver $surahs = new SurahNameResolver,
        private readonly AssignmentImportTypeMapper $types = new AssignmentImportTypeMapper,
        private readonly CommandValidator $reciters = new CommandValidator,
    ) {}

    /**
     * @param  array<string, mixed>  $fields
     * @return array{fields: array<string, string|null>, resolved: array<string, mixed>, errors: list<string>}
     */
    public function validate(array $fields): array
    {
        $canonical = AssignmentImportFieldAliases::canonicalizeRow($fields);
        $errors = [];

        $title = $canonical['title'];
        if ($title === null) {
            $errors[] = 'Assignment title is required.';
        } elseif (mb_strlen($title) > 160) {
            $errors[] = 'Assignment title must be 160 characters or fewer.';
        }

        $instructions = $canonical['instructions'];
        if ($instructions !== null && mb_strlen($instructions) > 2000) {
            $errors[] = 'Instructions must be 2000 characters or fewer.';
        }

        $mapped = $this->types->map($canonical['assignment_type'], $canonical['learning_category']);
        $errors = array_merge($errors, $mapped['errors']);

        $surah = $this->resolveSurah($canonical, $errors);
        $start = $this->wholeNumber($canonical['ayah_start'], 'Starting ayah', $errors, required: true);
        $end = $this->wholeNumber($canonical['ayah_end'], 'Ending ayah', $errors, required: true);
        if ($surah !== null && $start !== null && $end !== null) {
            $count = QuranMetadata::ayahCount($surah);
            if ($start < 1 || $end < $start || $count === null || $end > $count) {
                $errors[] = $count === null
                    ? 'Choose a surah and an ayah range that exists.'
                    : 'Ayah range is outside '.$this->surahLabel($surah).', which has '.$count.' ayahs.';
            }
        }

        $repetition = $this->wholeNumber($canonical['repetition_target'], 'Repetition count', $errors, required: false);
        if ($repetition !== null && ($repetition < 1 || $repetition > 50)) {
            $errors[] = 'Repetition count must be between 1 and 50.';
            $repetition = null;
        }

        $due = $this->dueDate($canonical['due_date'], $errors);
        $recording = $this->recording($canonical['recording_required'], $mapped['recording_required'], $mapped['activity'], $errors);
        $priority = $this->priority($canonical['priority'], $errors);
        $session = $this->sessionSettings($canonical, $errors);

        $hasStudent = $canonical['student'] !== null
            || $canonical['student_email'] !== null
            || $canonical['student_name'] !== null
            || $canonical['student_id'] !== null;
        $hasClass = $canonical['class_name'] !== null;
        if (! $hasStudent && ! $hasClass) {
            $errors[] = 'Choose a student or a class.';
        }

        return [
            'fields' => $canonical,
            'resolved' => [
                'title' => $title,
                'instructions' => $instructions,
                'assignment_type' => $mapped['assignment_type'],
                'learning_category' => $mapped['learning_category'],
                'activity' => $mapped['activity'],
                'hifz_category' => $mapped['hifz_category'],
                'kind' => $recording === null ? null : ($recording ? 'ai_recite' : 'practice'),
                'recording_required' => $recording,
                'surah_number' => $surah,
                'surah_name' => $surah !== null ? QuranMetadata::name($surah) : null,
                'ayah_start' => $start,
                'ayah_end' => $end,
                'repetition_target' => $repetition,
                'due_at' => $due,
                'priority' => $priority,
                'session_settings' => $session,
            ],
            'errors' => array_values(array_unique($errors)),
        ];
    }

    /**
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
    private function dueDate(?string $value, array &$errors): ?string
    {
        if ($value === null || trim($value) === '') {
            $errors[] = 'Due date is required.';

            return null;
        }

        $value = $this->digits(trim($value));
        foreach (['Y-m-d', 'Y-m-d H:i', 'Y-m-d\TH:i', 'j M Y', 'j F Y'] as $format) {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $value);
            $errorsFromParser = DateTimeImmutable::getLastErrors();
            $warningCount = is_array($errorsFromParser) ? ($errorsFromParser['warning_count'] + $errorsFromParser['error_count']) : 0;
            if ($parsed instanceof DateTimeImmutable && $warningCount === 0 && $parsed->format($format) === $value) {
                return $parsed->format('Y-m-d');
            }
        }

        $errors[] = 'Due date must be a real date in YYYY-MM-DD form.';

        return null;
    }

    /**
     * @param  list<string>  $errors
     */
    private function recording(?string $raw, ?bool $fromType, ?string $activity, array &$errors): ?bool
    {
        if ($activity === 'tajweed') {
            if ($raw !== null && $this->boolean($raw) === false) {
                $errors[] = 'Tajweed assignments require a recording.';

                return null;
            }

            return true;
        }

        if ($raw === null || trim($raw) === '') {
            return $fromType;
        }

        $parsed = $this->boolean($raw);
        if ($parsed === null) {
            $errors[] = 'Recording must be yes or no.';

            return null;
        }

        return $parsed;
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

    /**
     * @param  array<string, string|null>  $fields
     * @param  list<string>  $errors
     * @return array<string, mixed>|null
     */
    private function sessionSettings(array $fields, array &$errors): ?array
    {
        $settings = [];
        $reciter = $fields['reciter'];
        if ($reciter !== null) {
            $resolved = $this->exactReciter($reciter);
            if ($resolved === null) {
                $errors[] = 'Reciter is not one of the supported reciters.';
            } else {
                $settings['reciter'] = $resolved;
            }
        }

        $speed = $fields['speed'];
        if ($speed !== null) {
            if (! is_numeric($this->digits($speed))) {
                $errors[] = 'Playback speed is not a supported speed.';
            } else {
                $number = (float) $this->digits($speed);
                $matched = null;
                foreach (CommandValidator::SPEEDS as $allowed) {
                    if (abs($number - $allowed) < 0.001) {
                        $matched = $allowed;
                    }
                }
                if ($matched === null) {
                    $errors[] = 'Playback speed is not a supported speed.';
                } else {
                    $settings['speed'] = $matched;
                }
            }
        }

        $technique = $fields['technique'];
        if ($technique !== null) {
            $value = strtolower(trim($technique));
            if (! in_array($value, self::TECHNIQUES, true)) {
                $errors[] = 'Technique must be talqin, focus, or blur.';
            } else {
                $settings['technique'] = $value;
            }
        }

        $listens = $this->wholeNumber($fields['listening_repetitions'], 'Listening repetitions', $errors, required: false);
        if ($listens !== null && ($listens < 1 || $listens > 8)) {
            $errors[] = 'Listening repetitions must be between 1 and 8.';
        } elseif ($listens !== null) {
            $settings['repetitions'] = $listens;
        }

        return $settings === [] ? null : $settings;
    }

    private function exactReciter(string $value): ?string
    {
        $trimmed = trim($value);
        if (isset(CommandValidator::RECITERS[$trimmed])) {
            return $trimmed;
        }

        $resolved = $this->reciters->resolveReciter($trimmed);
        if ($resolved === null) {
            return null;
        }

        $folded = $this->foldLatin($trimmed);
        if ($folded === $this->foldLatin($resolved['id']) || $folded === $this->foldLatin($resolved['name'])) {
            return $resolved['id'];
        }

        $aliases = [
            'mishary', 'mishari', 'alafasy', 'afasy', 'al afasy', 'husary', 'al husary',
            'minshawi', 'sudais', 'as sudais', 'shatri', 'ash shatri', 'muaiqly', 'maher',
            'hudhaify', 'basfar', 'ayyoub', 'jibreel', 'ajamy', 'rifai', 'shuraym',
            'abdul basit', 'abdulbasit',
        ];
        if (in_array($folded, $aliases, true)) {
            return $resolved['id'];
        }

        return null;
    }

    private function boolean(string $value): ?bool
    {
        $folded = mb_strtolower(trim($value), 'UTF-8');

        return match ($folded) {
            '1', 'true', 'yes', 'y', 'نعم' => true,
            '0', 'false', 'no', 'n', 'لا' => false,
            default => null,
        };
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

    private function foldLatin(string $value): string
    {
        $value = mb_strtolower(trim($value), 'UTF-8');
        $value = str_replace(["'", '’', '-', '_'], ' ', $value);
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;

        return trim($value);
    }
}
