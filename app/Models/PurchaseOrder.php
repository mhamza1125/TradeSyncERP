<?php

namespace App\Models;

use App\Services\Accounting\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class PurchaseOrder extends Model
{
    use LogsActivity, SoftDeletes;

    const STATUS_UNPAID = 'Unpaid';

    const STATUS_PARTIALLY_PAID = 'Partially Paid';

    const STATUS_PAID = 'Paid';

    const STATUSES = [self::STATUS_UNPAID, self::STATUS_PARTIALLY_PAID, self::STATUS_PAID];

    protected $fillable = [
        'po_number',
        'supplier_id',
        'po_date',
        'total_amount',
        'amount_paid',
        'amount_due',
        'status',
        'remarks',
    ];

    protected $casts = [
        'po_date' => 'date',
        'total_amount' => 'decimal:2',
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

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function supplier()
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    public function bills()
    {
        return $this->hasMany(SupplierBill::class);
    }

    /** Bills that count against the order: everything not cancelled or reversed. */
    public function liveBills()
    {
        return $this->bills()->whereNotIn('doc_status', ['Cancelled', 'Reversed']);
    }

    /** Payments recorded directly against this PO before supplier bills existed. */
    public function expenses()
    {
        return $this->hasMany(Expense::class)->latest('expense_date');
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** Billed so far, counting payments made before supplier bills existed. */
    public function billed(?int $exceptBillId = null): string
    {
        $bills = $this->liveBills()->when($exceptBillId, fn ($q) => $q->whereKeyNot($exceptBillId))->sum('total_amount');

        return Money::add((string) $bills, (string) $this->expenses()->notVoided()->sum('amount'));
    }

    public function unbilled(?int $exceptBillId = null): string
    {
        return Money::max(Money::sub($this->total_amount, $this->billed($exceptBillId)), '0');
    }

    /** An order owes nothing by itself: its state is how much of it has been billed. */
    public static function billingStatus(string $total, string $billed): string
    {
        return match (true) {
            Money::isZero($billed) => 'Open',
            Money::cmp($billed, $total) < 0 => 'Partly billed',
            default => 'Billed',
        };
    }
}
