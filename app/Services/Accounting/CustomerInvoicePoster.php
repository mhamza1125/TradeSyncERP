<?php

namespace App\Services\Accounting;

use Illuminate\Database\Eloquent\Model;

/** Dr Receivables, Cr Inspection income and any sales tax. An opening invoice credits Opening balance equity instead. */
class CustomerInvoicePoster extends SettledDocumentPoster
{
    public function draft(Model $document): JournalDraft
    {
        $rate = $document->exchange_rate;
        $fc = ['currency' => $document->currency_code, 'rate' => $rate];
        $draft = new JournalDraft($document->documentDate(), 'INVOICE', "invoice:{$document->id}:post", "Invoice {$document->invoice_number}", $document, $document->invoice_number);
        $draft->debit($this->settings->account('receivables'), $document->base_total, $fc + ['fc' => $document->total_amount, 'party_type' => 'customer', 'party_id' => $document->customer_id]);

        if ($document->is_opening) {
            return $draft->credit($this->settings->account('opening_balance_equity'), $document->base_total);
        }
        $tax = Money::mul($document->tax_amount, $rate);
        $party = ['party_type' => 'customer', 'party_id' => $document->customer_id];

        return $draft
            ->credit($this->settings->account('inspection_income'), Money::sub($document->base_total, $tax), $fc + $party + ['fc' => Money::sub($document->total_amount, $document->tax_amount)])
            ->credit($this->settings->account('sales_tax_payable'), $tax, $fc + $party + ['fc' => $document->tax_amount]);
    }
}
