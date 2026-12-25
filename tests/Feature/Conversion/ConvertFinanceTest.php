<?php

namespace Tests\Feature\Conversion;

use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseHead;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\PurchaseOrder;
use App\Models\SalaryRun;
use App\Models\Supplier;
use App\Models\Transaction;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\ControlAccounts;
use App\Services\Accounting\Money;
use App\Services\Conversion\ConversionComparison;
use App\Services\Conversion\ConversionLog;
use App\Services\Conversion\LegacyConverter;
use App\Services\Conversion\OldCashBook;
use App\Services\Reports\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsAccounting;
use Tests\TestCase;

/** Old cash-book records, made the way the old screens made them, converted by finance:convert. */
class ConvertFinanceTest extends TestCase
{
    use BuildsAccounting, RefreshDatabase;

    private Account $cash;

    private Account $bank;

    private Customer $acme;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->cash = $this->oldAccount('Main Cash', 'Cash', '10000');
        $this->bank = $this->oldAccount('HBL', 'Bank', '500000');
        $this->acme = $this->customer('Acme');
    }

    // ─── Old records ───────────────────────────────────────────────────────────

    private function oldAccount(string $name, string $type, string $opening = '0', string $currency = 'PKR'): Account
    {
        $account = Account::create(['account_name' => $name, 'account_type' => $type, 'currency' => $currency, 'status' => true]);
        $account->forceFill(['opening_balance' => $opening])->save();

        return $account->refresh();
    }

    private function txn(string $type, Account $account, string $amount, string $date, ?Account $to = null, array $extra = []): Transaction
    {
        return Transaction::create($extra + ['transaction_date' => $date, 'transaction_type' => $type, 'debit_account_id' => ($to ?? $account)->id, 'credit_account_id' => $account->id,
            'amount' => $amount, 'remarks' => "Old {$type}", 'created_by' => $this->approver->id]);
    }

    private function expense(Account $account, string $amount, string $date, ?PurchaseOrder $po = null, bool $void = false): Expense
    {
        $voided = $void ? ['voided_at' => '2026-09-01 10:00:00', 'voided_by' => $this->admin->id, 'void_reason' => 'Twice'] : [];
        $txn = $this->txn($po ? 'VendorPayment' : 'Expense', $account, $amount, $date, null, $voided);
        $head = ExpenseHead::firstOrCreate(['expense_name' => 'Tea and guests']);

        return Expense::create($voided + ['expense_head_id' => $head->id, 'purchase_order_id' => $po?->id, 'account_id' => $account->id, 'transaction_id' => $txn->id, 'amount' => $amount,
            'expense_date' => $date, 'description' => 'Tea', 'created_by' => $this->approver->id]);
    }

    private function oldInvoice(string $number, string $total, string $date, string $status = 'Sent', string $paid = '0', array $extra = []): CustomerInvoice
    {
        $invoice = new CustomerInvoice;
        $invoice->forceFill($extra + ['invoice_number' => $number, 'customer_id' => $this->acme->id, 'invoice_date' => $date, 'due_date' => $date, 'subtotal' => $total, 'tax_amount' => 0,
            'total_amount' => $total, 'amount_paid' => $paid, 'amount_due' => Money::max(Money::sub($total, $paid), '0'), 'status' => $status, 'doc_status' => null])->save();

        return $invoice->refresh();
    }

    private function payment(?string $reference, string $received, string $date, string $actual, array $extra = [], ?Account $account = null, ?CustomerInvoice $invoice = null): CustomerPayment
    {
        $account ??= $this->bank;
        $txn = $this->txn('CustomerReceipt', $account, $actual, $date);

        return CustomerPayment::create($extra + ['customer_id' => $this->acme->id, 'customer_invoice_id' => $invoice?->id, 'invoice_reference' => $reference, 'foreign_currency' => 'USD', 'received_fc' => $received,
            'invoiced_amount_fc' => $received, 'exchange_rate' => '285', 'wh_tax_percentage' => 0, 'wh_tax_amount_fc' => 0, 'remittance_charges' => 0, 'expected_pkr' => $actual, 'actual_pkr_received' => $actual,
            'pkr_gain_loss' => 0, 'deduction_fc' => 0, 'payment_date' => $date, 'account_id' => $account->id, 'transaction_id' => $txn->id, 'created_by' => $this->approver->id]);
    }

    // ─── Running it ────────────────────────────────────────────────────────────

    /** What the owner would be asked; undone, as the command does. */
    private function questions(array $answers = []): array
    {
        DB::beginTransaction();
        [$log] = $this->convert($answers);
        DB::rollBack();

        return $log->questions;
    }

    /** @return array{0: ConversionLog, 1: Report} */
    private function convert(array $answers = []): array
    {
        $log = new ConversionLog($answers);
        app(LegacyConverter::class)->convert($log);
        $report = app(ConversionComparison::class)->report($log);
        $this->assertTrue($report->agrees, implode(' ', $report->notes));
        $this->assertBooksBalance();
        foreach (app(ControlAccounts::class)->compare('2026-11-20') as $c) {
            $this->assertSame('0.00', $c['gap'], $c['name']);
        }

        return [$log, $report];
    }

    private function voucherOf(CustomerPayment|Expense|Transaction $old): Voucher
    {
        return Voucher::query()->where('legacy_ref', 'transaction:'.($old instanceof Transaction ? $old->id : $old->transaction_id))->sole();
    }

    private function assertCashUnchanged(Account ...$accounts): void
    {
        foreach ($accounts as $a) {
            foreach (['2026-08-31', '2026-09-30', '2026-11-20'] as $date) {
                $this->assertSame(app(OldCashBook::class)->balanceAt($a, $date), app(BalanceService::class)->cash($a, $date), "{$a->account_name} on {$date}");
            }
        }
    }

    private function row(Report $report, string $name): array
    {
        return collect($report->rows)->pluck('cells')->firstWhere('account', $name);
    }

    // ─── Tests ─────────────────────────────────────────────────────────────────

    public function test_cash_records_keep_their_dates_numbers_and_balances(): void
    {
        $expense = $this->expense($this->cash, '1500', '2026-08-05');
        $voided = $this->expense($this->cash, '700', '2026-08-06', void: true);
        $transfer = $this->txn('JournalEntry', $this->bank, '40000', '2026-09-10', $this->cash);
        $supplier = Supplier::create(['name' => 'Paper Mart', 'is_factory' => false, 'is_vendor' => true, 'status' => true]);
        $po = PurchaseOrder::create(['po_number' => 'PO-1', 'supplier_id' => $supplier->id, 'po_date' => '2026-08-01', 'total_amount' => '9000', 'amount_paid' => '4000', 'amount_due' => '5000', 'status' => 'Partially Paid']);
        $paid = $this->expense($this->bank, '4000', '2026-08-20', $po);
        $overdrawn = $this->expense($this->cash, '60000', '2026-10-01');

        [$log] = $this->convert();

        $this->assertSame([], $log->questions);
        $this->assertCashUnchanged($this->cash, $this->bank);
        $voucher = $this->voucherOf($expense);
        $this->assertSame(["OLD-{$expense->transaction_id}", 'CPV', '2026-08-05', 'Posted', $this->approver->id], [$voucher->number, $voucher->type, $voucher->voucher_date->toDateString(), $voucher->doc_status, $voucher->created_by]);
        $head = $expense->expenseHead->refresh()->ledgerAccount;
        $this->assertSame(["{$head->code} D 1500.00", 'Main Cash C 1500.00'], $this->linesOf($voucher->journalEntry));
        $this->assertSame(['Cancelled', 'Voided in the old books: Twice', null], [$this->voucherOf($voided)->doc_status, $this->voucherOf($voided)->status_reason, $this->voucherOf($voided)->journal_entry_id]);
        $this->assertSame(['Main Cash D 40000.00', 'HBL C 40000.00'], collect($this->linesOf($this->voucherOf($transfer)->journalEntry))->sortDesc()->values()->all());
        $this->assertSame([['supplier', $supplier->id]], $this->voucherOf($paid)->lines->map(fn ($l) => [$l->party_type, $l->party_id])->all());
        $this->assertSame('5000.00', $po->refresh()->unbilled());
        $notes = collect($log->warnings)->pluck('note', 'record');
        $this->assertStringContainsString('-11,500.00', str_replace('−', '-', $notes['Main Cash']));
        $this->assertStringContainsString('5,000.00 is not billed', $notes['PO-1']);
        $this->assertTrue($this->voucherOf($overdrawn)->journalEntry->is_converted);
        $this->assertSame('-510000.00', $this->balanceOf('opening_balance_equity'));
    }

    public function test_receipts_clear_the_invoice_at_its_own_rate_and_the_bank_keeps_its_recorded_amount(): void
    {
        $invoice = $this->oldInvoice('INV-1', '1000', '2026-08-01', 'Paid', '1000');
        // 1,000 received less 10 tax = 990 × 285 = 282,150, less 500 charges = 281,650; the bank really paid 281,600.
        $payment = $this->payment('INV-1', '1000', '2026-09-01', '281600', ['wh_tax_percentage' => 1, 'wh_tax_amount_fc' => 10, 'remittance_charges' => 500]);

        $questions = $this->questions();
        $this->assertSame(["invoice:{$invoice->id}:rate"], array_keys($questions));
        $this->assertStringContainsString('285', $questions["invoice:{$invoice->id}:rate"]['hint']);
        $this->assertNull($invoice->refresh()->doc_status);

        [$log, $report] = $this->convert(["invoice:{$invoice->id}:rate" => 'usd 280']);
        $this->assertSame([], $log->questions);
        $this->assertSame(['Paid', '0.00', '280000.00', '2026-08-01'], [$invoice->refresh()->status, $invoice->amount_due, $invoice->base_total, $invoice->invoice_date->toDateString()]);
        $this->assertSame(['Paid', '1000.00'], [$invoice->old_status, $invoice->old_amount_paid]);
        $lines = $this->linesOf($this->voucherOf($payment)->journalEntry);
        $this->assertContains('HBL D 281600.00', $lines);
        $this->assertContains('1510 D 2850.00', $lines);
        $this->assertContains('5210 D 500.00', $lines);
        $this->assertContains('1310 C 280000.00', $lines);
        $this->assertContains('4800 C 4950.00', $lines);
        $this->assertCashUnchanged($this->bank);
        $this->assertSame('0.00', $this->row($report, 'Acme')['difference']);
    }

    public function test_advances_overpayments_and_short_payments(): void
    {
        $early = $this->oldInvoice('INV-1', '1000', '2026-09-15', 'Paid', '1000');
        $over = $this->oldInvoice('INV-2', '100', '2026-08-01', 'Paid', '500');
        $short = $this->oldInvoice('INV-3', '100', '2026-08-01', 'Partial', '95');
        $this->payment('INV-1', '1000', '2026-09-01', '285000');
        $this->payment('INV-2', '500', '2026-09-02', '142500');
        $this->payment('INV-3', '95', '2026-09-03', '27075');
        $answers = ["invoice:{$early->id}:rate" => 'USD 280', "invoice:{$over->id}:rate" => 'USD 280', "invoice:{$short->id}:rate" => 'USD 280'];

        $this->assertSame(["invoice:{$short->id}:short"], array_keys($this->questions($answers)));
        [$log, $report] = $this->convert($answers + ["invoice:{$short->id}:short" => 'deduction']);

        $this->assertSame(['Paid', 'Paid', 'Paid'], [$early->refresh()->status, $over->refresh()->status, $short->refresh()->status]);
        $this->assertSame('-114000.00', $this->balanceOf('customer_advances')); // 400 USD at 285
        $this->assertSame('1425.00', $this->balanceOf('customer_deductions'));
        $this->assertCashUnchanged($this->bank);
        $this->assertStringContainsString('INV-3: accepted as a deduction', $this->row($report, 'Acme')['why']);
        $this->assertStringContainsString('400.00 more than was owed', implode(' ', array_column($log->warnings, 'note')));
    }

    public function test_unmatched_payments_and_mixed_currencies_wait_for_the_owner(): void
    {
        $usd = $this->oldAccount('HBL USD', 'Bank', '50', 'USD');
        $noInvoice = $this->payment('WRONG-9', '100', '2026-09-01', '28500');
        $faceValue = $this->payment(null, '200', '2026-09-02', '57000', [], $usd);
        $transfer = $this->txn('JournalEntry', $usd, '100', '2026-09-20', $this->bank);
        $orphan = $this->txn('Expense', $this->cash, '300', '2026-09-21');
        $future = $this->expense($this->cash, '50', '2031-01-01');
        $this->acme->forceFill(['opening_balance' => '70'])->save();

        $keys = ["account:{$usd->id}:rate", "customer:{$this->acme->id}:opening", "transaction:{$noInvoice->transaction_id}:invoice", "transaction:{$faceValue->transaction_id}:invoice",
            "transaction:{$transfer->id}:amounts", "transaction:{$orphan->id}:account", "transaction:{$future->transaction_id}:date"];
        $this->assertEqualsCanonicalizing($keys, array_keys($this->questions()));

        $answers = array_combine($keys, ['279', 'USD 278', 'advance', 'advance', '100 28100', '5300', '2026-11-01']);
        $this->assertEqualsCanonicalizing(["transaction:{$faceValue->transaction_id}:received", "transaction:{$orphan->id}:account"], array_keys($this->questions($answers))); // 5300 is a group
        [$log, $report] = $this->convert(["transaction:{$faceValue->transaction_id}:received" => '198', "transaction:{$orphan->id}:account" => '5301'] + $answers);

        $this->assertSame([], $log->questions);
        $this->assertSame('148.00', app(BalanceService::class)->cash($usd)); // 50 + 198 − 100
        $this->assertStringContainsString('the old books used 57,000.00, really USD 198.00', $this->row($report, 'HBL USD')['why']);
        $this->assertSame('56950.00', $this->row($report, 'HBL USD')['before']);
        $this->assertStringContainsString('dated in the future', $this->row($report, 'Main Cash')['why']);
        $this->assertSame('70.00', CustomerInvoice::query()->where('is_opening', true)->sole()->amount_due);
    }

    public function test_old_salaries_are_copied_and_their_loans_reported(): void
    {
        $employee = Employee::create(['employee_name' => 'Ali', 'father_name' => 'B', 'phone' => '1', 'nic' => '1', 'gender' => 'Male', 'address' => 'x', 'city' => 'x', 'country' => 'x', 'joining_date' => '2020-01-01', 'basic_salary' => 30000, 'employee_type' => 'PERMANENT', 'status' => true]);
        $employee->forceFill(['salary' => 35000])->save();
        $txn = $this->txn('Salary', $this->bank, '29000', '2026-09-30');
        $run = SalaryRun::create(['month' => '2026-09', 'account_id' => $this->bank->id, 'status' => 'Paid', 'total_net_payable' => 29000, 'payment_date' => '2026-09-30', 'transaction_id' => $txn->id, 'processed_by' => $this->admin->id]);
        $run->lines()->create(['employee_id' => $employee->id, 'basic_salary' => 30000, 'loan_deduction' => 1000, 'loan_balance' => 9000]);
        $txn->forceFill(['reference_type' => 'salary_run', 'reference_id' => $run->id])->save();

        [$log] = $this->convert();

        $voucher = $this->voucherOf($txn);
        $this->assertSame(['5110 D 29000.00', 'HBL C 29000.00'], $this->linesOf($voucher->journalEntry));
        $this->assertFalse($voucher->visibleTo($this->userWith('vouchers.index')));
        $notes = implode(' ', array_column($log->warnings, 'note'));
        $this->assertStringContainsString('Loan balance 9,000.00', $notes);
        $this->assertStringContainsString('unused salary field (35,000.00)', $notes);
        $this->assertCashUnchanged($this->bank);
    }

    public function test_old_faults_are_kept_visible(): void
    {
        $byHand = $this->oldInvoice('INV-1', '100', '2026-08-01', 'Paid', '100');
        $cancelled = $this->oldInvoice('INV-2', '100', '2026-08-01', 'Cancelled');
        $draft = $this->oldInvoice('INV-3', '100', '2026-08-01', 'Draft');
        $deleted = $this->oldInvoice('INV-4', '100', '2026-08-01', 'Paid', '100');
        $orphan = $this->payment('INV-4', '100', '2026-09-01', '28500', [], null, $deleted);
        DB::table('customer_invoices')->where('id', $deleted->id)->update(['deleted_at' => now()]);

        [$log, $report] = $this->convert(["invoice:{$byHand->id}:rate" => 'USD 280']);
        $this->assertSame(["transaction:{$orphan->transaction_id}:invoice"], array_keys($log->questions));
        $this->assertStringContainsString('deleted', $log->questions["transaction:{$orphan->transaction_id}:invoice"]['hint']);
        $this->assertSame(['Sent', '100.00'], [$byHand->refresh()->status, $byHand->amount_due]);
        $this->assertSame(['Cancelled', 'Draft'], [$cancelled->refresh()->doc_status, $draft->refresh()->doc_status]);
        $this->assertStringContainsString('marked Paid without any payment', implode(' ', array_column($log->warnings, 'note')));
        $this->assertStringContainsString('old amount due was wrong', $this->row($report, 'Acme')['why']);
        $this->assertStringContainsString('waiting for an answer', $this->row($report, 'HBL')['why']);
    }

    public function test_payments_before_the_invoice_never_stop_the_conversion_or_use_other_money(): void
    {
        $invoice = $this->oldInvoice('INV-1', '1000', '2026-09-15', 'Paid', '1000');
        $lost = $this->oldInvoice('INV-2', '1000', '2026-09-20');
        $this->payment('INV-1', '1000', '2026-09-01', '285000');
        $second = $this->payment('INV-1', '500', '2026-09-05', '142500', [], null, $invoice);
        $second->transaction->update(['remarks' => str_repeat('x', 1500)]);
        $this->payment('INV-2', '1000', '2026-09-02', '0');
        $answers = ["invoice:{$invoice->id}:rate" => 'USD 280', "invoice:{$lost->id}:rate" => 'USD 280'];
        [$log, $report] = $this->convert($answers);

        $this->assertCount(1, $log->questions); // the receipt of 0 rupees
        $this->assertSame(['Paid', 'Sent'], [$invoice->refresh()->status, $lost->refresh()->status]);
        $this->assertStringContainsString('stays an advance', implode(' ', array_column($log->warnings, 'note')));
        $this->assertSame('-142500.00', $this->balanceOf('customer_advances')); // the other 500 USD is untouched
        $this->assertTrue($report->agrees);
    }

    public function test_the_comparison_reports_an_amount_that_was_copied_wrongly(): void
    {
        $expense = $this->expense($this->cash, '1500', '2026-08-05');
        $this->convert();
        DB::table('journal_lines')->where('journal_entry_id', $this->voucherOf($expense)->journal_entry_id)->update(['debit' => DB::raw('debit * 0.9'), 'credit' => DB::raw('credit * 0.9'), 'fc_debit' => DB::raw('fc_debit * 0.9'), 'fc_credit' => DB::raw('fc_credit * 0.9')]);
        $report = app(ConversionComparison::class)->report(new ConversionLog);
        $this->assertFalse($report->agrees);
        $this->assertStringContainsString('NOT EXPLAINED: 150.00', $this->row($report, 'Main Cash')['why']);

        $invoice = $this->oldInvoice('INV-1', '1000', '2026-08-01', 'Paid', '1000');
        $payment = $this->payment('INV-1', '1000', '2026-09-01', '285000');
        $log = new ConversionLog(["invoice:{$invoice->id}:rate" => 'USD 280']);
        app(LegacyConverter::class)->convert($log);
        DB::table('settlement_allocations')->where('document_id', $invoice->id)->update(['amount' => '900']);
        $this->assertStringContainsString('NOT EXPLAINED: 100.00', $this->row(app(ConversionComparison::class)->report($log), 'Acme')['why']);
        $this->assertNotNull($payment);
    }

    public function test_foreign_payments_and_unlikely_dates_are_asked_about(): void
    {
        $usd = $this->oldAccount('HBL USD', 'Bank', '5000', 'USD');
        $paid = $this->expense($usd, '29000', '2026-08-05');
        $typo = $this->expense($this->cash, '100', '2016-08-05');
        $answers = ["account:{$usd->id}:rate" => '280'];
        $this->assertEqualsCanonicalizing(["transaction:{$paid->transaction_id}:money", "transaction:{$typo->transaction_id}:date"], array_keys($this->questions($answers)));

        [$log, $report] = $this->convert($answers + ["transaction:{$paid->transaction_id}:money" => '100 290', "transaction:{$typo->transaction_id}:date" => '2026-08-05']);
        $this->assertSame([], $log->questions);
        $this->assertSame('4900.00', app(BalanceService::class)->cash($usd));
        $this->assertStringContainsString('the old books used -29,000.00, really USD -100.00', $this->row($report, 'HBL USD')['why']);
        $this->assertSame('2026-08-05', $this->voucherOf($typo)->voucher_date->toDateString());
    }

    public function test_setup_can_be_corrected_until_the_conversion_is_saved(): void
    {
        $wrong = $this->oldAccount('Meezan', 'Cash');
        $this->expense($wrong, '100', '2026-08-05');
        $wrong->update(['account_type' => 'Bank']);
        $settings = fn (string $month) => $this->put(route('accounting-settings.update'), ['require_second_approver' => 1, 'year_start_month' => $month, 'timezone' => 'Asia/Karachi',
            'map' => collect(AccountingSettings::ACCOUNT_MAP)->map(fn ($l, $p) => $this->ledger($p)->id)->all()]);
        $settings('1')->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->assertSame('2026-01-01', FiscalYear::query()->sole()->start_date->toDateString());
        $settings('7')->assertSessionHasNoErrors();

        $this->convert();
        $settings('1')->assertSessionHasErrors('year_start_month');
        $this->expectExceptionMessage("can't change");
        $wrong->refresh()->update(['account_type' => 'Cash']);
    }

    public function test_command_saves_only_when_everything_is_answered_and_is_safe_to_repeat(): void
    {
        $invoice = $this->oldInvoice('INV-1', '1000', '2026-08-01');
        $this->expense($this->cash, '1500', '2026-08-05');
        $counts = fn () => [Voucher::count(), JournalEntry::count(), DB::table('conversion_answers')->count()];

        $this->artisan('finance:convert')->expectsOutputToContain('1 questions')->assertSuccessful();
        $this->artisan('finance:convert', ['--commit' => true, '--force' => true])->expectsOutputToContain('Nothing was saved')->assertFailed();
        $this->assertSame([0, 0, 0], $counts());

        $file = tempnam(sys_get_temp_dir(), 'answers');
        file_put_contents($file, "\xEF\xBB\xBFQuestions\nkey,record,question,options,hint,answer\ninvoice:{$invoice->id}:rate,INV-1,\"What, currency\",x,,USD 280\n");
        $this->artisan('finance:convert', ['--answers' => $file])->expectsOutputToContain('Ready')->assertSuccessful();
        $this->assertSame([0, 0, 0], $counts());
        $this->artisan('finance:convert', ['--answers' => $file, '--commit' => true, '--force' => true])->expectsOutputToContain('Converted and saved')->assertSuccessful();
        unlink($file);
        $saved = $counts();
        $this->assertSame([3, 4, 1], $saved);

        // Work done afterwards is not mistaken for old data.
        $this->draftInvoice($this->acme);
        $this->artisan('finance:convert', ['--commit' => true, '--force' => true])->assertSuccessful();
        $this->assertSame($saved, $counts());
        $this->get(route('customer-invoices.show', $invoice))->assertOk();
        $this->get(route('vouchers.show', Voucher::query()->where('type', 'CPV')->sole()))->assertOk()->assertSee('OLD-');
    }
}
