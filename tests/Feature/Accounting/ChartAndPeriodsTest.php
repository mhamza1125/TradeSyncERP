<?php

namespace Tests\Feature\Accounting;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Bank;
use App\Models\Expense;
use App\Models\ExpenseHead;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\LedgerAccount;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\ChartOfAccountsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsFinance;
use Tests\TestCase;

class ChartAndPeriodsTest extends TestCase
{
    use BuildsAccounting, BuildsFinance, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
    }

    public function test_every_mapping_has_an_account_and_seeding_twice_changes_nothing(): void
    {
        foreach (array_keys(AccountingSettings::ACCOUNT_MAP) as $purpose) {
            $this->assertFalse($this->ledger($purpose)->is_group, $purpose);
        }
        LedgerAccount::query()->where('code', '5301')->firstOrFail()->update(['name' => 'Office rent']);
        $count = LedgerAccount::count();
        app(ChartOfAccountsService::class)->seed();
        $this->assertSame($count, LedgerAccount::count());
        $this->assertSame('Office rent', $this->ledger('5301')->name);
    }

    public function test_expense_heads_become_expense_accounts_and_keep_their_parents(): void
    {
        $cash = $this->moneyAccount();
        $parent = ExpenseHead::create(['expense_name' => 'Vehicles', 'status' => true]);
        $child = ExpenseHead::create(['expense_name' => 'Tyres', 'parent_id' => $parent->id, 'status' => true]);
        $rent = ExpenseHead::create(['expense_name' => 'Rent', 'status' => true]);
        Expense::create(['expense_head_id' => $parent->id, 'account_id' => $cash->id, 'amount' => '5', 'expense_date' => '2026-11-01',
            'transaction_id' => $this->postTxn('Expense', $cash, '5', '2026-11-01')->id]);

        app(ChartOfAccountsService::class)->linkExpenseHeads();

        $tyres = $child->fresh()->ledgerAccount;
        $this->assertSame(['Tyres', 'Vehicles', 'General expenses'], [$tyres->name, $tyres->parent->name, $tyres->parent->parent->name]);
        $this->assertTrue($tyres->parent->is_group);
        $this->assertSame('Vehicles (general)', $parent->fresh()->ledgerAccount->name, 'a parent with its own expenses keeps an account for them');
        $this->assertSame('5301', $rent->fresh()->ledgerAccount->code, 'no second Rent account');
    }

    public function test_cash_and_bank_accounts_are_linked_and_guarded(): void
    {
        $bank = Bank::create(['bank_name' => 'HBL', 'status' => true]);
        $this->post(route('masters.accounts.store'), ['account_name' => 'HBL Current', 'account_type' => 'Bank', 'bank_id' => $bank->id, 'account_number' => '1', 'currency' => 'PKR', 'overdraft_limit' => '1000', 'status' => 1])
            ->assertSessionHasNoErrors();
        $account = Account::query()->where('account_name', 'HBL Current')->firstOrFail();
        $this->assertSame('1200', $account->ledgerAccount->parent->code);

        $data = ['account_name' => 'Renamed', 'account_type' => 'Cash', 'currency' => 'PKR', 'status' => 1];
        $this->put(route('masters.accounts.update', $account), $data + ['overdraft_limit' => '5'])->assertSessionHasErrors('overdraft_limit');
        $this->put(route('masters.accounts.update', $account), $data)->assertSessionHasNoErrors();
        $this->assertSame(['Renamed', '1100'], [$account->fresh()->ledgerAccount->name, $account->fresh()->ledgerAccount->parent->code]);

        // Fault 4: the opening balance can't be typed (or changed) on the account any more.
        $this->put(route('masters.accounts.update', $account), $data + ['opening_balance' => '999'])->assertSessionHasNoErrors();
        $this->assertSame('0.00', $account->fresh()->opening_balance);
        $this->get(route('masters.accounts.edit', $account))->assertOk()->assertDontSee('name="opening_balance"', false);

        $this->postLines('2026-11-01', [['debit', $account->ledgerAccount, '50'], ['credit', $this->ledger('3100'), '50']]);
        $this->put(route('masters.accounts.update', $account), ['currency' => 'USD'] + $data)->assertSessionHas('error');
        $this->delete(route('masters.accounts.destroy', $account))->assertSessionHas('error');
        $this->assertSame('PKR', $account->fresh()->currency);
        $this->assertTrue($account->fresh()->status);
    }

    public function test_chart_screens_create_edit_deactivate_and_delete(): void
    {
        $this->get(route('ledger-accounts.index'))->assertOk()->assertSee('Customer receivables');
        $this->get(route('ledger-accounts.create'))->assertOk();
        $group = $this->ledger('5300');
        $this->post(route('ledger-accounts.store'), ['parent_id' => $group->id, 'name' => 'Courier'])->assertSessionHasNoErrors();
        $courier = LedgerAccount::query()->where('name', 'Courier')->firstOrFail();
        $this->assertSame(['Expense', '5310'], [$courier->type, $courier->code]);
        $this->get(route('ledger-accounts.edit', $courier))->assertOk();

        $this->postLines('2026-11-01', [['debit', $courier, '50'], ['credit', $this->ledger('3100'), '50']]);
        $this->delete(route('ledger-accounts.destroy', $courier))->assertSessionHas('error');
        $form = ['parent_id' => $group->id, 'code' => '5310', 'name' => 'Courier'];
        $this->put(route('ledger-accounts.update', $courier), $form + ['is_group' => 1, 'is_active' => 1])->assertSessionHasErrors('is_group');
        $this->put(route('ledger-accounts.update', $courier), ['parent_id' => $this->ledger('1500')->id] + $form + ['is_active' => 1])->assertSessionHasErrors('parent_id');
        $this->put(route('ledger-accounts.update', $courier), $form + ['is_active' => 0])->assertSessionHasNoErrors();
        $this->assertFalse($courier->fresh()->is_active);

        $receivables = $this->ledger('receivables');
        $this->put(route('ledger-accounts.update', $receivables), ['parent_id' => $receivables->parent_id, 'code' => '1310', 'name' => 'X', 'is_active' => 0])->assertSessionHasErrors('is_active');
        $this->delete(route('ledger-accounts.destroy', $this->ledger('5304')))->assertSessionHas('success');
        $this->get('/masters/expense-heads/5/edit')->assertRedirect(route('ledger-accounts.index'));
    }

    public function test_periods_are_locked_and_reopened_with_a_reason_and_own_permission(): void
    {
        $period = FiscalPeriod::query()->where('name', 'Oct 2026')->firstOrFail();
        $this->get(route('fiscal-years.index'))->assertOk()->assertSee('2026-27');
        $this->post(route('fiscal-periods.lock', $period))->assertSessionHas('success');
        $this->post(route('fiscal-periods.lock', $period))->assertSessionHas('error');

        $this->actingAs($this->userWith('fiscal-periods.index', 'fiscal-periods.lock'));
        $this->post(route('fiscal-periods.reopen', $period), ['reason' => 'late bill'])->assertForbidden();
        $this->actingAs($this->admin);
        $this->post(route('fiscal-periods.reopen', $period), [])->assertSessionHasErrors('reason');
        $this->post(route('fiscal-periods.reopen', $period), ['reason' => 'late bill'])->assertSessionHas('success');
        $this->assertSame('Open', $period->fresh()->status);
        $this->assertTrue(Activity::query()->where('subject_type', FiscalPeriod::class)->where('properties', 'like', '%late bill%')->exists());
    }

    public function test_the_financial_year_follows_the_start_month_setting(): void
    {
        $this->post(route('fiscal-years.store'), ['date' => '2027-07-01'])->assertSessionHas('success');
        $year = FiscalYear::query()->where('name', '2027-28')->firstOrFail();
        $this->assertSame(['2027-07-01', '2028-06-30', 12], [$year->start_date->toDateString(), $year->end_date->toDateString(), $year->periods()->count()]);
        $this->post(route('fiscal-years.store'), ['date' => '2028-02-01']);
        $this->assertSame(2, FiscalYear::count(), 'the same year is never created twice');
    }

    public function test_settings_change_mappings_only_to_a_fitting_account(): void
    {
        $this->get(route('accounting-settings.edit'))->assertOk()->assertSee('Inspection income');
        $settings = app(AccountingSettings::class);
        $map = collect(AccountingSettings::ACCOUNT_MAP)->map(fn ($l, $k) => $settings->account($k)->id)->all();
        $form = ['require_second_approver' => 0, 'year_start_month' => 7, 'timezone' => 'Asia/Karachi'];

        $this->put(route('accounting-settings.update'), $form + ['map' => ['bank_charges' => $this->ledger('5308')->id] + $map])->assertSessionHasNoErrors();
        $this->app->forgetScopedInstances();
        $this->assertSame('5308', $this->ledger('bank_charges')->code);
        $this->assertFalse(app(AccountingSettings::class)->secondApproverRequired());

        $this->put(route('accounting-settings.update'), $form + ['map' => ['receivables' => $this->ledger('1530')->id] + $map])->assertSessionHasErrors('map.receivables');
        $this->moneyAccount(holds: '100'); // the start month is fixed by the first entry, not by an empty year
        $this->put(route('accounting-settings.update'), ['year_start_month' => 1] + $form + ['map' => $map])->assertSessionHasErrors('year_start_month');
    }

    public function test_screens_need_their_permissions(): void
    {
        $this->actingAs($this->userWith('samples.index'));
        foreach (['ledger-accounts.index', 'ledger-accounts.create', 'journals.index', 'fiscal-years.index', 'accounting-settings.edit'] as $route) {
            $this->get(route($route))->assertForbidden();
        }
        $this->post(route('ledger-accounts.store'), [])->assertForbidden();
    }

    public function test_journal_screens_show_the_entry(): void
    {
        $entry = $this->postLines('2026-11-01', [['debit', $this->ledger('5301'), '1234.5'], ['credit', $this->ledger('3100'), '1234.5']]);
        $this->get(route('journals.index', ['search' => $entry->number]))->assertOk()->assertSee('1,234.50');
        $this->get(route('journals.show', $entry))->assertOk()->assertSee('5301 Rent')->assertSee('Nov 2026');
    }

    public function test_a_used_account_cannot_be_deleted_even_in_code(): void
    {
        $this->expectException(AccountingException::class);
        $this->ledger('receivables')->delete();
    }
}
