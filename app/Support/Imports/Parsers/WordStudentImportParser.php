<?php

namespace App\Support\Imports\Parsers;

use App\Support\Imports\StudentImportParseResult;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\Settings;
use RuntimeException;

final class WordStudentImportParser implements StudentImportParser
{
    public function key(): string
    {
        return 'word';
    }

    public function extensions(): array
    {
        return ['docx', 'doc'];
    }

    public function parse(string $absolutePath, string $originalFilename): StudentImportParseResult
    {
        $extension = strtolower(pathinfo($originalFilename, PATHINFO_EXTENSION));

        if ($extension === 'doc') {
            return new StudentImportParseResult(
                [],
                [],
                ['parser' => $this->key(), 'filename' => $originalFilename],
                unsupportedReason: 'Legacy .doc (binary Word) is not supported. Save as .docx or export to CSV.',
            );
        }

        Settings::setZipClass(Settings::PCLZIP);
        Settings::setOutputEscapingEnabled(true);

        try {
            $phpWord = IOFactory::load($absolutePath);
        } catch (\Throwable $e) {
            throw new RuntimeException('DOCX could not be parsed safely: '.$e->getMessage(), 0, $e);
        }

        $textParts = [];
        foreach ($phpWord->getSections() as $section) {
            foreach ($section->getElements() as $element) {
                $this->appendElementText($element, $textParts);
            }
        }

        $text = trim(implode("\n", $textParts));
        if ($text === '') {
            return new StudentImportParseResult([], [], [
                'parser' => $this->key(),
                'filename' => $originalFilename,
            ]);
        }

        $plain = new PlainTextStudentImportParser;
        $temp = tempnam(sys_get_temp_dir(), 'mutqin_docx_');
        if ($temp === false) {
            throw new RuntimeException('Unable to stage DOCX text extract.');
        }
        file_put_contents($temp, $text);
        try {
            $result = $plain->parse($temp, $originalFilename);
        } finally {
            @unlink($temp);
        }

        return new StudentImportParseResult(
            $result->rows,
            $result->headings,
            array_merge($result->provenance, [
                'parser' => $this->key(),
                'filename' => $originalFilename,
                'source_parser' => $result->provenance['parser'] ?? 'plain_text',
            ]),
        );
    }

    /**
     * @param  list<string>  $parts
     */
    private function appendElementText(mixed $element, array &$parts): void
    {
        if (! is_object($element)) {
            return;
        }

        if (method_exists($element, 'getRows')) {
            foreach ($element->getRows() as $row) {
                $cells = [];
                foreach ($row->getCells() as $cell) {
                    $cellParts = [];
                    foreach ($cell->getElements() as $child) {
                        $this->appendElementText($child, $cellParts);
                    }
                    $cells[] = trim(implode(' ', $cellParts));
                }
                $line = trim(implode("\t", $cells));
                if ($line !== '') {
                    $parts[] = $line;
                }
            }

            return;
        }

        if (method_exists($element, 'getElements')) {
            $children = $element->getElements();
            if (is_array($children) && $children !== []) {
                foreach ($children as $child) {
                    $this->appendElementText($child, $parts);
                }

                return;
            }
        }

        if (! method_exists($element, 'getText')) {
            return;
        }

        $text = $element->getText();
        $chunk = trim(is_string($text) ? $text : (is_scalar($text) ? (string) $text : ''));
        if ($chunk !== '') {
            $parts[] = $chunk;
        }
    }
}
