<?php

namespace Tests\Feature\Conversion;

use App\Services\Conversion\OldCashBook;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsFinance;
use Tests\Support\BuildsInspections;
use Tests\TestCase;

/**
 * Balances of the old cash book, read by the data conversion for its before-and-after comparison.
 * Its screens and PDF were replaced by the cash and bank book (see FinancialReportsTest).
 * Audit F-09 / F-21 / FN-1: one balance rule, correct opening balances, exact decimals.
 */
class OldCashBookTest extends TestCase
{
    use BuildsFinance, BuildsInspections, RefreshDatabase;

    private OldCashBook $book;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->userWithRole('Admin'));
        $this->book = app(OldCashBook::class);
    }

    public function test_effect_rule_per_transaction_type(): void
    {
        $cash = $this->makeAccount('Cash', '1000.00');
        $bank = $this->makeAccount('Bank', '0.00', 'Bank');
        $this->postTxn('CustomerReceipt', $cash, '300.00', '2026-01-02');
        $this->postTxn('Expense', $cash, '100.00', '2026-01-03');
        $this->postTxn('Salary', $cash, '50.00', '2026-01-04');
        $this->postTxn('JournalEntry', $cash, '200.00', '2026-01-05', to: $bank); // cash → bank

        $this->assertSame('950.00', $this->book->balanceAt($cash, '2026-12-31'));
        $this->assertSame('200.00', $this->book->balanceAt($bank, '2026-12-31'));
    }

    public function test_only_transactions_up_to_the_date_count_and_sums_are_exact(): void
    {
        $cash = $this->makeAccount('Cash', '100000.00');
        $this->postTxn('Expense', $cash, '30000.00', '2026-01-15');
        $this->postTxn('CustomerReceipt', $cash, '0.10', '2026-02-01');
        $this->postTxn('CustomerReceipt', $cash, '0.20', '2026-02-02');
        $this->postTxn('Expense', $cash, '500.00', '2026-02-03')->update(['voided_at' => now()]);

        $this->assertSame('100000.00', $this->book->balanceAt($cash, '2026-01-14'));
        $this->assertSame('70000.00', $this->book->balanceAt($cash, '2026-01-31'));
        $this->assertSame('70000.30', $this->book->balanceAt($cash, '2026-12-31'));
    }

    public function test_old_ledger_links_open_the_cash_and_bank_book(): void
    {
        $cash = $this->makeAccount();

        $this->get("/ledger/cash?account_id={$cash->id}&from_date=2026-02-01")
            ->assertRedirect(route('reports.cash-book', ['account_id' => $cash->id, 'from' => '2026-02-01']));
    }
}
