<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VoucherLine extends Model
{
    protected $fillable = [
        'voucher_id', 'line_no', 'ledger_account_id', 'party_type', 'party_id', 'description',
        'currency', 'exchange_rate', 'debit', 'credit', 'base_debit', 'base_credit',
    ];

    protected $casts = [
        'exchange_rate' => 'decimal:6', 'debit' => 'decimal:2', 'credit' => 'decimal:2',
        'base_debit' => 'decimal:2', 'base_credit' => 'decimal:2',
    ];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }
}
