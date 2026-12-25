<?php

namespace App\Models;

use App\Exceptions\AccountingException;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\ChartOfAccountsService;
use App\Services\Accounting\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Account extends Model
{
    use LogsActivity;

    protected $fillable = [
        'account_name',
        'account_type',
        'bank_id',
        'account_number',
        'currency',
        'opening_balance',
        'overdraft_limit',
        'status',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'overdraft_limit' => 'decimal:2',
        'status' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Every cash/bank account has its own account in the chart (skipped until the chart is seeded).
        static::created(function (self $account) {
            $chart = app(ChartOfAccountsService::class);
            if ($chart->isReady()) {
                $chart->linkCashBank($account);
            }
        });
        static::updating(function (self $account) {
            // After use, these would rewrite what past entries mean (docs/FINANCE_RULES.md). Old transactions alone don't
            // count: the conversion reads the corrected values.
            if ($account->isDirty(['currency', 'account_type']) && $account->hasVouchers()) {
                throw new AccountingException('This account has entries, so its currency and type can\'t change. Add a new account instead.');
            }
            if ($account->isDirty('status') && ! $account->status && ! Money::isZero(app(BalanceService::class)->cash($account))) {
                throw new AccountingException("{$account->account_name} still has a balance. Move it with a contra voucher before deactivating the account.");
            }
        });
        // One name, status and group for both.
        static::updated(function (self $account) {
            $ledger = $account->ledgerAccount;
            if ($ledger && $account->wasChanged('account_type')) {
                app(ChartOfAccountsService::class)->regroupCashBank($account, $ledger);
            }
            if ($ledger && $account->wasChanged(['account_name', 'status'])) {
                $ledger->update(['name' => $account->account_name, 'is_active' => $account->status]);
            }
        });
    }

    /** Has journal entries or vouchers, drafts included. */
    public function hasVouchers(): bool
    {
        return $this->ledgerAccount?->isUsed() || Voucher::query()->where('account_id', $this->id)->orWhere('to_account_id', $this->id)->exists();
    }

    public function ledgerAccount(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function bank()
    {
        return $this->belongsTo(Bank::class);
    }

    public function debitTransactions()
    {
        return $this->hasMany(Transaction::class, 'debit_account_id');
    }

    public function creditTransactions()
    {
        return $this->hasMany(Transaction::class, 'credit_account_id');
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class);
    }

    public function salaryRuns()
    {
        return $this->hasMany(SalaryRun::class);
    }

    public function customerPayments()
    {
        return $this->hasMany(CustomerPayment::class);
    }

    public function attachments()
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
