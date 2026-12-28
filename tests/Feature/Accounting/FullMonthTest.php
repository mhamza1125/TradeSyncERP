<?php

namespace Tests\Feature\Accounting;

use App\Models\Account;
use App\Models\FiscalPeriod;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\Voucher;
use App\Services\Accounting\ControlAccounts;
use App\Services\Accounting\Money;
use App\Services\Payroll\LoanService;
use App\Services\Reports\StatementReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsHr;
use Tests\Support\BuildsPayroll;
use Tests\TestCase;

/** One whole month through the real screens: invoice, foreign receipt, bill, expense, transfer, loan, advance, payroll, payment, close. */
class FullMonthTest extends TestCase
{
    use BuildsAccounting, BuildsHr, BuildsPayroll, RefreshDatabase;

    private Account $cash;

    private function voucher(array $data): void
    {
        $this->post(route('vouchers.store'), $this->asForm($data + ['narration' => 'Month test', 'cheque_no' => uniqid('CHQ-')]))->assertSessionHasNoErrors()->assertSessionMissing('error');
        $this->postDocument('vouchers', Voucher::query()->latest('id')->first());
    }

    public function test_a_full_month(): void
    {
        $this->setUpAccounting();
        $this->setUpHr();
        $this->cash = $this->moneyAccount('Main Cash', 'Cash', '100000');
        $bank = $this->moneyAccount('HBL', 'Bank', '200000');
        $dollars = $this->moneyAccount('HBL USD', 'Bank', '0', 'USD');

        // Sales: 1,000 USD at 280, settled at 285 into the dollar account, then 600 USD moved to PKR at 286.
        $customer = $this->customer();
        $invoice = $this->invoice($customer);
        $this->invoice($customer, '500', 'USD', '281', ['invoice_date' => '2026-10-15']);
        $this->settle('customer', ['party_id' => $customer->id, 'currency' => 'USD', 'account_id' => $dollars->id, 'amount' => '1000', 'exchange_rate' => '285', 'settle_date' => '2026-10-12', 'allocations' => [$invoice->id => '1000']]);
        $this->assertSame('-5000.00', $this->balanceOf('exchange_difference'));
        $this->voucher(['type' => 'CONTRA', 'voucher_date' => '2026-10-14', 'account_id' => $dollars->id, 'to_account_id' => $bank->id, 'amount' => '600', 'to_amount' => '171600']);

        // Purchases and expenses.
        $vendor = Supplier::create(['name' => 'Paper House', 'status' => true, 'is_factory' => false, 'is_vendor' => true]);
        $this->post(route('supplier-bills.store'), $this->asForm(['supplier_id' => $vendor->id, 'bill_date' => '2026-10-08', 'due_date' => '2026-10-20', 'currency_code' => 'PKR', 'supplier_reference' => 'PH-1',
            'lines' => [['ledger_account_id' => $this->ledger('5306')->id, 'amount' => '20000']]]))->assertSessionHasNoErrors();
        $bill = SupplierBill::query()->sole();
        $this->postDocument('supplier-bills', $bill);
        $this->settle('supplier', ['party_id' => $vendor->id, 'currency' => 'PKR', 'account_id' => $bank->id, 'amount' => '12000', 'settle_date' => '2026-10-18', 'allocations' => [$bill->id => '12000']]);
        $this->voucher(['type' => 'CPV', 'voucher_date' => '2026-10-09', 'account_id' => $this->cash->id, 'lines' => [['ledger_account_id' => $this->ledger('5301')->id, 'amount' => '25000']]]);

        // People: a loan, an advance, one absent day, payroll and part of the salaries paid.
        [$ali, $bilal] = [$this->employee('Ali', '60000'), $this->employee('Bilal', '45000')];
        $loan = $this->loan($ali, '30000', '10000', '2026-10', date: '2026-10-05');
        $this->loan($bilal, '5000', '5000', '2026-10', 'advance', date: '2026-10-20');
        $this->summary($bilal, '2026-10', absent: '1');
        $run = $this->payroll('2026-10');
        $this->postDocument('payroll', $run);
        $this->assertSame('88500.00', $run->refresh()->net); // 60,000 - 10,000 and 45,000 - 1,500 - 5,000
        $this->paySalaries($run, $bank, [$run->lines->firstWhere('employee_id', $ali->id)->id => '50000'], '2026-10-31');

        // Close.
        $october = FiscalPeriod::query()->where('name', 'Oct 2026')->sole();
        $this->post(route('fiscal-periods.lock', $october), ['counts' => [$this->cash->id => $this->balanceOf($this->cash->ledgerAccount, '2026-10-31')]])->assertSessionHas('success');
        $this->post(route('documents.action', ['payroll', $run->id, 'reverse']), ['date' => '2026-10-31', 'reason' => 'Too late'])->assertSessionHas('error');

        $statements = app(StatementReports::class);
        $trial = $statements->trialBalance('2026-10-01', '2026-10-31');
        $this->assertTrue($trial->agrees);
        $total = array_values(array_slice(end($trial->rows)['cells'], 1));
        $this->assertSame([$total[0], $total[2], $total[4]], [$total[1], $total[3], $total[5]]);
        $this->assertTrue($statements->balanceSheet('2026-10-31')->agrees, 'assets equal liabilities plus equity');

        // Income 280,000 + 140,500 + exchange 5,000 + 600. Costs 20,000 + 25,000 + salaries 103,500.
        $income = array_column(array_column($statements->profitLoss('2026-10-01', '2026-10-31')->rows, 'cells'), null, 'account');
        $this->assertContains('277600.00', array_map(fn ($c) => array_values($c)[1] ?? null, $income));

        foreach (app(ControlAccounts::class)->compare('2026-10-31') as $row) {
            $this->assertSame('0.00', $row['gap'], $row['name']);
        }
        $this->assertSame(['140500.00', '-8000.00', '20000.00', '0.00', '-38500.00'], array_map(fn ($p) => $this->balanceOf($p, '2026-10-31'), ['receivables', 'payables', 'employee_loans', 'salary_advances', 'salaries_payable']));
        $this->assertSame('20000.00', app(LoanService::class)->balance($loan));
        $this->assertStoredTotalsAgree();
        $this->assertBooksBalance();
        $this->assertTrue(Money::isPositive($this->balanceOf($dollars->ledgerAccount)));
    }
}
