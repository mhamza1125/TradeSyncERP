<?php

namespace App\Services\Accounting;

use Illuminate\Database\Eloquent\Model;

/** Dr the expense accounts on the bill, Cr Payables. An opening bill debits Opening balance equity instead. */
class SupplierBillPoster extends SettledDocumentPoster
{
    public function draft(Model $document): JournalDraft
    {
        $fc = ['currency' => $document->currency_code, 'rate' => $document->exchange_rate];
        $draft = new JournalDraft($document->documentDate(), 'BILL', "bill:{$document->id}:post", trim("Bill {$document->number} {$document->supplier_reference}"), $document, $document->number);
        if ($document->is_opening) {
            $draft->debit($this->settings->account('opening_balance_equity'), $document->base_total);
        } else {
            foreach ($document->lines()->with('ledgerAccount')->get() as $line) {
                $draft->debit($line->ledgerAccount, $line->base_amount, $fc + ['fc' => $line->amount, 'party_type' => 'supplier', 'party_id' => $document->supplier_id, 'description' => $line->description]);
            }
        }

        return $draft->credit($this->settings->account('payables'), $document->base_total, $fc + ['fc' => $document->total_amount, 'party_type' => 'supplier', 'party_id' => $document->supplier_id]);
    }
}
