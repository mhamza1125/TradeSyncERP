<?php

namespace App\Support;

use App\Exceptions\AccountingException;

/**
 * Reads tables of a Microsoft Access 2000–2003 file (.mdb, "Jet 4") without a driver, which shared hosting doesn't have.
 * Only what the attendance software's att2000.mdb needs: numbers, dates and short texts; other columns read as null.
 */
class AccessReader
{
    private const PAGE = 4096;

    /** @var resource */
    private $file;

    private int $pages;

    /** @var array<int, list<int>>|null data page numbers by table */
    private ?array $data = null;

    public static function accepts(string $path): bool
    {
        return str_contains((string) file_get_contents($path, length: 20), 'Standard Jet DB');
    }

    public function __construct(string $path)
    {
        $this->file = fopen($path, 'rb') ?: throw $this->unreadable();
        $this->pages = intdiv((int) filesize($path), self::PAGE);
        if (! self::accepts($path) || ord($this->page(0)[0x14]) !== 1) {
            throw new AccountingException('This Access file is in a format that can\'t be read. Export the punches from the attendance software as a text or CSV file instead.');
        }
    }

    /** @param list<string> $columns @return list<array<string, int|float|string|null>> dates as "Y-m-d H:i:s" */
    public function rows(string $table, array $columns): array
    {
        foreach ($this->read(2, ['Id', 'Name', 'Type']) as $object) { // page 2 is always the list of tables
            if ($object['Type'] === 1 && strcasecmp((string) $object['Name'], $table) === 0) {
                return $this->read($object['Id'] & 0xFFFFFF, $columns);
            }
        }
        throw new AccountingException("This Access file has no table {$table}. Choose the att2000.mdb of the attendance software.");
    }

    private function read(int $definition, array $wanted): array
    {
        [$declared, $columns] = $this->columns($definition);
        $columns = array_intersect_key($columns, array_flip($wanted));
        if (count($columns) !== count($wanted)) {
            throw new AccountingException('This Access file doesn\'t have the expected columns. Choose the att2000.mdb of the attendance software.');
        }
        $rows = [];
        foreach ($this->dataPages()[$definition] ?? [] as $number) {
            $page = $this->page($number);
            for ($i = 0, $count = $this->int16($page, 12); $i < $count; $i++) {
                $row = $this->row($page, $i);
                if ($row !== null) {
                    $rows[] = array_map(fn ($c) => $this->value($row, $c), $columns);
                }
            }
        }
        if (count($rows) !== $declared) {
            // For example copied while the attendance software was writing to it.
            throw new AccountingException('This Access file is incomplete or damaged. Close the attendance software, copy att2000.mdb again and upload the new copy.');
        }

        return $rows;
    }

    /** @return array{0: int, 1: array<string, array{type: int, number: int, fixed: bool, variable: int, offset: int, length: int}>} */
    private function columns(int $number): array
    {
        $definition = $this->page($number);
        if ($definition[0] !== "\x02") {
            throw $this->unreadable();
        }
        for ($next = $this->int32($definition, 4), $guard = 0; $next !== 0 && $guard < 50; $guard++) {
            $page = $this->page($next);
            $definition .= substr($page, 8);
            $next = $this->int32($page, 4);
        }
        $count = $this->int16($definition, 45);
        $at = 63 + 12 * $this->int32($definition, 51);
        $name = $at + 25 * $count;
        $columns = [];
        for ($i = 0; $i < $count; $i++, $at += 25) {
            $length = $this->int16($definition, $name);
            $columns[mb_convert_encoding(substr($definition, $name + 2, $length), 'UTF-8', 'UTF-16LE')] = [
                'type' => ord($definition[$at]), 'number' => $this->int16($definition, $at + 5), 'variable' => $this->int16($definition, $at + 7),
                'fixed' => (bool) (ord($definition[$at + 15]) & 1), 'offset' => $this->int16($definition, $at + 21), 'length' => $this->int16($definition, $at + 23),
            ];
            $name += 2 + $length;
        }

        return [$this->int32($definition, 16), $columns];
    }

    /** One row, or null when it is deleted. A row that grew was moved to another page and leaves a pointer. */
    private function row(string $page, int $index, bool $moved = false): ?string
    {
        $start = $this->int16($page, 14 + 2 * $index);
        $end = $index === 0 ? self::PAGE : $this->int16($page, 14 + 2 * ($index - 1)) & 0x1FFF;
        $row = substr($page, $start & 0x1FFF, max(0, $end - ($start & 0x1FFF)));
        if ($moved) {
            return $row;
        }
        if ($start & 0x8000) {
            return null;
        }
        if ($start & 0x4000) {
            $pointer = $this->int32($row, 0);

            return $this->row($this->page($pointer >> 8), $pointer & 0xFF, true);
        }

        return $row;
    }

    private function value(string $row, array $column): int|float|string|null
    {
        $end = strlen($row);
        $stored = $this->int16($row, 0);
        $mask = $end - intdiv($stored + 7, 8);
        // Columns added to the table after this row was written are not in it.
        if ($column['number'] >= $stored || ! (ord($row[$mask + ($column['number'] >> 3)]) & (1 << ($column['number'] & 7)))) {
            return null;
        }
        if ($column['fixed']) {
            $bytes = substr($row, 2 + $column['offset'], $column['length']);

            return match ($column['type']) {
                2 => ord($bytes), 3 => unpack('s', $bytes)[1], 4 => unpack('l', $bytes)[1],
                7 => unpack('e', $bytes)[1], 8 => gmdate('Y-m-d H:i:s', (int) round((unpack('e', $bytes)[1] - 25569) * 86400)), default => null,
            };
        }
        if ($column['type'] !== 10 || $column['variable'] >= $this->int16($row, $mask - 2)) {
            return null;
        }
        $from = $this->int16($row, $mask - 4 - 2 * $column['variable']);
        $to = $this->int16($row, $mask - 6 - 2 * $column['variable']);

        return $this->text(substr($row, $from, max(0, $to - $from)));
    }

    /** UTF-16, or "compressed": after FF FE one byte per letter, where a zero byte switches to UTF-16 and back. */
    private function text(string $bytes): string
    {
        if (! str_starts_with($bytes, "\xFF\xFE")) {
            return mb_convert_encoding($bytes, 'UTF-8', 'UTF-16LE');
        }
        $wide = '';
        $compressed = true;
        for ($i = 2, $n = strlen($bytes); $i < $n;) {
            if ($bytes[$i] === "\0") {
                $compressed = ! $compressed;
                $i++;
            } elseif ($compressed) {
                $wide .= $bytes[$i++]."\0";
            } else {
                $wide .= substr($bytes, $i, 2);
                $i += 2;
            }
        }

        return mb_convert_encoding($wide, 'UTF-8', 'UTF-16LE');
    }

    private function dataPages(): array
    {
        if ($this->data === null) {
            $this->data = [];
            for ($i = 1; $i < $this->pages; $i++) {
                fseek($this->file, $i * self::PAGE);
                $head = (string) fread($this->file, 8);
                if (str_starts_with($head, "\x01\x01")) {
                    $this->data[$this->int32($head, 4)][] = $i;
                }
            }
        }

        return $this->data;
    }

    private function page(int $number): string
    {
        fseek($this->file, $number * self::PAGE);
        $page = (string) fread($this->file, self::PAGE);

        return strlen($page) === self::PAGE ? $page : throw $this->unreadable();
    }

    private function int16(string $bytes, int $at): int
    {
        return strlen($bytes) >= $at + 2 && $at >= 0 ? unpack('v', $bytes, $at)[1] : throw $this->unreadable();
    }

    private function int32(string $bytes, int $at): int
    {
        return strlen($bytes) >= $at + 4 ? unpack('V', $bytes, $at)[1] : throw $this->unreadable();
    }

    private function unreadable(): AccountingException
    {
        return new AccountingException('This Access file can\'t be read. Copy att2000.mdb again and upload the new copy, or export the punches as a text or CSV file.');
    }
}
