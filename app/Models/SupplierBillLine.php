<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierBillLine extends Model
{
    protected $fillable = ['supplier_bill_id', 'ledger_account_id', 'description', 'amount', 'base_amount'];

    protected $casts = ['amount' => 'decimal:2', 'base_amount' => 'decimal:2'];

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }
}
