<?php

namespace App\Models;

use App\Models\Concerns\HasWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Reduces what a customer owes on one issued invoice. */
class CreditNote extends Model
{
    use HasWorkflow, LogsActivity;

    protected $fillable = ['number', 'customer_invoice_id', 'credit_date', 'amount', 'tax_amount', 'base_amount', 'ledger_account_id', 'reason'];

    protected $casts = ['credit_date' => 'date', 'amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'base_amount' => 'decimal:2'];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function documentLabel(): string
    {
        return $this->number;
    }

    /** The PKR value is fixed when it is posted. */
    public function changeableAfterDraft(): array
    {
        return $this->getOriginal('doc_status') === 'Approved' ? ['base_amount'] : [];
    }

    public function syncStatus(): void
    {
        $this->invoice()->first()->syncStatus();
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CustomerInvoice::class, 'customer_invoice_id')->withTrashed();
    }

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }
}
