<?php

namespace App\Services\Finance;

use App\Exceptions\AccountingException;
use App\Models\CustomerInvoice;
use App\Services\Accounting\Money;
use Illuminate\Support\Facades\DB;

/** Creates and changes draft invoices. Issuing (approve and post) is DocumentWorkflow + CustomerInvoicePoster. */
class CustomerInvoiceService
{
    public function __construct(private readonly InvoiceNumberService $numbers) {}

    public function save(array $data, ?CustomerInvoice $invoice = null): CustomerInvoice
    {
        return DB::transaction(function () use ($data, $invoice) {
            if ($invoice) {
                $invoice = CustomerInvoice::query()->lockForUpdate()->findOrFail($invoice->id);
                if (! $invoice->isDraft()) {
                    throw new AccountingException("{$invoice->invoice_number} can't be changed any more. Use a credit note or a reversal.");
                }
            }
            $items = $data['items'];
            unset($data['items']);
            $data['subtotal'] = Money::sum(array_column($items, 'amount'));
            $data['tax_amount'] = Money::of($data['tax_amount'] ?? '0');
            $data['discount_amount'] = Money::of($data['discount_amount'] ?? '0');
            $data['total_amount'] = Money::sub(Money::add($data['subtotal'], $data['tax_amount']), $data['discount_amount']);
            $data['base_total'] = Money::mul($data['total_amount'], $data['exchange_rate']);
            $data['amount_due'] = $data['total_amount'];

            if ($invoice) {
                $invoice->update($data + ['updated_by' => auth()->id()]);
                $invoice->items()->delete();
            } else {
                $invoice = CustomerInvoice::create($data + ['invoice_number' => $this->numbers->generateNext(), 'status' => 'Draft', 'doc_status' => 'Draft', 'created_by' => auth()->id()]);
            }
            $invoice->items()->createMany($items);

            return $invoice;
        }, 3);
    }
}
