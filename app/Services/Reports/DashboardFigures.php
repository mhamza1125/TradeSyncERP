<?php

namespace App\Services\Reports;

use App\Exceptions\AccountingException;
use App\Models\CustomerInvoice;
use App\Models\JournalEntry;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\Money;

/** Finance figures on the dashboard, all from the journals. */
class DashboardFigures
{
    public function __construct(private readonly BalanceService $balances, private readonly AccountingSettings $settings) {}

    /** What customers owe, before unused advances. @return array<string, string> by currency */
    public function receivable(): array
    {
        return $this->byCurrency(fn ($q) => $q);
    }

    /** Invoices issued so far, without reversed ones. @return array<string, string> by currency */
    public function invoiced(): array
    {
        return $this->byCurrency(fn ($q) => $q->where('je.source_type', (new CustomerInvoice)->getMorphClass()));
    }

    /** Money received from customers, in PKR, less reversed receipts. */
    public function received(string $from, string $to): string
    {
        return Money::of($this->balances->lines(null, $to)->where('je.entry_date', '>=', $from)->where('je.source_type', (new Voucher)->getMorphClass())
            ->join('accounts AS c', 'c.ledger_account_id', '=', 'jl.ledger_account_id')
            ->join('settlements AS s', 's.voucher_id', '=', 'je.source_id')->where('s.party_type', 'customer')->where('s.kind', 'money')
            ->selectRaw('COALESCE(SUM(jl.debit - jl.credit), 0) AS s')->value('s'));
    }

    public function expenses(string $from, string $to): string
    {
        return Money::of($this->balances->lines(null, $to)->where('je.entry_date', '>=', $from)->where('je.type', '<>', JournalEntry::CLOSING)
            ->join('ledger_accounts AS a', 'a.id', '=', 'jl.ledger_account_id')->where('a.type', 'Expense')->selectRaw('COALESCE(SUM(jl.debit - jl.credit), 0) AS s')->value('s'));
    }

    private function byCurrency(callable $filter): array
    {
        try {
            $receivables = $this->settings->account('receivables');
        } catch (AccountingException) {
            return []; // the chart of accounts isn't set up yet; the dashboard must still open
        }

        return $filter($this->balances->lines($receivables))->groupBy('jl.currency')->orderBy('jl.currency')
            ->selectRaw('jl.currency, SUM(jl.fc_debit - jl.fc_credit) AS s')->pluck('s', 'currency')->map(fn ($v) => Money::of($v))->reject(fn ($v) => Money::isZero($v))->all();
    }
}
