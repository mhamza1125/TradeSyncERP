<?php

namespace App\Services\Reports;

use App\Services\Accounting\Money;

/** One finished report: the same rows are shown on screen, in the PDF and in the CSV. */
final class Report
{
    /** @var list<array{cells: array<string, ?string>, style: ?string, url: ?string, level: int}> */
    public array $rows = [];

    /** @var list<string> */
    public array $notes = [];

    /** False when figures that must agree don't: shown as a warning above the report. */
    public bool $agrees = true;

    /** @param array<string, array{0: string, 1: string}> $columns key => [label, text|date|money] */
    public function __construct(public readonly string $title, public readonly string $subtitle, public readonly array $columns) {}

    /** @param string|null $style heading | group | total | null */
    public function row(array $cells, ?string $style = null, ?string $url = null, int $level = 0): self
    {
        $this->rows[] = compact('cells', 'style', 'url', 'level');

        return $this;
    }

    public function note(string $text, bool $problem = false): self
    {
        $this->notes[] = $text;
        $this->agrees = $this->agrees && ! $problem;

        return $this;
    }

    public function text(array $row, string $key): string
    {
        $value = $row['cells'][$key] ?? null;
        if ($value === null || $value === '') {
            return '';
        }

        return match ($this->columns[$key][1]) {
            'money' => Money::format($value),
            'date' => date('d M Y', strtotime($value)),
            default => $value,
        };
    }

    public function isMoney(string $key): bool
    {
        return $this->columns[$key][1] === 'money';
    }

    /** Written straight to the output so a long ledger doesn't have to fit in memory twice. */
    public function writeCsv($out): void
    {
        fwrite($out, "\xEF\xBB\xBF"); // so Excel reads names in any language correctly
        fputcsv($out, [$this->title]);
        fputcsv($out, [$this->subtitle]);
        fputcsv($out, array_column($this->columns, 0));
        foreach ($this->rows as $row) {
            fputcsv($out, array_map(function ($key) use ($row) {
                $value = (string) ($row['cells'][$key] ?? '');

                // Text starting with = + - @ would run as a formula in Excel. Amounts are left as numbers.
                return ! $this->isMoney($key) && preg_match('/^[=+\-@\t\r]/', $value) ? "'".$value : $value;
            }, array_keys($this->columns)));
        }
        foreach ($this->notes as $note) {
            fputcsv($out, [$note]);
        }
    }
}
