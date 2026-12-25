<?php

namespace Tests\Feature\Accounting;

use App\Models\JournalEntry;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\TestCase;

class SupplierBillTest extends TestCase
{
    use BuildsAccounting, RefreshDatabase;

    private Supplier $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
        $this->vendor = Supplier::create(['name' => 'Paper House', 'status' => true, 'is_factory' => false, 'is_vendor' => true]);
    }

    private function data(array $extra = []): array
    {
        return $extra + ['supplier_id' => $this->vendor->id, 'bill_date' => '2026-11-01', 'due_date' => '2026-11-15', 'currency_code' => 'PKR', 'supplier_reference' => 'PH-1',
            'lines' => [['ledger_account_id' => $this->ledger('5306')->id, 'description' => 'Paper', 'amount' => '8000'], ['ledger_account_id' => $this->ledger('5304')->id, 'amount' => '2000']]];
    }

    private function bill(array $extra = []): SupplierBill
    {
        $this->post(route('supplier-bills.store'), $this->asForm($this->data($extra)))->assertSessionHasNoErrors()->assertSessionMissing('error');

        return tap(SupplierBill::query()->latest('id')->firstOrFail(), fn ($b) => $this->postDocument('supplier-bills', $b));
    }

    private function order(string $total = '10000'): PurchaseOrder
    {
        $this->post(route('purchase-orders.store'), ['supplier_id' => $this->vendor->id, 'po_date' => '2026-10-20', 'items' => [['description' => 'Paper', 'quantity' => '1', 'unit_price' => $total]]])->assertSessionHasNoErrors();

        return PurchaseOrder::query()->latest('id')->firstOrFail();
    }

    public function test_a_bill_is_owed_then_paid_in_parts(): void
    {
        $cash = $this->moneyAccount(holds: '50000');
        $b = $this->bill();
        $this->assertSame(['5306 D 8000.00', '5304 D 2000.00', '2110 C 10000.00'], $this->linesOf($b->journalEntry));
        $this->assertSame(['Unpaid', '-10000.00'], [$b->status, $this->balanceOf('payables')]);
        $pay = ['party_id' => $this->vendor->id, 'currency' => 'PKR', 'account_id' => $cash->id];
        $p = $this->settle('supplier', $pay + ['amount' => '4000', 'allocations' => [$b->id => '4000']]);
        $this->assertSame('CPV', $p->voucher->type);
        $this->assertEqualsCanonicalizing(['2110 D 4000.00', 'Main Cash C 4000.00'], $this->linesOf($p->voucher->journalEntry));
        $this->assertSame('Partial', $b->refresh()->status);
        // Paid with more than is owed: the rest is an advance to the supplier.
        $this->settle('supplier', $pay + ['amount' => '7000', 'allocations' => [$b->id => '6000']]);
        $this->assertSame(['Paid', '1000.00'], [$b->refresh()->status, $this->balanceOf('supplier_advances')]);
        $next = $this->bill(['supplier_reference' => 'PH-2', 'lines' => [['ledger_account_id' => $this->ledger('5306')->id, 'amount' => '900']]]);
        $this->settle('supplier', ['kind' => 'apply_advance', 'party_id' => $this->vendor->id, 'currency' => 'PKR', 'allocations' => [$next->id => '900']]);
        $back = $this->settle('supplier', $pay + ['kind' => 'refund', 'amount' => '100']);
        $this->assertSame('CRV', $back->voucher->type);
        $this->assertSame(['Paid', '0.00', '0.00'], [$next->refresh()->status, $this->balanceOf('supplier_advances'), $this->balanceOf('payables')]);

        $this->reverseDocument('supplier-bills', $b, '2026-11-18')->assertSessionHas('error');
        $this->reverseDocument('vouchers', $p->voucher, '2026-11-18')->assertSessionHas('success');
        $this->assertSame(['Partial', '4000.00'], [$b->refresh()->status, $b->amount_due]);
        $this->assertBooksBalance();
        $this->assertStoredTotalsAgree();
        foreach ([route('supplier-bills.index'), route('supplier-bills.show', $b), route('supplier-payments.index'), route('settlements.show', $p), route('supplier-payments.create', ['party_id' => $this->vendor->id])] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_a_foreign_bill_paid_from_a_foreign_bank_account(): void
    {
        $usd = $this->moneyAccount('USD Bank', 'Bank', '1000', 'USD', '270');
        $b = $this->bill(['currency_code' => 'USD', 'exchange_rate' => '280', 'lines' => [['ledger_account_id' => $this->ledger('5306')->id, 'amount' => '100']]]);
        $p = $this->settle('supplier', ['party_id' => $this->vendor->id, 'currency' => 'USD', 'account_id' => $usd->id, 'exchange_rate' => '290', 'amount' => '100', 'allocations' => [$b->id => '100']]);
        // The dollars cost 270 each and cleared a debt booked at 280.
        $this->assertEqualsCanonicalizing(['2110 D 28000.00', 'USD Bank C 27000.00', '4800 C 1000.00'], $this->linesOf($p->voucher->journalEntry));
        $this->assertSame(['Paid', '243000.00'], [$b->refresh()->status, $this->balanceOf($usd->ledgerAccount)]);
        $this->assertBooksBalance();
    }

    public function test_paying_more_than_the_cash_held_is_refused(): void
    {
        $cash = $this->moneyAccount(holds: '5000');
        $b = $this->bill();
        $s = $this->draftSettlement('supplier', ['party_id' => $this->vendor->id, 'currency' => 'PKR', 'account_id' => $cash->id, 'amount' => '10000', 'allocations' => [$b->id => '10000']]);
        $this->actingAs($this->approver)->post(route('documents.action', ['vouchers', $s->voucher_id, 'approve-post']))->assertSessionHas('error');
        $this->assertSame(['Unpaid', '5000.00'], [$b->refresh()->status, $this->balanceOf($cash->ledgerAccount)]);
    }

    public function test_fault_11_a_purchase_order_has_a_supplier_posts_nothing_and_is_billed_once(): void
    {
        $this->post(route('purchase-orders.store'), ['po_date' => '2026-10-20', 'items' => [['description' => 'x', 'quantity' => 1, 'unit_price' => 5]]])->assertSessionHasErrors('supplier_id');
        $o = $this->order();
        $this->assertSame(0, JournalEntry::count());
        $this->get(route('supplier-bills.create', ['purchase_order_id' => $o->id]))->assertOk()->assertSee($o->po_number);
        $line = fn ($a) => ['purchase_order_id' => $o->id, 'supplier_reference' => null, 'lines' => [['ledger_account_id' => $this->ledger('5306')->id, 'amount' => $a]]];
        $b = $this->bill($line('6000'));
        $this->assertSame('4000.00', $o->unbilled());
        $this->post(route('supplier-bills.store'), $this->data($line('4000.01')))->assertSessionHas('error');
        $this->get(route('purchase-orders.show', $o))->assertOk()->assertSee('Partly billed')->assertSee($b->number);
        $this->get(route('purchase-orders.index'))->assertOk()->assertSee('Partly billed');
        $this->get(route('purchase-orders.export-pdf', $o))->assertOk();
        $this->get(route('purchase-orders.export-list-pdf'))->assertOk();
        $this->put(route('purchase-orders.update', $o), ['supplier_id' => $this->vendor->id, 'po_date' => '2026-10-20', 'items' => [['description' => 'Paper', 'quantity' => '1', 'unit_price' => '5999']]])->assertSessionHasErrors('items');
        $this->delete(route('purchase-orders.destroy', $o))->assertForbidden();
        $this->reverseDocument('supplier-bills', $b, '2026-11-18');
        $this->assertSame('10000.00', $o->unbilled());
    }

    public function test_only_suppliers_we_buy_from_can_be_billed_and_the_same_bill_is_entered_once(): void
    {
        $factory = Supplier::create(['name' => 'Inspected Mill', 'status' => true])->refresh();
        $this->assertSame([true, false], [$factory->is_factory, $factory->is_vendor]);
        $this->post(route('supplier-bills.store'), $this->data(['supplier_id' => $factory->id]))->assertSessionHasErrors('supplier_id');
        $b = $this->bill();
        $this->post(route('supplier-bills.store'), $this->data())->assertSessionHasErrors('supplier_reference');
        $this->post(route('supplier-bills.store'), $this->data(['supplier_reference' => 'X', 'lines' => [['ledger_account_id' => $this->ledger('payables')->id, 'amount' => '5']]]))->assertSessionHasErrors('lines.0.ledger_account_id');
        $this->put(route('supplier-bills.update', $b), $this->data())->assertSessionHas('error');
        // One record can be both; it can't be neither.
        $this->put(route('masters.suppliers.update', $factory), ['name' => 'Inspected Mill', 'status' => 1, 'is_factory' => 0, 'is_vendor' => 0])->assertSessionHasErrors('is_vendor');
        $this->put(route('masters.suppliers.update', $factory), ['name' => 'Inspected Mill', 'status' => 1, 'is_factory' => 1, 'is_vendor' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($factory->refresh()->is_vendor);
        $this->actingAs($this->userWith('supplier-bills.index'))->post(route('supplier-bills.store'), $this->data())->assertForbidden();
    }
}
