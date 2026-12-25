<?php

namespace Tests\Feature\Finance;

use App\Models\CustomerInvoice;
use App\Models\Movement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\Support\BuildsInspections;
use Tests\TestCase;

/** Audit F-16: dashboard totals per currency, overdue derived from the due date, new movements counted. */
class DashboardFiguresTest extends TestCase
{
    use BuildsAccounting, BuildsInspections, RefreshDatabase;

    /** The finance figures come from the journals since double-entry, so the test issues real invoices. */
    public function test_finance_figures_come_from_the_journals_and_never_add_currencies(): void
    {
        $this->setUpAccounting();
        $c = $this->customer();
        $first = $this->invoice($c, '100', 'EUR', '300');
        $this->invoice($c, '50', 'EUR', '310');
        $usd = $this->invoice($c, '70');
        $this->draftInvoice($c, '999');                                    // a draft is not in the books
        $this->reverseDocument('customer-invoices', $this->invoice($c, '30'), '2026-11-20', 'Wrong customer');
        $bank = $this->moneyAccount('HBL', 'Bank');
        $this->settle('customer', ['party_id' => $c->id, 'currency' => 'EUR', 'account_id' => $bank->id, 'exchange_rate' => '320', 'amount' => '100', 'settle_date' => '2026-11-10', 'allocations' => [$first->id => '100']]);
        $this->postLines('2026-11-05', [['debit', $this->ledger('5301'), '1500'], ['credit', $this->ledger('3100'), '1500']]);

        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('totalInvoiced', ['EUR' => '150.00', 'USD' => '70.00'])
            ->assertViewHas('totalReceivable', ['EUR' => '50.00', 'USD' => '70.00'])
            ->assertViewHas('paymentsThisMonth', '32000.00')
            ->assertViewHas('expensesThisMonth', '1500.00')
            ->assertSee('EUR 150')->assertSee('USD 70')->assertDontSee('PKR 220');
    }

    public function test_overdue_is_derived_from_the_due_date(): void
    {
        $this->setUpAccounting();
        $c = $this->customer();
        $past = $this->invoice($c, '100', extra: ['due_date' => '2026-11-19']);
        $this->invoice($c, '100', extra: ['due_date' => '2026-11-20']);    // due today: not overdue
        $paid = $this->invoice($c, '100', extra: ['due_date' => '2026-11-15']);
        $bank = $this->moneyAccount('HBL', 'Bank');
        $this->settle('customer', ['party_id' => $c->id, 'currency' => 'USD', 'account_id' => $bank->id, 'exchange_rate' => '280', 'amount' => '100', 'allocations' => [$paid->id => '100']]);
        $this->reverseDocument('customer-invoices', $this->invoice($c, '100', extra: ['due_date' => '2026-11-15']), '2026-11-20', 'Wrong');
        $this->draftInvoice($c, '100', extra: ['due_date' => '2026-11-15']); // not issued: not overdue

        $this->assertSame([$past->id], CustomerInvoice::overdue()->pluck('id')->all());
        $this->get(route('dashboard'))->assertViewHas('overdueInvoices', 1);
    }

    public function test_overdue_movements_include_the_new_movement_system(): void
    {
        $this->actingAs($this->userWithRole('Admin'));
        Movement::create(['status' => 'Issued', 'issue_date' => now()->subDays(10)->toDateString(), 'expected_return_date' => now()->subDay()->toDateString()]);
        Movement::create(['status' => 'Issued', 'issue_date' => now()->subDays(10)->toDateString(), 'expected_return_date' => now()->addDay()->toDateString()]);
        Movement::create(['status' => 'Returned', 'issue_date' => now()->subDays(10)->toDateString(), 'expected_return_date' => now()->subDay()->toDateString(), 'actual_return_date' => now()->toDateString()]);

        $this->get(route('dashboard'))->assertViewHas('overdueMovements', 1);
    }
}
