<?php

namespace App\Support\Foreshore;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Minimal read-only XLSX reader.
 *
 * Reads a worksheet's cells into row-major arrays without requiring a
 * spreadsheet package. Only the Open XML entries needed by this application
 * are handled: the workbook index, its relationships, shared strings, and
 * worksheet data.
 */
final class WorkbookReader
{
    /**
     * Read every sheet in a workbook.
     *
     * @return array<string, array<int, array<int, string|null>>> Sheet name => row number => cells.
     */
    public function read(string $path): array
    {
        $archive = new ZipArchive;

        if ($archive->open($path) !== true) {
            throw new RuntimeException("Unable to open workbook: {$path}");
        }

        try {
            $sharedStrings = $this->sharedStrings($archive->getFromName('xl/sharedStrings.xml'));
            $workbookXml = $archive->getFromName('xl/workbook.xml');
            $relationshipsXml = $archive->getFromName('xl/_rels/workbook.xml.rels');

            if ($workbookXml === false || $relationshipsXml === false) {
                throw new RuntimeException("Workbook is missing its index: {$path}");
            }

            $workbook = $this->xml($workbookXml);
            $relationships = $this->xml($relationshipsXml);
            $targets = [];

            foreach ($relationships->Relationship as $relationship) {
                $target = (string) $relationship['Target'];
                $targets[(string) $relationship['Id']] = str_starts_with($target, '/')
                    ? ltrim($target, '/')
                    : 'xl/'.ltrim($target, '/');
            }

            $relationshipNamespace = $workbook->getNamespaces(true)['r'] ?? null;
            $sheets = [];

            foreach ($workbook->sheets->sheet as $sheet) {
                $name = trim((string) $sheet['name']);
                $relationshipId = $relationshipNamespace === null
                    ? (string) $sheet->attributes('r')['id']
                    : (string) $sheet->attributes($relationshipNamespace)['id'];

                $entry = $targets[$relationshipId] ?? null;

                if ($entry === null) {
                    continue;
                }

                $worksheetXml = $archive->getFromName($entry);
                $sheets[$name] = $worksheetXml === false ? [] : $this->rows($worksheetXml, $sharedStrings);
            }

            return $sheets;
        } finally {
            $archive->close();
        }
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(string|false $xml): array
    {
        if ($xml === false) {
            return [];
        }

        $strings = [];

        foreach ($this->xml($xml)->si as $entry) {
            $text = (string) $entry->t;

            foreach ($entry->r as $run) {
                $text .= (string) $run->t;
            }

            $strings[] = $text;
        }

        return $strings;
    }

    /**
     * @param  list<string>  $sharedStrings
     * @return array<int, array<int, string|null>>
     */
    private function rows(string $xml, array $sharedStrings): array
    {
        $rows = [];

        foreach ($this->xml($xml)->sheetData->row as $row) {
            $cells = [];
            $nextIndex = 0;

            foreach ($row->c as $cell) {
                $reference = (string) $cell['r'];
                $index = $reference === '' ? $nextIndex : $this->columnIndex($reference);
                $nextIndex = $index + 1;

                $cells[$index] = $this->value($cell, $sharedStrings);
            }

            $rows[(int) $row['r']] = $cells;
        }

        return $rows;
    }

    /**
     * @param  list<string>  $sharedStrings
     */
    private function value(SimpleXMLElement $cell, array $sharedStrings): ?string
    {
        $type = (string) $cell['t'];

        if ($type === 's') {
            return $sharedStrings[(int) $cell->v] ?? null;
        }

        if ($type === 'inlineStr') {
            $text = (string) $cell->is->t;

            foreach ($cell->is->r as $run) {
                $text .= (string) $run->t;
            }

            return $text;
        }

        if (! isset($cell->v)) {
            return null;
        }

        return (string) $cell->v;
    }

    private function columnIndex(string $reference): int
    {
        $letters = (string) preg_replace('/[0-9]+/', '', $reference);
        $index = 0;

        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord(strtoupper($letter)) - 64);
        }

        return $index - 1;
    }

    private function xml(string $xml): SimpleXMLElement
    {
        $element = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);

        if ($element === false) {
            throw new RuntimeException('Unable to parse workbook XML.');
        }

        return $element;
    }
}
