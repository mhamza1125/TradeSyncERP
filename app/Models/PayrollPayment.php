<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A payment of salaries by one voucher, for one or many employees of a run. */
class PayrollPayment extends Model
{
    protected $fillable = ['payroll_run_id', 'voucher_id', 'created_by'];

    protected $casts = [];

    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollPaymentLine::class);
    }
}
