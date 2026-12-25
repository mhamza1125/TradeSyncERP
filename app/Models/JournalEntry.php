<?php

namespace App\Models;

use App\Exceptions\AccountingException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** A posted journal. Created only by App\Services\Accounting\PostingService; never edited or deleted. */
class JournalEntry extends Model
{
    public const CLOSING = 'CLOSING';

    protected $fillable = [
        'number', 'entry_date', 'fiscal_period_id', 'type', 'posting_key', 'source_type', 'source_id',
        'reference', 'narration', 'reversal_of_id', 'is_converted', 'created_by',
    ];

    protected $casts = ['entry_date' => 'date', 'is_converted' => 'boolean'];

    protected static function booted(): void
    {
        $refuse = fn () => throw new AccountingException('A posted journal can\'t be changed or deleted. Correct it with a reversal.');
        static::updating($refuse);
        static::deleting($refuse);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('line_no');
    }

    public function period(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class, 'fiscal_period_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function reversedBy(): HasOne
    {
        return $this->hasOne(self::class, 'reversal_of_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
