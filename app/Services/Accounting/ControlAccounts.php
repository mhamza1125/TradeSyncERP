<?php

namespace App\Services\Accounting;

use App\Models\CustomerInvoice;
use App\Models\EmployeeLoan;
use App\Models\SupplierBill;
use App\Services\Payroll\LoanService;
use Illuminate\Support\Facades\DB;

/** Does every control account in the general ledger agree with the documents behind it? */
class ControlAccounts
{
    public function __construct(
        private readonly BalanceService $balances,
        private readonly DocumentBalances $documents,
        private readonly AccountingSettings $settings,
        private readonly LoanService $loans,
    ) {}

    /** @return list<array{purpose: string, name: string, book: string, documents: string, gap: string}> */
    public function compare(string $date): array
    {
        $rows = [];
        foreach (['receivables' => CustomerInvoice::class, 'payables' => SupplierBill::class] as $purpose => $class) {
            $account = $this->settings->account($purpose);
            $book = $this->balances->balance($account, $date);
            $rows[] = $this->row($purpose, $account->label, $purpose === 'payables' ? Money::neg($book) : $book, Money::sum($this->documents->open($class, $date)->pluck('base')->all()));
        }
        // Loans, advances and unpaid salaries, from the payroll documents.
        $kinds = EmployeeLoan::query()->pluck('kind', 'id');
        $balances = $this->loans->balances(null, $date);
        foreach (['loan' => 'employee_loans', 'advance' => 'salary_advances'] as $kind => $purpose) {
            $account = $this->settings->account($purpose);
            $rows[] = $this->row($purpose, $account->label, $this->balances->balance($account, $date), Money::sum($balances->filter(fn ($b, $id) => $kinds[$id] === $kind)->all()));
        }
        $account = $this->settings->account('salaries_payable');
        $rows[] = $this->row('salaries_payable', $account->label, Money::neg($this->balances->balance($account, $date)), $this->unpaidSalaries($date));

        return $rows;
    }

    /** Net pay of posted payrolls less what was paid, on a date. */
    private function unpaidSalaries(string $date): string
    {
        $on = fn ($q, string $doc, string $day) => $q->where("{$doc}.{$day}", '<=', $date)
            ->where(fn ($q) => $q->where("{$doc}.doc_status", 'Posted')->orWhere(fn ($q) => $q->where("{$doc}.doc_status", 'Reversed')->where("{$doc}.reversed_on", '>', $date)));

        return Money::sub(
            $on(DB::table('payroll_runs AS r'), 'r', 'run_date')->sum('r.net'),
            $on(DB::table('payroll_payment_lines AS l')->join('payroll_payments AS p', 'p.id', '=', 'l.payroll_payment_id')->join('vouchers AS v', 'v.id', '=', 'p.voucher_id'), 'v', 'voucher_date')->sum('l.amount'),
        );
    }

    private function row(string $purpose, string $name, string $book, string $documents): array
    {
        return compact('purpose', 'name', 'book', 'documents') + ['gap' => Money::sub($documents, $book)];
    }
}
