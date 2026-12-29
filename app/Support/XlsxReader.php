<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Reads the cell values of an .xlsx workbook without a spreadsheet library: shared strings,
 * inline strings and numbers, by sheet. Formulas come back as their last saved value; styles,
 * merged cells and pictures are ignored.
 */
class XlsxReader
{
    /** @return array<string, array<int, array<int, string>>> sheet name => [row number => [column index => value]] */
    public static function read(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException("Cannot open {$path} as an .xlsx file.");
        }

        $strings = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            foreach (self::xml($xml)->si as $si) {
                $strings[] = self::text($si);
            }
        }

        $targets = [];
        foreach (self::xml($zip->getFromName('xl/_rels/workbook.xml.rels'))->Relationship as $rel) {
            $targets[(string) $rel['Id']] = ltrim(str_replace('xl/', '', (string) $rel['Target']), '/');
        }

        $sheets = [];
        $workbook = self::xml($zip->getFromName('xl/workbook.xml'));
        foreach ($workbook->sheets->sheet as $sheet) {
            $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            $rows = [];
            foreach (self::xml($zip->getFromName('xl/'.$targets[$rid]))->sheetData->row as $row) {
                $cells = [];
                foreach ($row->c as $c) {
                    $type = (string) $c['t'];
                    $value = match (true) {
                        $type === 'inlineStr' => self::text($c->is),
                        ! isset($c->v) => null,
                        $type === 's' => $strings[(int) $c->v] ?? '',
                        default => (string) $c->v,
                    };
                    if ($value !== null && trim($value) !== '') {
                        $cells[self::column((string) $c['r'])] = $value;
                    }
                }
                if ($cells) {
                    $rows[(int) $row['r']] = $cells;
                }
            }
            $sheets[(string) $sheet['name']] = $rows;
        }
        $zip->close();

        return $sheets;
    }

    private static function xml(string|false $xml): SimpleXMLElement
    {
        if ($xml === false) {
            throw new RuntimeException('The workbook is missing a part it needs.');
        }

        return new SimpleXMLElement($xml);
    }

    /** All text runs of a string item, joined. */
    private static function text(SimpleXMLElement $node): string
    {
        $node->registerXPathNamespace('m', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        return implode('', array_map('strval', $node->xpath('.//m:t') ?: []));
    }

    /** "C12" => 2 */
    private static function column(string $ref): int
    {
        preg_match('/^[A-Z]+/', $ref, $m);
        $n = 0;
        foreach (str_split($m[0]) as $ch) {
            $n = $n * 26 + ord($ch) - 64;
        }

        return $n - 1;
    }
}
