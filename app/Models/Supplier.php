<?php

namespace App\Models;

use App\Exceptions\AccountingException;
use App\Models\Concerns\KeepsAccountingRecords;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Supplier extends Model
{
    use KeepsAccountingRecords, LogsActivity, SoftDeletes;

    private const PARTY = 'supplier';

    protected $fillable = [
        'name',
        'is_factory',
        'is_vendor',
        'address',
        'city',
        'country',
        'remarks',
        'status',
    ];

    protected $casts = [
        'status' => 'boolean',
        'is_factory' => 'boolean',
        'is_vendor' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    protected static function booted(): void
    {
        static::updating(function (self $supplier) {
            if ($supplier->isDirty('is_vendor') && ! $supplier->is_vendor && $supplier->hasAccountingRecords()) {
                throw new AccountingException("{$supplier->name} has bills, payments or purchase orders, so they must stay a vendor.");
            }
        });
    }

    public function getDisplayNameAttribute(): string
    {
        return $this->name;
    }

    private function accountingDocuments(): bool
    {
        return SupplierBill::query()->where('supplier_id', $this->id)->exists() || PurchaseOrder::query()->where('supplier_id', $this->id)->exists();
    }

    /** Factories we inspect: the only suppliers offered on samples, orders and movements. */
    public function scopeFactories($query)
    {
        return $query->where('is_factory', true);
    }

    /** Companies we owe money to: bills, payments and purchase orders. */
    public function scopeVendors($query)
    {
        return $query->where('is_vendor', true);
    }

    public function samples()
    {
        return $this->hasMany(Sample::class);
    }

    public function customers()
    {
        return $this->belongsToMany(Customer::class, 'customer_supplier');
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
