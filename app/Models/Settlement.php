<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money received from a customer or paid to a supplier (kind "money"), an advance used against documents
 * ("apply_advance"), or an advance paid back ("refund"). Always has one voucher, which holds its state.
 */
class Settlement extends Model
{
    protected $fillable = [
        'voucher_id', 'party_type', 'party_id', 'kind', 'settle_date', 'account_id', 'currency', 'exchange_rate', 'amount', 'withholding_tax',
        'deduction', 'deduction_account_id', 'advance', 'bank_charges', 'bank_amount', 'remarks', 'created_by',
    ];

    protected $casts = [
        'party_id' => 'integer', 'account_id' => 'integer', 'deduction_account_id' => 'integer', 'voucher_id' => 'integer',
        'settle_date' => 'date', 'exchange_rate' => 'decimal:6', 'amount' => 'decimal:2', 'withholding_tax' => 'decimal:2',
        'deduction' => 'decimal:2', 'advance' => 'decimal:2', 'bank_charges' => 'decimal:2', 'bank_amount' => 'decimal:2',
    ];

    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'party_id')->withTrashed();
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'party_id')->withTrashed();
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(SettlementAllocation::class);
    }

    public function isCustomer(): bool
    {
        return $this->party_type === 'customer';
    }

    public function partyName(): string
    {
        return $this->isCustomer() ? $this->customer->display_name : $this->supplier->name;
    }

    /** Money comes in from a customer's receipt and from a supplier's refund. */
    public function isMoneyIn(): bool
    {
        return $this->isCustomer() === ($this->kind === 'money');
    }

    public function title(): string
    {
        return match ($this->kind) {
            'money' => $this->isCustomer() ? 'Customer receipt' : 'Supplier payment',
            'apply_advance' => 'Advance used',
            default => $this->isCustomer() ? 'Refund to customer' : 'Refund from supplier',
        };
    }
}
