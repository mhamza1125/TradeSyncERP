<?php

namespace Tests\Support;

/** Writes a tiny Access (Jet 4) file with invented data, laid out like a real att2000.mdb (compared with mdbtools). */
final class AccessFile
{
    /** @param array<string, array{0: array<string, int>, 1: list<list<mixed>>}> $tables name => [column => Jet type (4 number, 8 date, 10 text)], rows */
    public static function make(array $tables): string
    {
        $pages = [str_pad("\0\1\0\0Standard Jet DB\0\1", 4096, "\0"), str_repeat("\0", 4096), '', ''];
        $objects = [];
        foreach ($tables as $name => [$columns, $rows]) {
            $objects[] = [count($pages), $name, 1];
            $pages[] = self::definition($columns, count($rows));
            $pages[] = self::data(count($pages) - 1, $columns, $rows);
        }
        $catalog = ['Id' => 4, 'Name' => 10, 'Type' => 3];
        $pages[2] = self::definition($catalog, count($objects));
        $pages[3] = self::data(2, $catalog, $objects);

        return implode('', $pages);
    }

    private static function definition(array $columns, int $rows): string
    {
        [$entries, $names, $fixed, $variable, $i] = ['', '', 0, 0, 0];
        foreach ($columns as $name => $type) {
            $size = [3 => 2, 4 => 4, 8 => 8, 10 => 50][$type];
            $isFixed = $type !== 10;
            $entries .= pack('CVvvvVCCVvv', $type, 0, $i, $isFixed ? 0 : $variable, $i, 0, $isFixed ? 1 : 0, 0, 0, $isFixed ? $fixed : 0, $size);
            $isFixed ? $fixed += $size : $variable++;
            $names .= pack('v', 2 * strlen($name)).mb_convert_encoding($name, 'UTF-16LE');
            $i++;
        }
        $head = pack('CCvVVVV', 2, 1, 0, 0, 0, 0, $rows);
        $head = str_pad($head, 41, "\0").pack('vvvVV', count($columns), $variable, count($columns), 0, 0);

        return str_pad(str_pad($head, 63, "\0").$entries.$names, 4096, "\0");
    }

    private static function data(int $table, array $columns, array $rows): string
    {
        [$offsets, $body] = ['', ''];
        $types = array_values($columns);
        foreach ($rows as $row) {
            [$fixed, $texts, $mask] = ['', [], 0];
            foreach ($row as $i => $value) {
                $mask |= $value === null ? 0 : 1 << $i;
                match ($types[$i]) {
                    3 => $fixed .= pack('v', $value), 4 => $fixed .= pack('V', $value ?? 0),
                    8 => $fixed .= pack('e', $value === null ? 0 : strtotime("{$value} UTC") / 86400 + 25569), 10 => $texts[] = $value === null ? '' : "\xFF\xFE".$value,
                };
            }
            $bytes = pack('v', count($row)).$fixed;
            $ends = [strlen($bytes)];
            foreach ($texts as $text) {
                $bytes .= $text;
                $ends[] = strlen($bytes);
            }
            $body = $bytes.pack('v*', ...array_reverse($ends)).pack('v', count($texts)).chr($mask).$body;
            $offsets .= pack('v', 4096 - strlen($body));
        }
        $head = pack('CCvVVv', 1, 1, 0, $table, 0, count($rows)).$offsets;

        return str_pad($head, 4096 - strlen($body), "\0").$body;
    }
}
