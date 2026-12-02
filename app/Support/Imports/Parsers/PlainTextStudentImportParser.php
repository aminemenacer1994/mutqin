<?php

namespace App\Support\Imports\Parsers;

use App\Support\Imports\AssignmentImportFieldAliases;
use App\Support\Imports\LearningPlanImportFieldAliases;
use App\Support\Imports\StudentImportFieldAliases;
use App\Support\Imports\StudentImportParseResult;
use App\Support\Imports\StudentImportTabularExtractor;
use App\Support\Imports\StudentImportTextNormalizer;
use RuntimeException;

final class PlainTextStudentImportParser implements StudentImportParser
{
    public function key(): string
    {
        return 'plain_text';
    }

    public function extensions(): array
    {
        return ['txt', 'md', 'markdown'];
    }

    public function parse(string $absolutePath, string $originalFilename): StudentImportParseResult
    {
        $contents = file_get_contents($absolutePath);
        if ($contents === false) {
            throw new RuntimeException('Unable to read text file.');
        }

        [$contents, $encoding] = StudentImportTextNormalizer::toUtf8($contents);

        $lines = preg_split("/\R/u", $contents) ?: [];
        $matrix = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $cells = self::splitLine($line);
            if (StudentImportTextNormalizer::isMarkdownSeparatorRow($cells)) {
                continue;
            }
            $matrix[] = $cells;
        }

        if ($matrix !== [] && ($headerIndex = self::headerIndex($matrix)) !== null) {
            $rows = StudentImportTabularExtractor::fromMatrix($matrix, [
                'parser' => $this->key(),
                'filename' => $originalFilename,
                'encoding' => $encoding,
            ], $headerIndex);

            return new StudentImportParseResult($rows, array_map('strval', $matrix[$headerIndex]), [
                'parser' => $this->key(),
                'filename' => $originalFilename,
                'encoding' => $encoding,
            ]);
        }

        $rows = [];
        $rowIndex = 0;

        foreach ($lines as $lineNumber => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $cells = self::splitLine($line);
            if (StudentImportTextNormalizer::isMarkdownSeparatorRow($cells)) {
                continue;
            }
            $rowIndex++;
            if (count($cells) > 1) {
                $fields = [];
                foreach ($cells as $i => $cell) {
                    $fields['column_'.($i + 1)] = $cell;
                }
                $fields = self::promoteEmailAndName($fields, $cells);
            } else {
                $fields = self::fieldsFromUnstructuredLine($line);
            }

            $rows[] = [
                'row_index' => $rowIndex,
                'fields' => $fields,
                'source' => [
                    'parser' => $this->key(),
                    'filename' => $originalFilename,
                    'line' => $lineNumber + 1,
                    'encoding' => $encoding,
                ],
            ];
        }

        return new StudentImportParseResult($rows, [], [
            'parser' => $this->key(),
            'filename' => $originalFilename,
            'encoding' => $encoding,
            'unstructured' => true,
        ]);
    }

    /**
     * @return list<string>
     */
    private static function splitLine(string $line): array
    {
        if (str_contains($line, '|')) {
            return StudentImportTextNormalizer::trimPipeTableCells(str_getcsv($line, '|'));
        }

        $delimiter = str_contains($line, "\t") ? "\t" : ',';
        if ($delimiter === ',' && ! str_contains($line, ',')) {
            return [trim($line)];
        }

        return array_map('trim', str_getcsv($line, $delimiter));
    }

    /**
     * @param  array<string, string>  $fields
     * @param  list<string>  $cells
     * @return array<string, string>
     */
    private static function promoteEmailAndName(array $fields, array $cells): array
    {
        foreach ($cells as $cell) {
            $email = StudentImportTextNormalizer::normalizeEmail($cell);
            if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $fields['email'] = $email;
                break;
            }
        }

        foreach ($cells as $cell) {
            $candidate = trim($cell);
            if ($candidate === '') {
                continue;
            }
            $asEmail = StudentImportTextNormalizer::normalizeEmail($candidate);
            if ($asEmail !== null && filter_var($asEmail, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $fields['name'] = $candidate;
            break;
        }

        return $fields;
    }

    /**
     * @return array<string, string>
     */
    private static function fieldsFromUnstructuredLine(string $line): array
    {
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $line, $matches) === 1) {
            $email = StudentImportTextNormalizer::normalizeEmail($matches[0]);
            $name = trim(str_replace($matches[0], '', $line), " \t\"'<>");
            $fields = ['email' => (string) $email];
            if ($name !== '') {
                $fields['name'] = $name;
            }

            return $fields;
        }

        return ['text' => $line, 'name' => $line];
    }

    /**
     * @param  list<list<string>>  $matrix
     */
    private static function headerIndex(array $matrix): ?int
    {
        foreach ($matrix as $index => $cells) {
            if (self::firstRowLooksLikeHeader($cells)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $cells
     */
    private static function firstRowLooksLikeHeader(array $cells): bool
    {
        $matches = 0;
        foreach ($cells as $cell) {
            if (StudentImportFieldAliases::canonicalKey((string) $cell) !== null
                || AssignmentImportFieldAliases::canonicalKey((string) $cell) !== null
                || LearningPlanImportFieldAliases::canonicalKey((string) $cell) !== null) {
                $matches++;
            }
        }

        return $matches > 0;
    }
}
