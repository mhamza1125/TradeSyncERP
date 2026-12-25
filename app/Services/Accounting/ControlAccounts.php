<?php

namespace App\Services\Accounting;

use App\Models\CustomerInvoice;
use App\Models\SupplierBill;

/** Does every control account in the general ledger agree with the documents behind it? */
class ControlAccounts
{
    public function __construct(
        private readonly BalanceService $balances,
        private readonly DocumentBalances $documents,
        private readonly AccountingSettings $settings,
    ) {}

    /** @return list<array{name: string, book: string, documents: string, gap: string}> */
    public function compare(string $date): array
    {
        $rows = [];
        foreach (['receivables' => CustomerInvoice::class, 'payables' => SupplierBill::class] as $purpose => $class) {
            $account = $this->settings->account($purpose);
            $book = $this->balances->balance($account, $date);
            $rows[] = $this->row($account->label, $purpose === 'payables' ? Money::neg($book) : $book, Money::sum($this->documents->open($class, $date)->pluck('base')->all()));
        }

        return $rows;
    }

    private function row(string $name, string $book, string $documents): array
    {
        return compact('name', 'book', 'documents') + ['gap' => Money::sub($documents, $book)];
    }
}
