<?php

namespace Tests\Feature\Finance;

use App\Http\Controllers\Finance\CustomerInvoiceController;
use App\Models\Customer;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\ExpenseHead;
use App\Models\Transaction;
use App\Services\Finance\LedgerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFinance;
use Tests\Support\BuildsInspections;
use Tests\TestCase;

/** Audit F-10: deleting an expense or payment left its transaction in the ledger. Now: void both. */
class VoidInsteadOfDeleteTest extends TestCase
{
    use BuildsFinance, BuildsInspections, RefreshDatabase;

    private function expense(string $amount = '400.00'): array
    {
        $cash = $this->makeAccount('Cash', '1000.00');
        $txn = $this->postTxn('Expense', $cash, $amount, '2026-01-10');
        $expense = Expense::create([
            'expense_head_id' => ExpenseHead::firstOrCreate(['expense_name' => 'Fuel'], ['status' => true])->id,
            'account_id' => $cash->id, 'transaction_id' => $txn->id, 'amount' => $amount, 'expense_date' => '2026-01-10',
        ]);

        return [$cash, $txn, $expense];
    }

    private function payment(): array
    {
        $cash = $this->makeAccount('Bank', '0.00', 'Bank');
        $customer = Customer::create(['customer_name' => 'C', 'contact_person' => 'X', 'status' => true]);
        $invoice = CustomerInvoice::create([
            'invoice_number' => 'INV-1', 'customer_id' => $customer->id, 'invoice_date' => '2026-01-01', 'due_date' => '2026-02-01',
            'subtotal' => '100.00', 'tax_amount' => '0.00', 'discount_amount' => '0.00', 'total_amount' => '100.00',
            'amount_paid' => '0.00', 'amount_due' => '100.00', 'status' => 'Sent',
        ]);
        $txn = $this->postTxn('CustomerReceipt', $cash, '28000.00', '2026-01-15');
        $payment = CustomerPayment::create([
            'customer_id' => $customer->id, 'transaction_id' => $txn->id, 'payment_date' => '2026-01-15',
            'invoice_reference' => 'INV-1', 'foreign_currency' => 'USD', 'invoiced_amount_fc' => '100.00', 'received_fc' => '100.00',
            'deduction_fc' => '0.00', 'wh_tax_percent' => '0.00', 'wh_tax_amount_fc' => '0.00', 'exchange_rate' => '280.000000',
            'expected_pkr' => '28000.00', 'actual_pkr_received' => '28000.00', 'remittance_charges' => '0.00',
            'pkr_gain_loss' => '0.00', 'fc_gain_loss' => '0.00', 'account_id' => $cash->id,
        ]);
        CustomerInvoiceController::syncInvoiceStatus('INV-1');

        return [$cash, $txn, $payment, $invoice];
    }

    public function test_voiding_a_payment_reopens_its_invoice(): void
    {
        $this->actingAs($this->userWithRole('Accountant'));
        [$bank, $txn, $payment, $invoice] = $this->payment();
        $this->assertSame('Paid', $invoice->fresh()->status);

        $this->delete(route('customer-payments.destroy', $payment), ['void_reason' => 'Bounced'])->assertRedirect();

        $this->assertNotNull($payment->fresh()->voided_at);
        $this->assertNotNull($txn->fresh()->voided_at);
        $this->assertSame('0.00', (string) $invoice->fresh()->amount_paid);
        $this->assertSame('100.00', (string) $invoice->fresh()->amount_due);
        $this->assertSame('0.00', app(LedgerService::class)->balanceAt($bank));
        $this->get(route('customer-payments.edit', $payment))->assertRedirect()->assertSessionHas('error');
    }
}
