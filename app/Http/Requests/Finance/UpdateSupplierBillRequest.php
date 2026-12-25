<?php

namespace App\Http\Requests\Finance;

class UpdateSupplierBillRequest extends StoreSupplierBillRequest
{
    protected function permission(): string
    {
        return 'supplier-bills.edit';
    }
}
