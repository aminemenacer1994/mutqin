<?php

namespace Tests\Unit;

use App\Services\Teacher\AssignmentImport\AssignmentImportRowValidator;
use App\Support\Imports\Parsers\JsonStudentImportParser;
use App\Support\Imports\Parsers\PlainTextStudentImportParser;
use App\Support\Imports\StudentImportParserRegistry;
use Tests\TestCase;

class AssignmentImportRowValidatorTest extends TestCase
{
    public function test_sample_templates_resolve_supported_types_and_surahs(): void
    {
        $validator = new AssignmentImportRowValidator;
        foreach (['assignments-sample.csv', 'assignments-sample.md', 'assignments-sample.json'] as $file) {
            $rows = $this->rows($file);
            $this->assertCount(4, $rows, $file);
            $checked = array_map(fn (array $row) => $validator->validate($row['fields']), $rows);
            foreach ($checked as $index => $result) {
                $this->assertSame([], $result['errors'], $file.' row '.$index.': '.implode('; ', $result['errors']));
            }

            $this->assertSame(1, $checked[0]['resolved']['surah_number']);
            $this->assertSame('nazra', $checked[0]['resolved']['activity']);
            $this->assertSame('sabqi', $checked[0]['resolved']['hifz_category']);
            $this->assertSame('practice', $checked[0]['resolved']['kind']);
            $this->assertSame(3, $checked[0]['resolved']['repetition_target']);
            $this->assertSame('2026-12-15', $checked[0]['resolved']['due_at']);
            $this->assertSame('ar.alafasy', $checked[0]['resolved']['session_settings']['reciter']);

            $this->assertSame(2, $checked[1]['resolved']['surah_number']);
            $this->assertSame('hifz', $checked[1]['resolved']['activity']);
            $this->assertSame('sabaq', $checked[1]['resolved']['hifz_category']);
            $this->assertSame('ai_recite', $checked[1]['resolved']['kind']);

            $this->assertSame(67, $checked[2]['resolved']['surah_number']);
            $this->assertSame('revision', $checked[2]['resolved']['activity']);
            $this->assertSame('manzil', $checked[2]['resolved']['hifz_category']);
            $this->assertNull($checked[2]['resolved']['repetition_target']);

            $this->assertSame(36, $checked[3]['resolved']['surah_number']);
            $this->assertSame('hifz', $checked[3]['resolved']['activity']);
            $this->assertSame('sabqi', $checked[3]['resolved']['hifz_category']);
            $this->assertSame('ar.husary', $checked[3]['resolved']['session_settings']['reciter']);
            $this->assertSame(0.75, $checked[3]['resolved']['session_settings']['speed']);
        }
    }

    public function test_invalid_surah_ayah_date_and_type_are_kept_and_reported(): void
    {
        $validator = new AssignmentImportRowValidator;
        $result = $validator->validate([
            'title' => 'Broken row',
            'student' => 'sara@example.test',
            'assignment_type' => 'Not a type',
            'surah' => 'Notarealsurah',
            'surah_number' => '1',
            'ayah_start' => '1',
            'ayah_end' => '2',
            'repetition_count' => '99',
            'due_date' => '02/03/2026',
            'speed' => '0.8',
        ]);

        $this->assertContains('Assignment type is not a supported Nazra, Hifz, Sabaq, Sabqi, Manzil, or Revision type.', $result['errors']);
        $this->assertContains('Surah name is not a supported English, transliterated, or Arabic surah.', $result['errors']);
        $this->assertContains('Repetition count must be between 1 and 50.', $result['errors']);
        $this->assertContains('Due date must be a real date in YYYY-MM-DD form.', $result['errors']);
        $this->assertContains('Playback speed is not a supported speed.', $result['errors']);
        $this->assertSame('Notarealsurah', $result['fields']['surah']);
        $this->assertSame('1', $result['fields']['surah_number']);
        $this->assertSame('02/03/2026', $result['fields']['due_date']);
        $this->assertNull($result['resolved']['surah_number']);
        $this->assertNull($result['resolved']['due_at']);
        $this->assertNull($result['resolved']['repetition_target']);

        $range = $validator->validate([
            'title' => 'Too far',
            'student' => 'sara@example.test',
            'assignment_type' => 'Nazra',
            'surah' => 'Al-Baqarah',
            'surah_number' => '1',
            'ayah_start' => '1',
            'ayah_end' => '8',
            'due_date' => '2026-12-15',
        ]);
        $this->assertContains('Surah name and surah number do not match.', $range['errors']);
        $this->assertNull($range['resolved']['surah_number']);

        $boundary = $validator->validate([
            'title' => 'Too far',
            'student' => 'sara@example.test',
            'assignment_type' => 'Nazra',
            'surah' => 'Al-Fatihah',
            'ayah_start' => '1',
            'ayah_end' => '8',
            'due_date' => '2026-12-15',
        ]);
        $this->assertContains('Ayah range is outside Al-Fatihah, which has 7 ayahs.', $boundary['errors']);
    }

    public function test_english_transliterated_and_arabic_names_resolve_without_substitution(): void
    {
        $validator = new AssignmentImportRowValidator;
        foreach (['Al-Fatiha', 'The Opening', 'الفاتحة', '1', 'سورة الفاتحة'] as $surah) {
            $result = $validator->validate([
                'title' => 'Opening',
                'student' => 'sara@example.test',
                'assignment_type' => 'Sabaq',
                'surah' => $surah,
                'ayah_start' => '1',
                'ayah_end' => '3',
                'due_date' => '2026-12-15',
            ]);
            $this->assertSame([], $result['errors'], $surah);
            $this->assertSame(1, $result['resolved']['surah_number']);
            $this->assertSame('sabaq', $result['resolved']['hifz_category']);
        }
    }

    /**
     * @return list<array{row_index: int, fields: array<string, mixed>}>
     */
    private function rows(string $file): array
    {
        $path = resource_path('assignment-import-samples/'.$file);
        if (str_ends_with($file, '.json')) {
            return (new JsonStudentImportParser)->parse($path, $file)->rows;
        }
        if (str_ends_with($file, '.md')) {
            return (new PlainTextStudentImportParser)->parse($path, $file)->rows;
        }

        return (new StudentImportParserRegistry)->parseFile($path, $file)->rows;
    }
}
