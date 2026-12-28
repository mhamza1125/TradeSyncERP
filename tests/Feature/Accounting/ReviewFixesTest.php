<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\LedgerAccount;
use App\Models\Supplier;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsHr;
use Tests\Support\BuildsPayroll;
use Tests\TestCase;

/** Gaps found when the finished accounting screens were reviewed. */
class ReviewFixesTest extends TestCase
{
    use BuildsAccounting, BuildsHr, BuildsPayroll, RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->cash = $this->moneyAccount('Main Cash', 'Cash', '1000000');
    }

    public function test_journals_and_reports_do_not_show_one_persons_salary_or_loan(): void
    {
        $this->setUpHr();
        [$ali, $bilal] = [$this->employee('Ali', '40001'), $this->employee('Bilal', '50002')];
        $loan = $this->loan($ali, '61234', '61234', '2026-11');
        $this->postDocument('payroll', $run = $this->payroll('2026-10'));
        $range = ['from' => '2026-10-01', 'to' => '2026-10-31'];

        $this->get(route('reports.journals', $range))->assertOk()->assertSee('40,001.00')->assertSee('90,003.00');
        $this->actingAs($this->userWith('finance-reports.index', 'journals.index'));
        $this->get(route('reports.journals', $range))->assertOk()->assertSee('90,003.00')->assertDontSee('40,001.00')->assertDontSee('50,002.00')->assertDontSee($loan->number)->assertDontSee('Ali');
        foreach (['day-book', 'cash-book'] as $report) {
            $this->get(route("reports.{$report}", ['account_id' => $this->cash->id] + $range))->assertOk()->assertDontSee($loan->number)->assertDontSee('Ali');
        }
        $this->get(route('journals.index'))->assertOk()->assertSee('Hidden')->assertDontSee('61,234.00');
        $this->get(route('journals.index', ['search' => $loan->number]))->assertOk()->assertSee('No journals yet');
        $this->get(route('journals.show', $run->journalEntry))->assertForbidden();
        $this->get(route('journals.show', $loan->voucher->journalEntry))->assertForbidden();
        $this->get(route('journals.show', JournalEntry::query()->where('type', 'OB')->first()))->assertOk();
    }

    public function test_salary_vouchers_accept_files_only_from_those_who_may_see_them(): void
    {
        $this->setUpHr();
        Storage::fake('public');
        $loan = $this->loan($this->employee('Ali'), '1000', '1000', '2026-11', post: false);
        $file = fn () => ['attachments' => [UploadedFile::fake()->create('slip.pdf', 10, 'application/pdf')], 'attachment_titles' => ['Slip']];
        $this->post(route('attachments.store', ['vouchers', $loan->voucher_id]), $file())->assertSessionHas('success');
        $this->actingAs($this->userWith('vouchers.edit'));
        $this->post(route('attachments.store', ['vouchers', $loan->voucher_id]), $file())->assertForbidden();
        $this->delete(route('attachments.destroy', $loan->voucher->attachments()->first()))->assertForbidden();
    }

    public function test_an_account_chosen_in_the_settings_stays_usable(): void
    {
        $income = LedgerAccount::create(['code' => '4101', 'name' => 'Inspection income new', 'type' => 'Income', 'parent_id' => $this->ledger('inspection_income')->parent_id, 'is_active' => true]);
        $old = $this->ledger('inspection_income');
        app(AccountingSettings::class)->set('map.inspection_income', (string) $income->id);
        $this->delete(route('ledger-accounts.destroy', $income))->assertSessionHas('error');
        $form = fn (LedgerAccount $a, array $x) => $this->asForm($x + ['parent_id' => $a->parent_id, 'code' => $a->code, 'name' => $a->name, 'is_group' => 0, 'is_active' => 1]);
        $this->put(route('ledger-accounts.update', $income), $form($income, ['is_active' => 0]))->assertSessionHasErrors('is_active');
        $this->put(route('ledger-accounts.update', $income), $form($income, ['is_group' => 1]))->assertSessionHasErrors('is_group');
        // The account it replaced is free now.
        $this->put(route('ledger-accounts.update', $old), $form($old, ['is_active' => 0]))->assertSessionHasNoErrors();
        $this->assertModelExists($income);
    }

    public function test_the_chart_does_not_take_a_cash_account_without_a_cash_book(): void
    {
        $group = LedgerAccount::query()->where('system_key', 'cash_group')->value('id');
        $this->post(route('ledger-accounts.store'), ['parent_id' => $group, 'name' => 'Petty cash'])->assertSessionHasErrors('parent_id');
        $other = $this->ledger('5304');
        $this->put(route('ledger-accounts.update', $this->cash->ledgerAccount), $this->asForm(['parent_id' => $group, 'code' => $this->cash->ledgerAccount->code, 'name' => 'Main Cash', 'is_group' => 0, 'is_active' => 1]))->assertSessionHasNoErrors();
        $this->assertNotNull($other);
    }

    public function test_an_account_on_a_draft_is_not_deleted_and_gives_a_message(): void
    {
        $account = LedgerAccount::create(['code' => '5350', 'name' => 'Courier new', 'type' => 'Expense', 'parent_id' => $this->ledger('5304')->parent_id, 'is_active' => true]);
        $this->post(route('vouchers.store'), $this->asForm(['type' => 'CPV', 'narration' => 'Courier', 'voucher_date' => '2026-11-10', 'account_id' => $this->cash->id, 'lines' => [['ledger_account_id' => $account->id, 'amount' => '100']]]))->assertSessionHasNoErrors();
        $this->delete(route('ledger-accounts.destroy', $account))->assertSessionHas('error');
        $this->assertModelExists($account);
    }

    public function test_credit_notes_take_back_the_invoices_tax_once(): void
    {
        $invoice = $this->invoice($this->customer(), '1000', extra: ['tax_amount' => '100']);
        $note = fn () => $this->post(route('credit-notes.store', $invoice), ['credit_date' => '2026-11-10', 'amount' => '100', 'tax_amount' => '100', 'ledger_account_id' => $this->ledger('inspection_income')->id, 'reason' => 'Price agreed']);
        $note()->assertSessionHasNoErrors();
        $note()->assertSessionHasNoErrors(); // both drafts are possible, posting both is not
        [$first, $second] = $invoice->creditNotes()->orderBy('id')->get();
        $this->postDocument('credit-notes', $first);
        $this->actingAs($this->approver)->post(route('documents.action', ['credit-notes', $second->id, 'approve-post']))->assertSessionHas('error');
        $note()->assertSessionHasErrors('tax_amount');
        $this->assertSame('0.00', $this->balanceOf('sales_tax_payable'));
    }

    public function test_a_customer_or_supplier_with_documents_is_not_deleted(): void
    {
        $customer = $this->customer();
        $this->draftInvoice($customer);
        $this->delete(route('masters.customers.destroy', $customer))->assertSessionHas('error');
        $this->assertNotSoftDeleted($customer);
        $unused = $this->customer('Unused');
        $this->delete(route('masters.customers.destroy', $unused))->assertSessionHas('success');
        // A form opened before the deletion.
        $this->post(route('customer-invoices.store'), $this->asForm(['customer_id' => $unused->id, 'currency_code' => 'USD', 'exchange_rate' => '280', 'invoice_date' => '2026-10-01', 'due_date' => '2026-10-31', 'items' => [['amount' => '10']]]))->assertSessionHasErrors('customer_id');

        $supplier = Supplier::create(['name' => 'Courier Co', 'is_factory' => false, 'is_vendor' => true, 'status' => true]);
        $this->post(route('supplier-bills.store'), $this->asForm(['supplier_id' => $supplier->id, 'supplier_ref' => 'B-1', 'bill_date' => '2026-11-01', 'due_date' => '2026-11-30', 'currency_code' => 'PKR', 'items' => [['ledger_account_id' => $this->ledger('5304')->id, 'amount' => '500']], 'lines' => [['ledger_account_id' => $this->ledger('5304')->id, 'amount' => '500']]]))->assertSessionHasNoErrors();
        $this->delete(route('masters.suppliers.destroy', $supplier))->assertSessionHas('error');
        $this->assertNotSoftDeleted($supplier);
    }

    public function test_reversing_an_advance_leaves_no_rupees_on_an_empty_advance(): void
    {
        $customer = $this->customer();
        $bank = $this->moneyAccount('Bank', 'Bank');
        $advance = fn (string $rate) => $this->settle('customer', ['party_id' => $customer->id, 'account_id' => $bank->id, 'currency' => 'USD', 'exchange_rate' => $rate, 'amount' => '100']);
        [$a, $b] = [$advance('280'), $advance('290')];
        $invoice = $this->invoice($customer, '100');
        $use = $this->settle('customer', ['kind' => 'apply_advance', 'party_id' => $customer->id, 'currency' => 'USD', 'allocations' => [$invoice->id => '100']]);
        $this->reverseDocument('vouchers', $b->voucher, '2026-11-20')->assertSessionHas('error');
        $this->reverseDocument('vouchers', $use->voucher, '2026-11-20')->assertSessionHas('success');
        $this->reverseDocument('vouchers', $b->voucher, '2026-11-20')->assertSessionHas('success');
        $this->assertSame('-28000.00', $this->balanceOf('customer_advances'));
        $this->assertNotNull($a);
        $this->assertBooksBalance();
    }

    public function test_amounts_too_large_for_the_books_are_refused_with_a_message(): void
    {
        $customer = $this->customer();
        $this->post(route('customer-invoices.store'), $this->asForm(['customer_id' => $customer->id, 'currency_code' => 'USD', 'exchange_rate' => '280000000', 'invoice_date' => '2026-10-01', 'due_date' => '2026-10-31', 'items' => [['amount' => '100000']]]))
            ->assertSessionHas('error');
        $this->assertDatabaseCount('customer_invoices', 0);
    }

    public function test_foreign_money_is_never_booked_at_a_wrong_rate(): void
    {
        $usd = $this->moneyAccount('Dollar bank', 'Bank', currency: 'USD', overdraft: '5000');
        $usd2 = $this->moneyAccount('Dollar bank 2', 'Bank', currency: 'USD');
        $contra = ['type' => 'CONTRA', 'voucher_date' => '2026-11-10', 'account_id' => $usd->id, 'to_account_id' => $usd2->id, 'amount' => '1000'];
        $this->post(route('vouchers.store'), $contra)->assertSessionHasErrors('exchange_rate');
        $this->post(route('vouchers.store'), $contra + ['exchange_rate' => '280'])->assertSessionHasNoErrors();
        $this->postDocument('vouchers', Voucher::query()->latest('id')->first());
        $this->assertSame('280000.00', $this->balanceOf($usd2->ledgerAccount));

        // A draft fixes the account's currency, not only a posted entry.
        $new = $this->moneyAccount('New bank', 'Bank', currency: 'USD');
        $this->post(route('vouchers.store'), $this->asForm(['type' => 'BPV', 'narration' => 'Travel', 'cheque_no' => 'CHQ-1', 'voucher_date' => '2026-11-10', 'account_id' => $new->id, 'exchange_rate' => '280', 'lines' => [['ledger_account_id' => $this->ledger('5304')->id, 'amount' => '100']]]))->assertSessionHasNoErrors();
        $this->expectExceptionMessage("can't change");
        $new->refresh()->update(['currency' => 'PKR']);
    }

    public function test_overdue_follows_the_companys_day(): void
    {
        $invoice = $this->invoice($this->customer(), extra: ['due_date' => '2026-11-20']);
        $this->assertFalse($invoice->refresh()->isOverdue());
        Carbon::setTestNow('2026-11-20 20:00:00'); // already 21 November in Karachi
        $this->assertTrue($invoice->isOverdue());
        $this->assertSame(1, $invoice->newQuery()->overdue()->count());
    }
}
