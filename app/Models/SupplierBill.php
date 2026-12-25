<?php

namespace App\Models;

use App\Models\Concerns\HasWorkflow;
use App\Models\Concerns\IsSettled;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class SupplierBill extends Model
{
    use HasWorkflow, IsSettled, LogsActivity {
        IsSettled::changeableAfterDraft insteadof HasWorkflow;
    }

    protected $fillable = [
        'number', 'supplier_id', 'purchase_order_id', 'supplier_reference', 'bill_date', 'due_date', 'currency_code', 'exchange_rate',
        'total_amount', 'base_total', 'amount_paid', 'amount_due', 'status', 'is_opening', 'remarks',
    ];

    protected $casts = [
        'bill_date' => 'date', 'due_date' => 'date', 'exchange_rate' => 'decimal:6', 'total_amount' => 'decimal:2', 'base_total' => 'decimal:2',
        'amount_paid' => 'decimal:2', 'amount_due' => 'decimal:2', 'is_opening' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function documentLabel(): string
    {
        return $this->number;
    }

    public function openStatus(): string
    {
        return 'Unpaid';
    }

    public function documentDate(): string
    {
        return $this->bill_date->toDateString();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class)->withTrashed();
    }

    public function lines(): HasMany
    {
        return $this->hasMany(SupplierBillLine::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
