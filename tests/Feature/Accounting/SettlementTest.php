<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\Customer;
use App\Models\FiscalPeriod;
use App\Models\Settlement;
use App\Models\Voucher;
use App\Services\Accounting\SettlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\TestCase;

class SettlementTest extends TestCase
{
    use BuildsAccounting, RefreshDatabase;

    private Account $bank;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->bank = $this->moneyAccount('HBL', 'Bank', '500000');
        $this->customer = $this->customer();
    }

    private function money(array $data): array
    {
        return $data + ['party_id' => $this->customer->id, 'currency' => 'USD', 'account_id' => $this->bank->id, 'exchange_rate' => '285'];
    }

    private function advance(string $currency = 'USD'): array
    {
        return app(SettlementService::class)->advance('customer', $this->customer->id, $currency);
    }

    public function test_worked_example_the_difference_in_rate_is_exchange_gain_not_income(): void
    {
        $i = $this->invoice($this->customer);
        $s = $this->settle('customer', $this->money(['amount' => '1000', 'allocations' => [$i->id => '1000']]));
        $this->assertSame('BRV', $s->voucher->type);
        $this->assertEqualsCanonicalizing(['HBL D 285000.00', '1310 C 280000.00', '4800 C 5000.00'], $this->linesOf($s->voucher->journalEntry));
        $this->assertSame(['Paid', '0.00', '1000.00'], [$i->refresh()->status, $i->amount_due, $i->amount_paid]);
        $this->assertSame('-280000.00', $this->balanceOf('inspection_income'));
        $this->assertSame('0.00', $this->balanceOf('receivables'));
        $this->assertBooksBalance();
        $this->assertStoredTotalsAgree();
        foreach ([route('settlements.show', $s), route('receipts.index'), route('customer-invoices.show', $i), route('vouchers.show', $s->voucher), route('vouchers.print', $s->voucher)] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_fault_8_a_customer_deduction_closes_the_invoice(): void
    {
        $i = $this->invoice($this->customer, '100');
        $s = $this->settle('customer', $this->money(['amount' => '95', 'deduction' => '5', 'exchange_rate' => '280', 'allocations' => [$i->id => '100']]));
        $this->assertEqualsCanonicalizing(['HBL D 26600.00', '1310 C 28000.00', '5220 D 1400.00'], $this->linesOf($s->voucher->journalEntry));
        $this->assertSame(['Paid', '0.00'], [$i->refresh()->status, $i->amount_due]);
    }

    public function test_fault_9_an_overpayment_is_an_advance_that_can_be_used_and_refunded(): void
    {
        $i = $this->invoice($this->customer, '100');
        $s = $this->settle('customer', $this->money(['amount' => '500', 'exchange_rate' => '282', 'allocations' => [$i->id => '100']]));
        $this->assertSame(['Paid', '400.00'], [$i->refresh()->status, $s->refresh()->advance]);
        $this->assertSame(['400.00', '112800.00'], $this->advance());

        // Used on a later invoice: the advance keeps its value, the gap to the invoice's rate is exchange.
        $j = $this->invoice($this->customer, '300', rate: '290', extra: ['invoice_date' => '2026-11-11', 'due_date' => null]);
        $use = ['party_id' => $this->customer->id, 'currency' => 'USD', 'kind' => 'apply_advance', 'settle_date' => '2026-11-12'];
        $this->post(route('receipts.store'), ['allocations' => [$j->id => '300']] + ['settle_date' => '2026-11-09'] + $use)->assertSessionHas('error');
        $a = $this->settle('customer', ['allocations' => [$j->id => '300']] + $use);
        $this->assertSame('JV', $a->voucher->type);
        $this->assertEqualsCanonicalizing(['2120 D 84600.00', '1310 C 87000.00', '4800 D 2400.00'], $this->linesOf($a->voucher->journalEntry));
        $this->assertSame('Paid', $j->refresh()->status);
        $this->assertSame(['100.00', '28200.00'], $this->advance());

        // More than what is left can't be used or refunded; the receipt can't be reversed while its advance is used.
        $this->post(route('receipts.store'), $this->money(['kind' => 'refund', 'amount' => '101', 'settle_date' => '2026-11-13']))->assertSessionHas('error');
        $this->reverseDocument('vouchers', $s->voucher, '2026-11-14')->assertSessionHas('error');
        $r = $this->settle('customer', $this->money(['kind' => 'refund', 'amount' => '100', 'exchange_rate' => '290', 'settle_date' => '2026-11-13']));
        $this->assertSame('BPV', $r->voucher->type);
        $this->assertEqualsCanonicalizing(['2120 D 28200.00', 'HBL C 29000.00', '4800 D 800.00'], $this->linesOf($r->voucher->journalEntry));
        $this->assertSame(['0.00', '0.00'], $this->advance());

        // Reversing in the opposite order restores everything.
        foreach ([$r, $a, $s] as $x) {
            $this->reverseDocument('vouchers', $x->voucher, '2026-11-15')->assertSessionHas('success');
        }
        $this->assertSame(['Sent', '100.00', 'Sent', '300.00'], [$i->refresh()->status, $i->amount_due, $j->refresh()->status, $j->amount_due]);
        $this->assertSame(['0.00', '0.00'], $this->advance());
        $this->assertSame('500000.00', $this->balanceOf($this->bank->ledgerAccount));
        $this->assertBooksBalance();
        $this->assertStoredTotalsAgree();
    }

    public function test_withholding_tax_and_bank_charges_over_several_invoices(): void
    {
        $i = $this->invoice($this->customer, '600');
        $j = $this->invoice($this->customer, '500', rate: '281');
        $data = $this->money(['amount' => '960', 'withholding_tax' => '40', 'exchange_rate' => '283.5', 'bank_charges' => '2500', 'cheque_no' => 'TT-9', 'cheque_date' => '2026-11-09',
            'allocations' => [$i->id => '600', $j->id => '400']]);
        $this->post(route('receipts.store'), ['kind' => 'money', 'settle_date' => '2026-11-10', 'bank_amount' => '272160'] + $data)->assertSessionHas('error'); // forgot the charges
        $s = $this->settle('customer', ['bank_amount' => '269660'] + $data);
        // 960 × 283.5 − 2,500 = 269,660; receivable 600 × 280 + 400 × 281 = 280,400; tax 40 × 283.5 = 11,340.
        $this->assertEqualsCanonicalizing(['HBL D 269660.00', '1310 C 168000.00', '1310 C 112400.00', '1510 D 11340.00', '5210 D 2500.00', '4800 C 3100.00'], $this->linesOf($s->voucher->journalEntry));
        $this->assertSame(['Paid', 'Partial', '100.00'], [$i->refresh()->status, $j->refresh()->status, $j->amount_due]);
        $this->assertSame('TT-9', $s->voucher->cheque_no);
        $this->assertStoredTotalsAgree();
    }

    public function test_receiving_into_a_foreign_bank_account_and_paying_in_parts_leaves_no_paisa(): void
    {
        $usd = $this->moneyAccount('USD Bank', 'Bank', '0', 'USD');
        $i = $this->invoice($this->customer, '100', rate: '280.333333');
        foreach (['33.33', '33.33', '33.34'] as $part) {
            $s = $this->settle('customer', $this->money(['account_id' => $usd->id, 'amount' => $part, 'exchange_rate' => '280.333333', 'allocations' => [$i->id => $part]]));
            $this->assertSame($part, $s->bank_amount);
        }
        $this->assertSame(['Paid', '0.00', '28033.33'], [$i->refresh()->status, $this->balanceOf('receivables'), $this->balanceOf($usd->ledgerAccount)]);
        $this->assertBooksBalance();
    }

    public function test_what_cannot_be_settled(): void
    {
        $i = $this->invoice($this->customer, '100');
        $draft = $this->draftInvoice($this->customer, '100');
        $other = $this->invoice($this->customer('Other'), '100');
        $euro = $this->invoice($this->customer, '100', 'EUR', '300');
        $go = fn (array $data) => $this->post(route('receipts.store'), $this->money($data) + ['kind' => 'money', 'settle_date' => '2026-11-10']);
        $go(['amount' => '50', 'allocations' => [$i->id => '60']])->assertSessionHasErrors('allocations');
        $go(['amount' => '200', 'allocations' => [$i->id => '101']])->assertSessionHas('error');
        foreach ([$draft, $other, $euro] as $wrong) {
            $go(['amount' => '100', 'allocations' => [$wrong->id => '100']])->assertSessionHas('error');
        }
        $go(['amount' => '100', 'settle_date' => '2026-09-30', 'allocations' => [$i->id => '100']])->assertSessionHas('error');
        $go(['amount' => '100', 'settle_date' => '2031-01-01'])->assertSessionHasErrors('settle_date');
        $go(['amount' => '100', 'exchange_rate' => ''])->assertSessionHasErrors('exchange_rate');
        $go(['amount' => '90', 'deduction' => '5', 'allocations' => [$i->id => '50']])->assertSessionHasErrors('deduction');
        $go(['amount' => '100', 'account_id' => $this->moneyAccount('Euro bank', 'Bank', currency: 'EUR')->id])->assertSessionHas('error');
        $closed = $this->moneyAccount('Old bank', 'Bank');
        $closed->update(['status' => false]);
        $go(['amount' => '100', 'account_id' => $closed->id])->assertSessionHasErrors('account_id');
        $this->assertSame([0, 0], [Settlement::count(), Voucher::count()]);
    }

    public function test_two_draft_receipts_for_one_invoice_cannot_both_post(): void
    {
        $i = $this->invoice($this->customer, '100');
        $a = $this->draftSettlement('customer', $this->money(['amount' => '100', 'allocations' => [$i->id => '100']]));
        $b = $this->draftSettlement('customer', $this->money(['amount' => '100', 'allocations' => [$i->id => '100']]));
        $this->postDocument('vouchers', $a->voucher);
        $this->actingAs($this->approver)->post(route('documents.action', ['vouchers', $b->voucher_id, 'approve-post']))->assertSessionHas('error');
        $this->post(route('documents.action', ['vouchers', $a->voucher_id, 'approve-post']))->assertSessionHas('error');
        $this->assertSame(['Draft', '100.00'], [$b->voucher->refresh()->doc_status, $i->refresh()->amount_paid]);
        // A generated voucher can't be edited behind the receipt's back.
        $this->get(route('vouchers.edit', $b->voucher))->assertRedirect();
    }

    public function test_a_locked_month_refuses_the_receipt(): void
    {
        $i = $this->invoice($this->customer, '100');
        $s = $this->draftSettlement('customer', $this->money(['amount' => '100', 'settle_date' => '2026-10-20', 'allocations' => [$i->id => '100']]));
        FiscalPeriod::query()->where('name', 'Oct 2026')->update(['status' => 'Locked']);
        $this->actingAs($this->approver)->post(route('documents.action', ['vouchers', $s->voucher_id, 'approve-post']))->assertSessionHas('error');
        $this->assertSame('Sent', $i->refresh()->status);
    }
}
