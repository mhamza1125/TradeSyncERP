<?php

namespace App\Models;

use App\Models\Concerns\HasWorkflow;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Voucher extends Model
{
    use HasWorkflow, LogsActivity;

    public const TYPES = [
        'CPV' => 'Cash payment voucher', 'BPV' => 'Bank payment voucher', 'CRV' => 'Cash receipt voucher',
        'BRV' => 'Bank receipt voucher', 'JV' => 'Journal voucher', 'CONTRA' => 'Contra (cash/bank transfer)',
        'OB' => 'Opening balances',
    ];

    public const PAYMENTS = ['CPV', 'BPV'];

    public const RECEIPTS = ['CRV', 'BRV'];

    /** Purposes that show what a person earns, borrows or is paid (salary-figures.view). */
    public const SALARY_PURPOSES = ['loan', 'loan_repayment', 'salary_advance', 'payroll', 'old_salary'];

    protected $fillable = [
        'number', 'type', 'voucher_date', 'account_id', 'to_account_id', 'currency', 'exchange_rate', 'total', 'base_total',
        'to_amount', 'paid_to', 'cheque_no', 'cheque_date', 'narration', 'purpose', 'source_type', 'source_id', 'legacy_ref',
    ];

    protected $casts = [
        'voucher_date' => 'date', 'cheque_date' => 'date', 'exchange_rate' => 'decimal:6',
        'total' => 'decimal:2', 'base_total' => 'decimal:2', 'to_amount' => 'decimal:2',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logFillable()->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    public function documentLabel(): string
    {
        return $this->number;
    }

    public function lines(): HasMany
    {
        return $this->hasMany(VoucherLine::class)->orderBy('line_no');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    public function isPayment(): bool
    {
        return in_array($this->type, self::PAYMENTS, true);
    }

    public function isReceipt(): bool
    {
        return in_array($this->type, self::RECEIPTS, true);
    }

    /**
     * The live bank payment that already uses this cheque or transfer reference from the same account, if any.
     * Cancelled and reversed vouchers free their number again; spaces and capitals are ignored.
     */
    public static function chequeUsedOn(int $accountId, string $chequeNo, ?int $exceptId = null): ?self
    {
        $chequeNo = strtolower(trim($chequeNo));
        if ($chequeNo === '') {
            return null;
        }

        return self::query()->where('type', 'BPV')->where('account_id', $accountId)
            ->whereNotIn('doc_status', ['Cancelled', 'Reversed'])
            ->whereRaw('LOWER(TRIM(cheque_no)) = ?', [$chequeNo])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->first();
    }

    /** The description, or when none was typed: the accounts it touches and the payee. */
    public function describe(): string
    {
        if ($this->narration) {
            return $this->narration;
        }
        if ($this->type === 'CONTRA') {
            return "Transfer from {$this->account?->account_name} to {$this->toAccount?->account_name}";
        }
        $text = $this->lines->pluck('description')->filter()->unique()->take(2)->implode(', ') ?: $this->lines->map(fn ($l) => $l->ledgerAccount->name)->unique()->take(3)->implode(', ');

        return $text.($this->paid_to ? ($this->isReceipt() ? ', from ' : ', to ').$this->paid_to : '');
    }

    /** Only a voucher entered by hand can be edited; the others belong to a receipt, loan, salary payment … */
    public function isEditable(): bool
    {
        return $this->isDraft() && $this->purpose === 'general';
    }

    public function isSalary(): bool
    {
        return in_array($this->purpose, self::SALARY_PURPOSES, true);
    }

    public function visibleTo(User $user): bool
    {
        return ! $this->isSalary() || $user->can('salary-figures.view');
    }

    public static function typeFor(Account $account, bool $payment): string
    {
        return $account->account_type === 'Bank' ? ($payment ? 'BPV' : 'BRV') : ($payment ? 'CPV' : 'CRV');
    }
}
