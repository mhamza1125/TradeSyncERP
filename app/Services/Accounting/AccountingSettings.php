<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\AccountingSetting;
use App\Models\LedgerAccount;
use Carbon\CarbonImmutable;

/** Company-wide accounting settings and the account mappings ("which account does X post to"). */
class AccountingSettings
{
    /** Mapping key => [label, system_key of the seeded default]. */
    public const ACCOUNT_MAP = [
        'receivables' => 'Customer receivables',
        'customer_advances' => 'Advances from customers',
        'payables' => 'Supplier payables',
        'supplier_advances' => 'Advances to suppliers',
        'employee_loans' => 'Employee loans',
        'salary_advances' => 'Salary advances',
        'salaries_payable' => 'Salaries payable',
        'withholding_tax_receivable' => 'Withholding tax receivable',
        'sales_tax_payable' => 'Sales tax payable',
        'inspection_income' => 'Inspection income',
        'exchange_difference' => 'Exchange gain / loss',
        'bank_charges' => 'Bank charges',
        'customer_deductions' => 'Customer deductions',
        'salaries_expense' => 'Salaries expense',
        'allowances_expense' => 'Allowances expense',
        'overtime_expense' => 'Overtime expense',
        'payroll_other_deductions' => 'Other payroll deductions (income)',
        'loan_write_off' => 'Employee loans written off',
        'retained_earnings' => 'Retained earnings',
        'opening_balance_equity' => 'Opening balance equity',
    ];

    public const DEFAULTS = [
        'base_currency' => 'PKR',
        'year_start_month' => '7',
        'timezone' => 'Asia/Karachi',
        'require_second_approver' => '1',
        'leave_year_start_month' => '1',
        'voucher_cleanup_until' => '', // testing only, see VoucherCleanup
    ];

    /** @var array<string, string|null>|null */
    private ?array $values = null;

    /** @var array<string, LedgerAccount> */
    private array $accounts = [];

    public function get(string $key): ?string
    {
        $this->values ??= AccountingSetting::query()->pluck('value', 'key')->all();

        return $this->values[$key] ?? self::DEFAULTS[$key] ?? null;
    }

    public function set(string $key, ?string $value): void
    {
        $old = $this->get($key);
        AccountingSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        $this->values = null;
        $this->accounts = [];
        if ($old !== $value) {
            activity()->event('updated')->withProperties(['old' => [$key => $old], 'attributes' => [$key => $value]])->log("Accounting setting {$key} changed");
        }
    }

    public function baseCurrency(): string
    {
        return $this->get('base_currency');
    }

    /** What a second approver can be switched on or off for (Accounting settings → Approvals). */
    public const APPROVALS = [
        'vouchers' => 'Vouchers (payments, receipts, journals)',
        'customer-invoices' => 'Customer invoices',
        'credit-notes' => 'Credit notes',
        'supplier-bills' => 'Supplier bills',
        'payroll' => 'Payroll',
        'leaves' => 'Leave requests',
    ];

    /**
     * Must someone other than the person who entered or last changed it approve this kind of
     * document? Each kind has its own switch ("approval.{kind}"); a kind never saved falls back to
     * the old company-wide switch, so nothing changes until the settings page is saved.
     */
    public function secondApproverRequired(?string $for = null): bool
    {
        if ($for !== null && ($own = $this->get("approval.{$for}")) !== null) {
            return $own === '1';
        }

        return $this->get('require_second_approver') === '1';
    }

    /** Today in the company's own time zone (the server runs in UTC). */
    public function today(): string
    {
        return CarbonImmutable::now($this->get('timezone'))->toDateString();
    }

    /** The system posts to this account, or finds it by its key. */
    public function uses(LedgerAccount $account): bool
    {
        if ($account->system_key && ! isset(self::ACCOUNT_MAP[$account->system_key])) {
            return true; // a group new accounts are placed in
        }
        foreach (array_keys(self::ACCOUNT_MAP) as $purpose) {
            $id = $this->get("map.{$purpose}");
            if ($id ? (int) $id === $account->id : $account->system_key === $purpose) {
                return true;
            }
        }

        return false;
    }

    /** The ledger account a purpose posts to: the setting, else the seeded default. */
    public function account(string $purpose): LedgerAccount
    {
        if (! isset(self::ACCOUNT_MAP[$purpose])) {
            throw new AccountingException("Unknown account mapping \"{$purpose}\".");
        }

        return $this->accounts[$purpose] ??= ($id = $this->get("map.{$purpose}"))
            ? LedgerAccount::query()->findOrFail($id)
            : (LedgerAccount::query()->where('system_key', $purpose)->first()
                ?? throw new AccountingException('The chart of accounts is not set up yet ('.self::ACCOUNT_MAP[$purpose].'). Run: php artisan db:seed --class=ChartOfAccountsSeeder'));
    }
}
