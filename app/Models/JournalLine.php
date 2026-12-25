<?php

namespace App\Models;

use App\Exceptions\AccountingException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalLine extends Model
{
    protected $fillable = [
        'journal_entry_id', 'line_no', 'ledger_account_id', 'debit', 'credit', 'currency', 'fc_debit', 'fc_credit',
        'exchange_rate', 'party_type', 'party_id', 'description',
    ];

    protected $casts = [
        'debit' => 'decimal:2', 'credit' => 'decimal:2', 'fc_debit' => 'decimal:2', 'fc_credit' => 'decimal:2',
        'exchange_rate' => 'decimal:6',
    ];

    protected static function booted(): void
    {
        $refuse = fn () => throw new AccountingException('A posted journal can\'t be changed or deleted. Correct it with a reversal.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }
}
