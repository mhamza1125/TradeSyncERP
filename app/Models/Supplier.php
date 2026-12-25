<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Supplier extends Model
{
    use LogsActivity, SoftDeletes;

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
