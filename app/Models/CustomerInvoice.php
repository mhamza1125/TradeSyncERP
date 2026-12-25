<?php

namespace App\Models;

use App\Models\Concerns\HasWorkflow;
use App\Models\Concerns\IsSettled;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class CustomerInvoice extends Model
{
    use HasWorkflow, IsSettled, LogsActivity, SoftDeletes {
        IsSettled::changeableAfterDraft insteadof HasWorkflow;
    }

    protected $fillable = [
        'invoice_number',
        'customer_id',
        'bank_id',
        'currency_code',
        'exchange_rate',
        'invoice_date',
        'due_date',
        'subtotal',
        'tax_amount',
        'discount_amount',
        'total_amount',
        'base_total',
        'amount_paid',
        'amount_credited',
        'is_opening',
        'amount_due',
        'status',
        'remarks',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'exchange_rate' => 'decimal:6',
        'base_total' => 'decimal:2',
        'amount_credited' => 'decimal:2',
        'is_opening' => 'boolean',
        'amount_paid' => 'decimal:2',
        'amount_due' => 'decimal:2',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function documentLabel(): string
    {
        return $this->invoice_number;
    }

    /** Status of an issued invoice nobody has paid anything on yet. */
    public function openStatus(): string
    {
        return 'Sent';
    }

    public function documentDate(): string
    {
        return $this->invoice_date->toDateString();
    }

    /** Made before double-entry and not converted yet: readable, but nothing can be done with it. */
    public function isLegacy(): bool
    {
        return $this->doc_status === null;
    }

    /** The invoice's own currency; invoices made before double-entry used the customer's. */
    public function getCurrencyAttribute(): string
    {
        return $this->currency_code ?? $this->customer?->currency?->currency_code ?? 'PKR';
    }

    /** Sales tax that earlier credit notes have not taken back yet. */
    public function creditableTax(): string
    {
        return Money::sub($this->tax_amount, (string) $this->creditNotes()->where('doc_status', 'Posted')->sharedLock()->sum('tax_amount'));
    }

    public function creditNotes()
    {
        return $this->hasMany(CreditNote::class)->orderBy('credit_date');
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class);
    }

    public function items()
    {
        return $this->hasMany(CustomerInvoiceItem::class)->orderBy('id');
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** Overdue is derived, never typed: past due, money still owed, not Paid/Cancelled (audit F-16; docs/FINANCE_RULES.md). */
    public function scopeOverdue($query)
    {
        return $query->whereNotIn($this->qualifyColumn('status'), ['Paid', 'Cancelled'])
            ->where(fn ($q) => $q->whereNull($this->qualifyColumn('doc_status'))->orWhere($this->qualifyColumn('doc_status'), 'Posted')) // a draft is not owed yet
            ->where($this->qualifyColumn('amount_due'), '>', 0)
            ->whereDate($this->qualifyColumn('due_date'), '<', app(AccountingSettings::class)->today());
    }

    public function isOverdue(): bool
    {
        return ! in_array($this->status, ['Paid', 'Cancelled'], true)
            && in_array($this->doc_status, [null, 'Posted'], true)
            && bccomp((string) $this->amount_due, '0', 2) > 0
            && $this->due_date !== null && $this->due_date->toDateString() < app(AccountingSettings::class)->today();
    }

    /** Status to show: the stored status, or "Overdue" when that is derived. */
    public function getDisplayStatusAttribute(): string
    {
        return match (true) {
            $this->isOverdue() => 'Overdue',
            $this->status === 'Paid' && bccomp((string) $this->amount_paid, '0', 2) === 0 && bccomp((string) $this->amount_credited, '0', 2) > 0 => 'Credited',
            default => (string) $this->status,
        };
    }
}
