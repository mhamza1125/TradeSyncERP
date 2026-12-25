<?php

namespace Tests\Feature\Accounting;

use App\Models\CreditNote;
use App\Models\CustomerInvoice;
use App\Models\JournalEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\TestCase;

class InvoiceTest extends TestCase
{
    use BuildsAccounting, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
    }

    public function test_a_draft_posts_nothing_and_issuing_posts_receivable_income_and_tax(): void
    {
        $i = $this->draftInvoice($this->customer(), extra: ['tax_amount' => '50', 'discount_amount' => '50']);
        $this->assertSame(['Draft', 'Draft', '1000.00', '280000.00', null], [$i->doc_status, $i->status, $i->total_amount, $i->base_total, $i->journal_entry_id]);
        $entry = $this->postDocument('customer-invoices', $i);
        $this->assertSame(['1310 D 280000.00', '4100 C 266000.00', '2210 C 14000.00'], $this->linesOf($entry));
        $this->assertSame(['Posted', 'Sent', '1000.00'], [$i->doc_status, $i->status, $i->amount_due]);
        $this->assertSame('Overdue', $i->display_status);
        $this->assertBooksBalance();
    }

    public function test_fault_7_an_issued_invoice_cannot_be_edited_deleted_or_set_to_paid(): void
    {
        $i = $this->invoice($this->customer());
        $payload = ['customer_id' => $i->customer_id, 'currency_code' => 'USD', 'exchange_rate' => '280', 'invoice_date' => '2026-10-01', 'status' => 'Paid', 'items' => [['amount' => '10']]];
        $this->get(route('customer-invoices.edit', $i))->assertRedirect(route('customer-invoices.show', $i));
        $this->put(route('customer-invoices.update', $i), $payload)->assertSessionHas('error');
        $this->assertSame(['1000.00', 'Sent'], [$i->refresh()->total_amount, $i->status]);
        $this->delete("/customer-invoices/{$i->id}")->assertStatus(405);
        $this->assertThrows(fn () => $i->delete());
        $this->assertThrows(fn () => $i->update(['total_amount' => '10']));

        // A draft can be edited, but its status is never taken from the form.
        $d = $this->draftInvoice($this->customer('B'));
        $this->put(route('customer-invoices.update', $d), ['customer_id' => $d->customer_id] + $payload)->assertSessionHasNoErrors();
        $this->assertSame(['10.00', '2800.00', 'Draft', 1], [$d->refresh()->total_amount, $d->base_total, $d->status, $d->items()->count()]);
    }

    public function test_validation_and_permissions(): void
    {
        $c = $this->customer();
        $base = ['customer_id' => $c->id, 'currency_code' => 'USD', 'exchange_rate' => '280', 'invoice_date' => '2026-10-01', 'items' => [['amount' => '100']]];
        $this->post(route('customer-invoices.store'), ['exchange_rate' => ''] + $base)->assertSessionHasErrors('exchange_rate');
        $this->post(route('customer-invoices.store'), ['discount_amount' => '101'] + $base)->assertSessionHasErrors('discount_amount');
        $this->post(route('customer-invoices.store'), ['items' => [['amount' => '-5']]] + $base)->assertSessionHasErrors('items.0.amount');
        $this->post(route('customer-invoices.store'), ['items' => [['amount' => '0']]] + $base)->assertSessionHasErrors('items');
        $this->post(route('customer-invoices.store'), ['items' => [['amount' => '1.005']]] + $base)->assertSessionHasErrors('items.0.amount');
        // PKR needs no rate and is always 1.
        $pkr = $this->draftInvoice($c, '100', 'PKR', '5');
        $this->assertSame(['1.000000', '100.00'], [$pkr->exchange_rate, $pkr->base_total]);

        $this->actingAs($this->userWith('customer-invoices.index'));
        $this->post(route('customer-invoices.store'), $base)->assertForbidden();
        $this->post(route('documents.action', ['customer-invoices', $pkr->id, 'approve-post']))->assertForbidden();
        $this->get(route('credit-notes.index'))->assertForbidden();
        $this->get(route('receipts.index'))->assertForbidden();
        $this->get(route('supplier-bills.index'))->assertForbidden();
    }

    public function test_the_same_invoice_posts_once_and_the_maker_cannot_approve(): void
    {
        $i = $this->draftInvoice($this->customer());
        $this->post(route('documents.action', ['customer-invoices', $i->id, 'approve-post']))->assertSessionHas('error');
        $this->postDocument('customer-invoices', $i);
        $this->actingAs($this->approver)->post(route('documents.action', ['customer-invoices', $i->id, 'approve-post']))->assertSessionHas('error');
        $this->assertSame(1, JournalEntry::query()->where('source_type', CustomerInvoice::class)->count());
    }

    public function test_the_pdf_shows_only_the_customers_currency(): void
    {
        $i = $this->invoice($this->customer());
        $html = view('exports.customer-invoice-pdf', ['invoice' => $i->load('items', 'customer', 'bank')])->render();
        $this->assertStringContainsString('USD', $html);
        $this->assertStringNotContainsString('280', $html);
        $this->assertStringNotContainsString('PKR', $html);
        $this->get(route('customer-invoices.export-pdf', $i))->assertOk();
    }

    public function test_credit_notes_reduce_what_is_owed_at_the_invoice_rate(): void
    {
        $i = $this->invoice($this->customer(), extra: ['tax_amount' => '100']);
        $data = ['credit_date' => '2026-11-01', 'amount' => '110', 'tax_amount' => '10', 'ledger_account_id' => $this->ledger('4100')->id, 'reason' => 'Agreed price cut'];
        $this->post(route('credit-notes.store', $i), ['amount' => '1100.01'] + $data)->assertSessionHasErrors('amount');
        $this->post(route('credit-notes.store', $i), ['ledger_account_id' => $this->ledger('1310')->id] + $data)->assertSessionHasErrors('ledger_account_id');
        $this->post(route('credit-notes.store', $i), ['credit_date' => '2026-09-30'] + $data)->assertSessionHasErrors('credit_date');
        $this->post(route('credit-notes.store', $i), $data)->assertSessionHasNoErrors();
        $note = CreditNote::firstOrFail();
        $this->assertSame('1100.00', $i->refresh()->amount_due);
        $this->assertSame(['4100 D 28000.00', '2210 D 2800.00', '1310 C 30800.00'], $this->linesOf($this->postDocument('credit-notes', $note)));
        $this->assertSame(['990.00', '110.00', 'Partial'], [$i->refresh()->amount_due, $i->amount_credited, $i->status]);
        $this->assertStoredTotalsAgree();

        $this->reverseDocument('customer-invoices', $i, '2026-11-02')->assertSessionHas('error');
        $this->reverseDocument('credit-notes', $note, '2026-11-05')->assertSessionHas('success');
        $this->assertSame(['1100.00', 'Sent'], [$i->refresh()->amount_due, $i->status]);
        $this->reverseDocument('customer-invoices', $i, '2026-11-04')->assertSessionHas('error');
        $this->reverseDocument('customer-invoices', $i, '2026-11-05')->assertSessionHas('success');
        $this->assertSame(['0.00', 'Cancelled'], [$i->refresh()->amount_due, $i->status]);
        $this->assertSame('0.00', $this->balanceOf('receivables'));
        $this->assertBooksBalance();
        $this->assertStoredTotalsAgree();
        foreach ([route('credit-notes.show', $note), route('credit-notes.print', $note), route('credit-notes.index'), route('customer-invoices.show', $i), route('customer-invoices.index', ['status' => 'Overdue'])] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_an_opening_invoice_goes_to_opening_balance_equity(): void
    {
        $i = $this->draftInvoice($this->customer(), extra: ['is_opening' => '1']);
        $this->assertSame(['1310 D 280000.00', '3900 C 280000.00'], $this->linesOf($this->postDocument('customer-invoices', $i)));
    }
}
