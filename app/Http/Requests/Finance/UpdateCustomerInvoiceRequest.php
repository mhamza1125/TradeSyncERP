<?php

namespace App\Http\Requests\Finance;

class UpdateCustomerInvoiceRequest extends StoreCustomerInvoiceRequest
{
    protected function permission(): string
    {
        return 'customer-invoices.edit';
    }
}
