<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\Attachment;
use App\Models\EmployeeLoan;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\Settlement;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\BalanceService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsHr;
use Tests\Support\BuildsPayroll;
use Tests\TestCase;

/** Deleting vouchers while the system is being tested. */
class VoucherCleanupTest extends TestCase
{
    use BuildsAccounting, BuildsHr, BuildsPayroll, RefreshDatabase;

    private Account $cash;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->cash = $this->moneyAccount('Main Cash', 'Cash', '1000');
    }

    private function switch(bool $on): TestResponse
    {
        $settings = app(AccountingSettings::class);

        return tap($this->put(route('accounting-settings.update'), ['year_start_month' => 7, 'timezone' => 'Asia/Karachi', 'voucher_cleanup' => $on ? 1 : 0,
            'map' => collect(AccountingSettings::ACCOUNT_MAP)->map(fn ($l, $k) => $settings->account($k)->id)->all()]), fn () => $this->app->forgetScopedInstances());
    }

    private function voucher(string $type, string $amount, string $date = '2026-11-10', bool $post = true): Voucher
    {
        $this->post(route('vouchers.store'), $this->asForm(['type' => $type, 'voucher_date' => $date, 'account_id' => $this->cash->id, 'lines' => [['ledger_account_id' => $this->ledger($type === 'CPV' ? '5303' : '4900')->id, 'amount' => $amount]]]))->assertSessionHasNoErrors();
        $voucher = Voucher::query()->latest('id')->first();
        if ($post) {
            $this->postDocument('vouchers', $voucher);
        }

        return $voucher;
    }

    private function erase(Voucher ...$vouchers): TestResponse
    {
        return $this->delete(route('vouchers.delete-selected'), ['ids' => array_map(fn ($v) => $v->id, $vouchers)]);
    }

    public function test_it_is_off_by_default_for_administrators_only_and_ends_by_itself(): void
    {
        $v = $this->voucher('CPV', '100');
        $this->erase($v)->assertForbidden();
        $this->get(route('vouchers.show', $v))->assertDontSee('delete-selected');

        $this->switch(true)->assertSessionHasNoErrors();
        $this->get(route('vouchers.index'))->assertSee('Testing mode')->assertSee('Delete ticked vouchers');
        $this->get(route('vouchers.show', $v))->assertSee('delete-selected');
        $this->get(route('accounting-settings.edit'))->assertSee('On until 20 Dec 2026');
        $other = $this->userWith('vouchers.index', 'vouchers.edit', 'vouchers.post', 'vouchers.reverse', 'accounting-settings.edit');
        $this->actingAs($other);
        $this->erase($v)->assertForbidden();
        $this->get(route('vouchers.index'))->assertDontSee('Delete ticked');
        $this->switch(false); // not theirs to change
        $this->actingAs($this->admin)->get(route('vouchers.index'))->assertSee('Testing mode');

        Carbon::setTestNow('2026-12-22 09:00:00');
        $this->erase($v)->assertForbidden();
        Carbon::setTestNow('2026-11-20 09:00:00');
        $this->switch(false);
        $this->erase($v)->assertForbidden();
        $this->assertModelExists($v);
    }

    public function test_vouchers_in_every_state_disappear_from_the_books(): void
    {
        $this->switch(true);
        Storage::fake('public');
        $before = JournalEntry::count();
        $posted = $this->voucher('CPV', '100');
        $draft = $this->voucher('CPV', '200', post: false);
        $this->post(route('attachments.store', ['vouchers', $draft->id]), ['attachments' => [UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')], 'attachment_titles' => ['A']]);
        $reversed = $this->voucher('CPV', '300');
        $this->reverseDocument('vouchers', $reversed, '2026-11-12')->assertSessionHas('success');
        $this->erase($posted, $draft, $reversed)->assertSessionHas('success', '3 vouchers deleted.')->assertSessionMissing('error');

        $this->assertSame([0, $before, 0, []], [Voucher::count(), JournalEntry::count(), Attachment::count(), Storage::disk('public')->allFiles()]);
        $this->assertSame(['0.00', '1000.00'], [$this->balanceOf('5303'), app(BalanceService::class)->cash($this->cash)]);
        $this->assertDatabaseHas('activity_log', ['description' => "{$posted->number} deleted during testing"]);
        $this->assertBooksBalance();
    }

    public function test_cash_never_goes_below_zero_and_locked_months_stay(): void
    {
        $this->switch(true);
        $in = $this->voucher('CRV', '5000', '2026-11-05');
        $out = $this->voucher('CPV', '4000', '2026-11-06');
        $this->erase($in)->assertSessionHas('error');
        $this->assertModelExists($in);
        $this->assertSame('Posted', $in->refresh()->doc_status);
        $this->erase($in, $out)->assertSessionHas('success', '2 vouchers deleted.'); // the payment first, whatever the order of the ticks

        // Without the receipt the payment in between was never covered.
        $in = $this->voucher('CRV', '5000', '2026-11-05');
        $out = $this->voucher('CPV', '4000', '2026-11-06');
        $this->reverseDocument('vouchers', $out, '2026-11-08');
        $this->reverseDocument('vouchers', $in, '2026-11-09')->assertSessionHas('success');
        $this->erase($in)->assertSessionHas('error');
        $this->erase($out, $in)->assertSessionHas('success', '2 vouchers deleted.');

        $old = $this->voucher('CPV', '10', '2026-10-05');
        FiscalPeriod::query()->where('start_date', '2026-10-01')->update(['status' => 'Locked']);
        $this->erase($old)->assertSessionHas('error');
        $this->assertModelExists($old);
        $this->assertBooksBalance();
    }

    public function test_a_deleted_receipt_opens_its_invoice_again(): void
    {
        $this->switch(true);
        $customer = $this->customer('Local', 'PKR');
        $invoice = $this->invoice($customer, '500', 'PKR', null);
        $receipt = $this->settle('customer', ['party_id' => $customer->id, 'account_id' => $this->cash->id, 'currency' => 'PKR', 'amount' => '500', 'allocations' => [$invoice->id => '500']]);
        $this->assertSame('Paid', $invoice->refresh()->status);
        $this->erase($receipt->voucher)->assertSessionHas('success');
        $this->assertSame(['500.00', 0], [$invoice->refresh()->amount_due, Settlement::count()]);
        $this->assertStoredTotalsAgree();
        $this->get(route('customer-invoices.show', $invoice))->assertOk();
    }

    public function test_loans_and_salary_payments_go_in_the_right_order(): void
    {
        $this->setUpHr();
        $this->switch(true);
        $this->voucher('CRV', '100000', '2026-10-01');
        $e = $this->employee('Ali');
        $loan = $this->loan($e, '1000', '500', '2026-11', date: '2026-10-02');
        $this->repay($loan, '200');
        $repayment = $loan->repayments()->first()->voucher;
        $this->erase($loan->voucher)->assertSessionHas('error');
        $this->erase($repayment)->assertSessionHas('success');
        $this->erase($loan->voucher)->assertSessionHas('success');
        $this->assertSame(0, EmployeeLoan::count());

        $run = $this->payroll('2026-10');
        $this->postDocument('payroll', $run);
        $payment = $this->paySalaries($run->refresh(), $this->cash);
        $this->erase($payment)->assertSessionHas('success');
        $this->assertSame('-30000.00', $this->balanceOf('salaries_payable')); // owed again
        $this->get(route('payroll.show', $run))->assertOk()->assertSee('Pay salaries');
        $this->assertPayrollAgrees();
    }
}
