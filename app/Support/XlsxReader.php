<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Minimal .xlsx reader on top of ZipArchive, enough for importing the old
 * sales sheets without adding a spreadsheet package. Values come back as
 * strings; dates stay as Excel serial numbers.
 */
class XlsxReader
{
    private const NS = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

    private const REL_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** @return array<string, array<int, array<int, string>>> sheet name => row number => column number => value */
    public static function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open {$path} as an xlsx file.");
        }

        try {
            $strings = self::sharedStrings($zip);
            $workbook = self::xml($zip, 'xl/workbook.xml');
            $rels = self::xml($zip, 'xl/_rels/workbook.xml.rels');

            $targets = [];
            foreach ($rels->children() as $rel) {
                $targets[(string) $rel['Id']] = ltrim((string) $rel['Target'], '/');
            }

            $sheets = [];
            foreach ($workbook->children(self::NS)->sheets->sheet as $sheet) {
                $id = (string) $sheet->attributes(self::REL_NS)['id'];
                $target = $targets[$id] ?? null;
                if (! $target) {
                    continue;
                }
                $file = str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                $sheets[trim((string) $sheet->attributes()['name'])] = self::rows(self::xml($zip, $file), $strings);
            }

            return $sheets;
        } finally {
            $zip->close();
        }
    }

    private static function xml(ZipArchive $zip, string $name): SimpleXMLElement
    {
        $content = $zip->getFromName($name);
        if ($content === false) {
            throw new RuntimeException("Missing {$name} in the workbook.");
        }

        return new SimpleXMLElement($content, LIBXML_NONET | LIBXML_COMPACT);
    }

    private static function sharedStrings(ZipArchive $zip): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }
        $strings = [];
        foreach (self::xml($zip, 'xl/sharedStrings.xml')->children(self::NS)->si as $si) {
            $strings[] = self::text($si);
        }

        return $strings;
    }

    private static function text(SimpleXMLElement $node): string
    {
        $node->registerXPathNamespace('m', self::NS);

        return implode('', array_map('strval', $node->xpath('.//m:t') ?: []));
    }

    private static function rows(SimpleXMLElement $sheet, array $strings): array
    {
        $rows = [];
        foreach ($sheet->children(self::NS)->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $cell) {
                $type = (string) $cell->attributes()['t'];
                $value = match ($type) {
                    's' => $strings[(int) $cell->v] ?? '',
                    'inlineStr' => self::text($cell),
                    default => (string) $cell->v,
                };
                if (trim($value) !== '') {
                    $cells[self::column((string) $cell->attributes()['r'])] = $value;
                }
            }
            if ($cells) {
                $rows[(int) $row->attributes()['r']] = $cells;
            }
        }

        return $rows;
    }

    /** "AB12" => 28 */
    private static function column(string $ref): int
    {
        $n = 0;
        foreach (str_split(preg_replace('/\d+/', '', $ref)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n;
    }
}
