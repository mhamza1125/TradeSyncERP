<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cash counted at the end of a month, next to what the books said. */
class CashCount extends Model
{
    protected $fillable = ['fiscal_period_id', 'account_id', 'book_balance', 'counted', 'note', 'counted_by'];

    protected $casts = ['book_balance' => 'decimal:2', 'counted' => 'decimal:2'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
