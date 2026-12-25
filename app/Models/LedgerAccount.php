<?php

namespace App\Models;

use App\Exceptions\AccountingException;
use App\Services\Accounting\AccountingSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** One account in the chart of accounts. Groups only give subtotals; journals post to the lowest level. */
class LedgerAccount extends Model
{
    use LogsActivity;

    public const TYPES = ['Asset', 'Liability', 'Equity', 'Income', 'Expense'];

    /** Balance-sheet types carry forward; the others are closed to retained earnings each year. */
    public const PROFIT_TYPES = ['Income', 'Expense'];

    protected $fillable = [
        'code', 'name', 'type', 'parent_id', 'is_group', 'party_type', 'is_active', 'system_key', 'legacy_ref', 'description',
    ];

    protected $casts = ['is_group' => 'boolean', 'is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::deleting(function (self $account) {
            if ($account->isUsed() || $account->system_key || app(AccountingSettings::class)->uses($account) || $account->children()->exists() || $account->cashBankAccount()->exists()) {
                throw new AccountingException("{$account->label} is in use, so it can't be deleted. Deactivate it instead.");
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** The Cash/Bank account this ledger account belongs to, if any. */
    public function cashBankAccount(): HasOne
    {
        return $this->hasOne(Account::class);
    }

    public function scopePostable($query)
    {
        return $query->where('is_group', false)->where('is_active', true);
    }

    /** Accounts a person may choose on a manual voucher line: not cash/bank, not control accounts. */
    public function scopeManual($query)
    {
        return $query->postable()->whereNull('party_type')->whereDoesntHave('cashBankAccount');
    }

    public function isUsed(): bool
    {
        return $this->lines()->exists();
    }

    public function getLabelAttribute(): string
    {
        return "{$this->code} {$this->name}";
    }

    /** Assets and expenses grow with debits; the rest with credits. */
    public function isDebitNature(): bool
    {
        return in_array($this->type, ['Asset', 'Expense'], true);
    }
}
