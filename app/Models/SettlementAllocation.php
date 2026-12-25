<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SettlementAllocation extends Model
{
    protected $fillable = ['settlement_id', 'document_type', 'document_id', 'amount', 'base_amount'];

    protected $casts = ['amount' => 'decimal:2', 'base_amount' => 'decimal:2'];

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class);
    }

    public function document(): MorphTo
    {
        return $this->morphTo();
    }
}
