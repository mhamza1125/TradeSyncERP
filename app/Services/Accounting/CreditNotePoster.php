<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\CustomerInvoice;
use App\Models\JournalEntry;
use Illuminate\Database\Eloquent\Model;

/** Dr income (or another chosen account) and sales tax, Cr Receivables, at the invoice's own rate. */
class CreditNotePoster implements DocumentPoster
{
    public function __construct(
        private readonly PostingService $posting,
        private readonly AccountingSettings $settings,
        private readonly DocumentBalances $balances,
    ) {}

    public function post(Model $document): ?JournalEntry
    {
        $invoice = CustomerInvoice::query()->lockForUpdate()->findOrFail($document->customer_invoice_id);
        [$due] = $this->balances->outstanding($invoice);
        if (Money::cmp($document->amount, $due) > 0) {
            throw new AccountingException("Only {$invoice->currency_code} ".Money::format($due)." is owed on {$invoice->invoice_number}.");
        }
        if (Money::cmp($document->tax_amount, $invoice->creditableTax()) > 0) {
            throw new AccountingException("Another credit note has already taken back the sales tax of {$invoice->invoice_number}. Correct the tax part.");
        }
        if ($document->credit_date->toDateString() < $invoice->documentDate()) {
            throw new AccountingException('The credit note can\'t be dated before the invoice.');
        }
        $base = $this->balances->bookValue($invoice, $document->amount);
        $document->base_amount = $base;
        $document->save();

        $tax = Money::mul($document->tax_amount, $invoice->exchange_rate);
        $extra = ['currency' => $invoice->currency_code, 'rate' => $invoice->exchange_rate, 'party_type' => 'customer', 'party_id' => $invoice->customer_id];
        $draft = new JournalDraft($document->credit_date->toDateString(), 'CREDIT', "credit:{$document->id}:post",
            "Credit note {$document->number} for {$invoice->invoice_number}: {$document->reason}", $document, $document->number);
        $draft->debit($document->ledgerAccount, Money::sub($base, $tax), $extra + ['fc' => Money::sub($document->amount, $document->tax_amount)])
            ->debit($this->settings->account('sales_tax_payable'), $tax, $extra + ['fc' => $document->tax_amount])
            ->credit($this->settings->account('receivables'), $base, $extra + ['fc' => $document->amount]);

        return $this->posting->post($draft);
    }

    public function reverse(Model $document, string $date, string $reason): ?JournalEntry
    {
        return $this->posting->reverse($document->journalEntry, $date, $reason);
    }

    public function saved(Model $document): void
    {
        $document->syncStatus();
    }
}
