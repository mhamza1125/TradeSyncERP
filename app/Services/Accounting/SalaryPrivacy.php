<?php

namespace App\Services\Accounting;

use App\Models\PayrollRun;
use App\Models\Voucher;
use Illuminate\Support\Collection;

/** Journals of salaries, loans and advances, as seen by someone without salary-figures.view (docs/DECISIONS.md V5, R8). */
class SalaryPrivacy
{
    public const TEXT = 'Salary, loan or advance';

    public function applies(): bool
    {
        return ! auth()->user()?->can('salary-figures.view');
    }

    /** Limits a query on journal_entries to (or, with $not, away from) entries of payrolls and salary vouchers. */
    public function scope($query, bool $not = false, string $table = 'journal_entries')
    {
        $salary = fn ($q) => $q->where("{$table}.source_type", (new PayrollRun)->getMorphClass())->orWhere(fn ($q) => $q
            ->where("{$table}.source_type", (new Voucher)->getMorphClass())
            ->whereIn("{$table}.source_id", Voucher::query()->whereIn('purpose', Voucher::SALARY_PURPOSES)->select('id')));

        return $not ? $query->where(fn ($q) => $q->whereNull("{$table}.source_type")->orWhereNot($salary)) : $query->where($salary);
    }

    /**
     * Report rows with narration, source_type and source_id. The text of salary entries is replaced, and their lines on
     * accounts kept per employee become one total per account, so nobody's own amount is shown.
     */
    public function hide(Collection $rows): Collection
    {
        if (! $this->applies()) {
            return $rows;
        }
        $vouchers = Voucher::query()->whereIn('purpose', Voucher::SALARY_PURPOSES)
            ->whereIn('id', $rows->where('source_type', (new Voucher)->getMorphClass())->pluck('source_id')->unique())->pluck('id')->flip();
        $result = [];
        foreach ($rows as $i => $row) {
            if ($row->source_type === (new PayrollRun)->getMorphClass() || ($row->source_type === (new Voucher)->getMorphClass() && isset($vouchers[$row->source_id]))) {
                $row->narration = self::TEXT;
                $row->description = null;
            }
            $key = ($row->control ?? null) === 'employee' ? "{$row->entry_id}:{$row->account}" : "row:{$i}";
            if (! isset($result[$key])) {
                $result[$key] = $row;
                if (($row->control ?? null) === 'employee') {
                    $row->party_type = $row->party_id = null;
                }

                continue;
            }
            foreach (['debit', 'credit', 'fc_debit', 'fc_credit'] as $field) {
                $result[$key]->$field = Money::add($result[$key]->$field, $row->$field);
            }
        }

        return collect(array_values($result));
    }
}
