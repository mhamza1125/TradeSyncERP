<?php

namespace App\Services\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\ExpenseHead;
use App\Models\LedgerAccount;
use Illuminate\Support\Facades\DB;

/** Keeps the chart of accounts complete: seeds it, and links cash/bank accounts and old expense heads to it. */
class ChartOfAccountsService
{
    /** [code, name, type, parent code, group?, system key, party type] */
    private const CHART = [
        ['1000', 'Assets', 'Asset', null, true],
        ['1100', 'Cash', 'Asset', '1000', true, 'cash_group'],
        ['1200', 'Bank', 'Asset', '1000', true, 'bank_group'],
        ['1300', 'Receivables', 'Asset', '1000', true],
        ['1310', 'Customer receivables', 'Asset', '1300', false, 'receivables', 'customer'],
        ['1400', 'Staff loans and advances', 'Asset', '1000', true],
        ['1410', 'Employee loans', 'Asset', '1400', false, 'employee_loans', 'employee'],
        ['1420', 'Salary advances', 'Asset', '1400', false, 'salary_advances', 'employee'],
        ['1500', 'Other current assets', 'Asset', '1000', true],
        ['1510', 'Withholding tax receivable', 'Asset', '1500', false, 'withholding_tax_receivable'],
        ['1520', 'Advances to suppliers', 'Asset', '1500', false, 'supplier_advances', 'supplier'],
        ['1530', 'Deposits and prepayments', 'Asset', '1500', false],
        ['1600', 'Fixed assets', 'Asset', '1000', true],
        ['1610', 'Office and testing equipment', 'Asset', '1600', false],
        ['1620', 'Furniture and fixtures', 'Asset', '1600', false],
        ['1630', 'Vehicles', 'Asset', '1600', false],
        ['1690', 'Accumulated depreciation', 'Asset', '1600', false],
        ['2000', 'Liabilities', 'Liability', null, true],
        ['2100', 'Payables', 'Liability', '2000', true],
        ['2110', 'Supplier payables', 'Liability', '2100', false, 'payables', 'supplier'],
        ['2120', 'Advances from customers', 'Liability', '2100', false, 'customer_advances', 'customer'],
        ['2130', 'Salaries payable', 'Liability', '2100', false, 'salaries_payable', 'employee'],
        ['2140', 'Accrued expenses', 'Liability', '2100', false],
        ['2200', 'Tax payable', 'Liability', '2000', true],
        ['2210', 'Sales tax payable', 'Liability', '2200', false, 'sales_tax_payable'],
        ['2220', 'Income and withholding tax payable', 'Liability', '2200', false],
        ['2300', 'Loans payable', 'Liability', '2000', false],
        ['3000', 'Equity', 'Equity', null, true],
        ['3100', 'Owner\'s capital', 'Equity', '3000', false],
        ['3200', 'Owner\'s drawings', 'Equity', '3000', false],
        ['3300', 'Retained earnings', 'Equity', '3000', false, 'retained_earnings'],
        ['3900', 'Opening balance equity', 'Equity', '3000', false, 'opening_balance_equity'],
        ['4000', 'Income', 'Income', null, true],
        ['4100', 'Inspection income', 'Income', '4000', false, 'inspection_income'],
        ['4800', 'Exchange gain / loss', 'Income', '4000', false, 'exchange_difference'],
        ['4900', 'Other income', 'Income', '4000', false],
        ['4910', 'Payroll deductions kept', 'Income', '4000', false, 'payroll_other_deductions'],
        ['5000', 'Expenses', 'Expense', null, true],
        ['5100', 'Staff costs', 'Expense', '5000', true],
        ['5110', 'Salaries', 'Expense', '5100', false, 'salaries_expense'],
        ['5120', 'Allowances', 'Expense', '5100', false, 'allowances_expense'],
        ['5130', 'Overtime', 'Expense', '5100', false, 'overtime_expense'],
        ['5140', 'Employee loans written off', 'Expense', '5100', false, 'loan_write_off'],
        ['5200', 'Finance costs', 'Expense', '5000', true],
        ['5210', 'Bank charges', 'Expense', '5200', false, 'bank_charges'],
        ['5220', 'Customer deductions', 'Expense', '5200', false, 'customer_deductions'],
        ['5230', 'Bad debts', 'Expense', '5200', false],
        ['5300', 'General expenses', 'Expense', '5000', true, 'general_expenses_group'],
        ['5301', 'Rent', 'Expense', '5300', false],
        ['5302', 'Electricity', 'Expense', '5300', false],
        ['5303', 'Petrol', 'Expense', '5300', false],
        ['5304', 'Maintenance', 'Expense', '5300', false],
        ['5305', 'Internet & Telecom', 'Expense', '5300', false],
        ['5306', 'Office Supplies', 'Expense', '5300', false],
        ['5307', 'Travel & Transport', 'Expense', '5300', false],
        ['5308', 'Miscellaneous', 'Expense', '5300', false],
        ['5309', 'Depreciation', 'Expense', '5300', false],
    ];

    /** Create missing accounts only; anything the accountant renamed or moved stays as it is. */
    public function seed(): void
    {
        DB::transaction(function () {
            foreach (self::CHART as $row) {
                [$code, $name, $type, $parent, $group] = $row;
                $key = $row[5] ?? null;
                if (LedgerAccount::query()->where('code', $code)->when($key, fn ($q) => $q->orWhere('system_key', $key))->exists()) {
                    continue;
                }
                LedgerAccount::create([
                    'code' => $code, 'name' => $name, 'type' => $type, 'is_group' => $group, 'is_active' => true,
                    'parent_id' => $parent ? LedgerAccount::query()->where('code', $parent)->value('id') : null,
                    'system_key' => $key, 'party_type' => $row[6] ?? null,
                ]);
            }
            Account::query()->whereNull('ledger_account_id')->orderBy('id')->get()->each(fn ($a) => $this->linkCashBank($a));
            $this->linkExpenseHeads();
        });
    }

    /** Every cash/bank account has its own ledger account under Cash or Bank. */
    public function linkCashBank(Account $account): LedgerAccount
    {
        if ($account->ledger_account_id) {
            return LedgerAccount::query()->findOrFail($account->ledger_account_id);
        }
        $group = $this->group($account->account_type === 'Bank' ? 'bank_group' : 'cash_group');

        return DB::transaction(function () use ($account, $group) {
            $ledger = $this->child($group, $account->account_name, "account:{$account->id}", (bool) $account->status);
            $account->forceFill(['ledger_account_id' => $ledger->id])->save();

            return $ledger;
        });
    }

    /** An unused account changed between Cash and Bank: move it to the other group. */
    public function regroupCashBank(Account $account, LedgerAccount $ledger): void
    {
        $group = $this->group($account->account_type === 'Bank' ? 'bank_group' : 'cash_group');
        $ledger->update(['parent_id' => $group->id, 'code' => $this->nextCode($group)]);
    }

    /**
     * Expense heads become expense accounts under "General expenses", keeping their parents. A head with
     * children becomes a group; if it also has its own expenses, they go to a "<name> (general)" account under it.
     */
    public function linkExpenseHeads(): void
    {
        $root = $this->group('general_expenses_group');
        $heads = ExpenseHead::query()->withCount(['children', 'expenses'])->orderByRaw('parent_id IS NOT NULL')->orderBy('id')->get();
        foreach ($heads as $head) {
            if ($head->ledger_account_id) {
                continue;
            }
            $parent = $head->parent_id
                ? LedgerAccount::query()->where('legacy_ref', "expense_head_group:{$head->parent_id}")->first() ?? $root
                : $root;
            if ($head->children_count > 0) {
                $group = $this->child($parent, $head->expense_name, "expense_head_group:{$head->id}", true, group: true);
                if ($head->expenses_count === 0) {
                    continue; // only a heading: nothing was ever booked on it
                }
                $ledger = $this->child($group, "{$head->expense_name} (general)", "expense_head:{$head->id}", (bool) $head->status);
            } else {
                // Same name as an account in the chart (for example Rent): use that one, so there is one list.
                $ledger = $head->parent_id ? null : LedgerAccount::query()->where('type', 'Expense')->where('is_group', false)
                    ->whereNull('legacy_ref')->whereNull('party_type')->where('name', $head->expense_name)->first();
                $ledger ??= $this->child($parent, $head->expense_name, "expense_head:{$head->id}", (bool) $head->status);
            }
            $head->forceFill(['ledger_account_id' => $ledger->id])->saveQuietly();
        }
    }

    public function isReady(): bool
    {
        return LedgerAccount::query()->where('system_key', 'cash_group')->exists();
    }

    /** The next free code under a group: 1100 → 1101, 1102 … */
    public function nextCode(LedgerAccount $group): string
    {
        $code = max((int) $group->code, (int) $group->children()->max(DB::raw('CAST(code AS UNSIGNED)')));
        do {
            $code++;
        } while (LedgerAccount::query()->where('code', (string) $code)->exists());

        return (string) $code;
    }

    private function child(LedgerAccount $parent, string $name, string $ref, bool $active, bool $group = false): LedgerAccount
    {
        return LedgerAccount::query()->firstOrCreate(['legacy_ref' => $ref], [
            'code' => $this->nextCode($parent), 'name' => $name, 'type' => $parent->type,
            'parent_id' => $parent->id, 'is_group' => $group, 'is_active' => $active,
        ]);
    }

    private function group(string $key): LedgerAccount
    {
        return LedgerAccount::query()->where('system_key', $key)->first()
            ?? throw new AccountingException('The chart of accounts is not set up yet. Run: php artisan db:seed --class=ChartOfAccountsSeeder');
    }
}
