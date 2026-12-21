<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/** Reads the first sheet of an .xlsx file, or a .csv file, as rows of plain text. Enough for a school timetable. */
final class SpreadsheetRows
{
    /** @return list<list<string>> */
    public static function read(string $path, string $extension): array
    {
        return strtolower($extension) === 'xlsx' ? self::xlsx($path) : self::csv($path);
    }

    /** @return list<list<string>> */
    private static function csv(string $path): array
    {
        $rows = [];
        $handle = fopen($path, 'r');
        if ($handle === false) {
            throw new RuntimeException('The file could not be opened.');
        }
        while (($row = fgetcsv($handle, escape: '\\')) !== false) {
            $rows[] = array_map(fn ($cell) => trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $cell)), $row);
        }
        fclose($handle);

        return $rows;
    }

    /** @return list<list<string>> */
    private static function xlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('This is not a readable Excel file.');
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            foreach (self::parse($xml)->si as $item) {
                // A cell's text may be split into runs with their own formatting.
                $shared[] = isset($item->t) ? (string) $item->t : implode('', array_map('strval', $item->xpath('.//*[local-name()="t"]')));
            }
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheet === false) {
            throw new RuntimeException('The Excel file has no first sheet.');
        }
        $rows = [];
        foreach (self::parse($sheet)->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $column = self::column((string) $cell['r']);
                $type = (string) $cell['t'];
                $value = match ($type) {
                    's' => $shared[(int) $cell->v] ?? '',
                    'inlineStr' => (string) ($cell->is->t ?? ''),
                    default => (string) $cell->v,
                };
                $cells[$column] = trim($value);
            }
            if ($cells !== []) {
                $filled = array_fill(0, max(array_keys($cells)) + 1, '');
                $rows[] = array_replace($filled, $cells);
            }
        }

        return $rows;
    }

    private static function parse(string $xml): SimpleXMLElement
    {
        $parsed = simplexml_load_string($xml, options: LIBXML_NONET);
        if ($parsed === false) {
            throw new RuntimeException('The Excel file is damaged.');
        }

        return $parsed;
    }

    /** "C7" → 2 */
    private static function column(string $reference): int
    {
        $letters = preg_replace('/\d+/', '', $reference);
        $index = 0;
        foreach (str_split(strtoupper($letters)) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }
}
