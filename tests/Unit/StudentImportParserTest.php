<?php

namespace Tests\Unit;

use App\Services\Organisations\StudentImportRowValidator;
use App\Support\Imports\Parsers\CsvStudentImportParser;
use App\Support\Imports\Parsers\JsonStudentImportParser;
use App\Support\Imports\Parsers\PdfStudentImportParser;
use App\Support\Imports\Parsers\PlainTextStudentImportParser;
use App\Support\Imports\Parsers\SpreadsheetStudentImportParser;
use App\Support\Imports\Parsers\WordStudentImportParser;
use App\Support\Imports\StudentImportFieldAliases;
use App\Support\Imports\StudentImportFileSecurity;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;

class StudentImportParserTest extends TestCase
{
    public function test_csv_parser_reads_utf8_and_arabic_headers(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($temp, "البريد الإلكتروني,الاسم\nstudent@example.test,محمد أحمد\n");
        $result = (new CsvStudentImportParser)->parse($temp, 'roster.csv');
        @unlink($temp);

        $this->assertCount(1, $result->rows);
        $canonical = StudentImportFieldAliases::canonicalizeRow($result->rows[0]['fields']);
        $this->assertSame('student@example.test', $canonical['email']);
        $this->assertSame('محمد أحمد', $canonical['name']);
    }

    public function test_json_parser_accepts_students_wrapper(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'json');
        file_put_contents($temp, json_encode([
            'students' => [
                ['email' => 'a@example.test', 'name' => 'A'],
            ],
        ], JSON_THROW_ON_ERROR));
        $result = (new JsonStudentImportParser)->parse($temp, 'data.json');
        @unlink($temp);

        $this->assertCount(1, $result->rows);
        $this->assertSame('a@example.test', $result->rows[0]['fields']['email']);
    }

    public function test_pdf_parser_reports_image_only_pdfs(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($temp, '%PDF-1.4\n');
        $result = (new PdfStudentImportParser)->parse($temp, 'scan.pdf');
        @unlink($temp);

        $this->assertTrue($result->isUnsupported());
        $this->assertNotNull($result->unsupportedReason);
    }

    public function test_word_parser_rejects_legacy_doc(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'doc');
        file_put_contents($temp, 'fake');
        $result = (new WordStudentImportParser)->parse($temp, 'roster.doc');
        @unlink($temp);

        $this->assertTrue($result->isUnsupported());
        $this->assertStringContainsString('.doc', (string) $result->unsupportedReason);
    }

    public function test_plain_text_parser_treats_first_line_as_header(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'txt');
        file_put_contents($temp, "email,name\nstudent@example.test,Plain Student\n");
        $result = (new PlainTextStudentImportParser)->parse($temp, 'paste.txt');
        @unlink($temp);

        $this->assertCount(1, $result->rows);
        $canonical = StudentImportFieldAliases::canonicalizeRow($result->rows[0]['fields']);
        $this->assertSame('student@example.test', $canonical['email']);
    }

    public function test_markdown_table_skips_separator_and_maps_headers(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'md');
        file_put_contents($temp, "| email | name |\n| --- | --- |\n| md@example.test | MD Student |\n");
        $result = (new PlainTextStudentImportParser)->parse($temp, 'roster.md');
        @unlink($temp);

        $this->assertCount(1, $result->rows);
        $canonical = StudentImportFieldAliases::canonicalizeRow($result->rows[0]['fields']);
        $this->assertSame('md@example.test', $canonical['email']);
        $this->assertSame('MD Student', $canonical['name']);
    }

    public function test_unstructured_line_extracts_inline_email(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'txt');
        file_put_contents($temp, "Fatima Ali <fatima@example.test>\n");
        $result = (new PlainTextStudentImportParser)->parse($temp, 'loose.txt');
        @unlink($temp);

        $this->assertCount(1, $result->rows);
        $canonical = StudentImportFieldAliases::canonicalizeRow($result->rows[0]['fields']);
        $this->assertSame('fatima@example.test', $canonical['email']);
        $this->assertSame('Fatima Ali', $canonical['name']);
    }

    public function test_csv_strips_bom_and_lowercases_email(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($temp, "\xEF\xBB\xBFemail,name\nStudent@Example.TEST,Bom Student\n");
        $result = (new CsvStudentImportParser)->parse($temp, 'bom.csv');
        @unlink($temp);

        $canonical = StudentImportFieldAliases::canonicalizeRow($result->rows[0]['fields']);
        $this->assertSame('student@example.test', $canonical['email']);
    }

    public function test_downloadable_sample_files_parse_cleanly(): void
    {
        $csvPath = resource_path('student-import-samples/students-sample.csv');
        $mdPath = resource_path('student-import-samples/students-sample.md');
        $jsonPath = resource_path('student-import-samples/students-sample.json');

        $this->assertFileExists($csvPath);
        $this->assertFileExists($mdPath);
        $this->assertFileExists($jsonPath);

        $csv = (new CsvStudentImportParser)->parse($csvPath, 'students-sample.csv');
        $this->assertGreaterThanOrEqual(2, count($csv->rows));
        $this->assertSame('sara@example.test', StudentImportFieldAliases::canonicalizeRow($csv->rows[0]['fields'])['email']);

        $md = (new PlainTextStudentImportParser)->parse($mdPath, 'students-sample.md');
        $this->assertGreaterThanOrEqual(2, count($md->rows));
        $this->assertSame('sara@example.test', StudentImportFieldAliases::canonicalizeRow($md->rows[0]['fields'])['email']);

        $json = (new JsonStudentImportParser)->parse($jsonPath, 'students-sample.json');
        $this->assertGreaterThanOrEqual(2, count($json->rows));
        $this->assertSame('sara@example.test', StudentImportFieldAliases::canonicalizeRow($json->rows[0]['fields'])['email']);

        $csvRow = StudentImportFieldAliases::canonicalizeRow($csv->rows[0]['fields']);
        $this->assertSame('sara@example.test', $csvRow['email']);
        $this->assertSame('Sara Ahmed', $csvRow['name']);
        $this->assertNull($csvRow['class_name']);
        $this->assertNull($csvRow['learning_category']);
        $this->assertSame('ليلى محمد', StudentImportFieldAliases::canonicalizeRow($csv->rows[2]['fields'])['name']);
        $headings = array_map(
            static fn (string $heading): string => strtolower(trim($heading)),
            $csv->headings,
        );
        $this->assertSame(['email', 'name'], $headings);
    }

    public function test_first_and_last_name_columns_compose_a_name(): void
    {
        $canonical = StudentImportFieldAliases::canonicalizeRow([
            'first_name' => 'Amina',
            'last_name' => 'Yusuf',
            'email' => 'amina@example.test',
            'الاسم بالعربية' => 'آمنة يوسف',
        ]);

        $this->assertSame('Amina Yusuf', $canonical['name']);
        $this->assertSame('آمنة يوسف', $canonical['name_ar']);
    }

    public function test_invalid_optional_parent_email_does_not_reject_the_student(): void
    {
        $result = app(StudentImportRowValidator::class)->validate([
            'email' => 'student@example.test',
            'name' => 'Optional Student',
            'parent_email' => 'not-an-email',
            'learning_category' => 'سبق',
        ]);

        $this->assertTrue($result['valid']);
        $this->assertNull($result['normalized']['parent_email']);
        $this->assertSame('sabaq', $result['normalized']['learning_category']);
        $this->assertNotEmpty($result['warnings']);
    }

    public function test_hifz_nazra_and_tajweed_stay_distinct_categories(): void
    {
        $validator = app(StudentImportRowValidator::class);

        $hifz = $validator->validate([
            'email' => 'hifz@example.test',
            'name' => 'Hifz Student',
            'learning_category' => 'Hifz',
        ]);
        $nazra = $validator->validate([
            'email' => 'nazra@example.test',
            'name' => 'Nazra Student',
            'learning_category' => 'Nazra',
        ]);
        $tajweed = $validator->validate([
            'email' => 'tajweed@example.test',
            'name' => 'Tajweed Student',
            'learning_category' => 'Tajweed',
        ]);

        $this->assertSame('hifz', $hifz['normalized']['learning_category']);
        $this->assertSame('nazra', $nazra['normalized']['learning_category']);
        $this->assertSame('tajweed', $tajweed['normalized']['learning_category']);
        $this->assertSame([], $hifz['warnings']);
        $this->assertSame([], $nazra['warnings']);
        $this->assertSame([], $tajweed['warnings']);
    }

    public function test_plain_text_finds_a_header_after_a_title_line(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'txt');
        file_put_contents($temp, "Class roster\nemail,name\nstudent@example.test,After Title\n");
        $result = (new PlainTextStudentImportParser)->parse($temp, 'roster.txt');
        @unlink($temp);

        $this->assertCount(1, $result->rows);
        $canonical = StudentImportFieldAliases::canonicalizeRow($result->rows[0]['fields']);
        $this->assertSame('student@example.test', $canonical['email']);
        $this->assertSame('After Title', $canonical['name']);
    }

    public function test_spreadsheet_and_docx_table_map_the_same_fields(): void
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['email', 'name', 'learning_category'],
            ['sheet@example.test', 'Sheet Student', 'manzil'],
        ]);
        $xlsx = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        (new Xlsx($spreadsheet))->save($xlsx);
        $spreadsheet->disconnectWorksheets();
        $parsedSheet = (new SpreadsheetStudentImportParser)->parse($xlsx, 'roster.xlsx');
        @unlink($xlsx);
        $sheetRow = StudentImportFieldAliases::canonicalizeRow($parsedSheet->rows[0]['fields']);
        $this->assertSame('sheet@example.test', $sheetRow['email']);
        $this->assertSame('manzil', $sheetRow['learning_category']);

        $phpWord = new PhpWord;
        $table = $phpWord->addSection()->addTable();
        $table->addRow();
        $table->addCell()->addText('email');
        $table->addCell()->addText('name');
        $table->addRow();
        $table->addCell()->addText('docx@example.test');
        $table->addCell()->addText('Docx Student');
        $docx = tempnam(sys_get_temp_dir(), 'docx').'.docx';
        IOFactory::createWriter($phpWord, 'Word2007')->save($docx);
        $parsedDoc = (new WordStudentImportParser)->parse($docx, 'roster.docx');
        @unlink($docx);
        $docRow = StudentImportFieldAliases::canonicalizeRow($parsedDoc->rows[0]['fields']);
        $this->assertSame('docx@example.test', $docRow['email']);
        $this->assertSame('Docx Student', $docRow['name']);
    }

    public function test_security_rejects_disallowed_extension(): void
    {
        $file = UploadedFile::fake()->create('payload.exe', 10, 'application/octet-stream');
        $this->expectException(ValidationException::class);
        (new StudentImportFileSecurity)->validateUpload($file);
    }
}
