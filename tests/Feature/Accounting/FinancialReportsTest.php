<?php

namespace Tests\Feature\Accounting;

use App\Exceptions\AccountingException;
use App\Models\CashCount;
use App\Models\Employee;
use App\Models\FiscalPeriod;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Services\Accounting\FiscalCalendarService;
use App\Services\Reports\LedgerReports;
use App\Services\Reports\Report;
use App\Services\Reports\StatementReports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Support\BuildsAccounting;
use Tests\TestCase;

/** Stage 4: reports, month close and year close. */
class FinancialReportsTest extends TestCase
{
    use BuildsAccounting, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
    }

    private function row(Report $report, string $label, string $column = 'account'): array
    {
        foreach ($report->rows as $row) {
            if (str_contains((string) ($row['cells'][$column] ?? ''), $label)) {
                return $row['cells'];
            }
        }
        $this->fail("No row {$label}");
    }

    /** Capital 1,000 in October; income 700 and rent 250 in November. */
    private function books(): array
    {
        $cash = $this->moneyAccount('Main Cash');
        $capital = $this->ledger('3100');
        $this->postLines('2026-10-05', [['debit', $cash->ledgerAccount, '1000'], ['credit', $capital, '1000']]);
        $this->postLines('2026-11-02', [['debit', $cash->ledgerAccount, '700'], ['credit', $this->ledger('4100'), '700']]);
        $rent = $this->postLines('2026-11-03', [['debit', $this->ledger('5301'), '250'], ['credit', $cash->ledgerAccount, '250']]);

        return [$cash, $rent];
    }

    public function test_trial_balance_opening_movement_closing_and_levels_agree(): void
    {
        $this->books();
        $report = app(StatementReports::class)->trialBalance('2026-11-01', '2026-11-30');
        $this->assertTrue($report->agrees);
        $cash = $this->row($report, 'Main Cash');
        $this->assertSame(['1000.00', '0.00', '700.00', '250.00', '1450.00', '0.00'], array_slice(array_values($cash), 1));
        $this->assertSame(['1000.00', '1000.00', '950.00', '950.00', '1700.00', '1700.00'], array_slice(array_values($this->row($report, 'Total')), 1));
        $this->assertSame('1450.00', $this->row($report, '1000 ')['closing_debit'], 'a group shows the sum of its accounts');

        $top = app(StatementReports::class)->trialBalance('2026-11-01', '2026-11-30', 1);
        $this->assertSame([0], array_values(array_unique(array_column($top->rows, 'level'))));
        $this->assertSame($this->row($report, 'Total'), $this->row($top, 'Total'));
    }

    public function test_profit_and_loss_balance_sheet_and_expenses(): void
    {
        $this->books();
        $reports = app(StatementReports::class);
        $pl = $reports->profitLoss('2026-11-01', '2026-11-30');
        $this->assertSame(['700.00', '250.00', '450.00'], [$this->row($pl, 'Total income')['amount'], $this->row($pl, 'Total expenses')['amount'], $this->row($pl, 'Net profit')['amount']]);
        $bs = $reports->balanceSheet('2026-11-20');
        $this->assertTrue($bs->agrees);
        $this->assertSame(['1450.00', '450.00', '1450.00'], [$this->row($bs, 'Total assets')['amount'], $this->row($bs, 'Profit for the year')['amount'], $this->row($bs, 'Total liabilities and equity')['amount']]);
        $ex = $reports->expenses('2026-10-01', '2026-11-30');
        $this->assertSame(['0.00', '250.00', '250.00'], array_slice(array_values($this->row($ex, 'Rent')), 1));
        $this->assertSame('250.00', $this->row($ex, 'Total expenses')['total']);
    }

    public function test_ledger_cash_book_day_book_and_journals(): void
    {
        [$cash, $rent] = $this->books();
        $reports = app(LedgerReports::class);
        foreach ([$reports->generalLedger($cash->ledgerAccount, '2026-11-01', '2026-11-30'), $reports->cashBook($cash, '2026-11-01', '2026-11-30')] as $report) {
            $this->assertSame(['1000.00', '1700.00', '1450.00', '1450.00'], array_column(array_column($report->rows, 'cells'), 'balance'));
        }
        $day = $reports->dayBook('2026-11-03', '2026-11-03');
        $this->assertSame('250.00', $this->row($day, 'Total', 'details')['out']);
        $this->assertStringContainsString('opened with PKR 1,700.00 and closed with 1,450.00', implode(' ', array_column($day->notes, 'text') ?: $day->notes));
        $list = $reports->journals('2026-11-01', '2026-11-30');
        $this->assertSame(['950.00', '950.00'], [$this->row($list, 'Total', 'details')['debit'], $this->row($list, 'Total', 'details')['credit']]);
        $this->row($list, $rent->number, 'document');

        // A foreign account is shown in its own currency next to its PKR value.
        $usd = $this->moneyAccount('USD Bank', 'Bank', '100', 'USD', '280');
        $last = array_slice($reports->cashBook($usd, '2026-07-01', '2026-11-20')->rows, -1)[0]['cells'];
        $this->assertSame(['100.00', '28000.00'], [$last['balance'], $last['pkr']]);
    }

    public function test_every_report_opens_exports_and_needs_permission(): void
    {
        [$cash] = $this->books();
        $filters = ['general-ledger' => ['ledger_account_id' => $cash->ledger_account_id], 'cash-book' => ['account_id' => $cash->id]];
        foreach (['trial-balance', 'profit-loss', 'balance-sheet', 'expenses', 'general-ledger', 'cash-book', 'day-book', 'journals'] as $key) {
            $url = ($filters[$key] ?? []) + ['from' => '2026-07-01', 'to' => '2026-11-20'];
            $this->get(route("reports.{$key}", $url))->assertOk()->assertSee(in_array($key, ['expenses', 'profit-loss']) ? '250.00' : '1,');
            $this->assertNotSame('', $this->get(route("reports.{$key}", $url + ['format' => 'csv']))->assertOk()->streamedContent());
            $this->get(route("reports.{$key}", $url + ['format' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->get(route("reports.{$key}", ['from' => '2026-11-20', 'to' => '2026-11-01'] + $url))->assertSessionHasErrors();
        }
        $this->get('/ledger/bank?account_id=3')->assertRedirect(route('reports.cash-book', ['account_id' => 3]));
        $this->get('/ledger/customers/7')->assertRedirect(route('reports.customer-ledger', ['party_id' => 7]));
        $this->actingAs($this->userWith('journals.index'));
        $this->get(route('reports.trial-balance'))->assertForbidden();
    }

    public function test_salary_accounts_in_reports_need_the_salary_permission(): void
    {
        $employee = Employee::create(['employee_name' => 'Zubaida Khan', 'department' => 'QC', 'designation' => 'Inspector', 'phone' => '000', 'joining_date' => '2026-01-01', 'status' => true]);
        $this->postLines('2026-11-02', [['debit', $this->ledger('employee_loans'), '900', ['party_type' => 'employee', 'party_id' => $employee->id]], ['credit', $this->ledger('3100'), '900']]);
        $url = ['ledger_account_id' => $this->ledger('employee_loans')->id];
        $this->get(route('reports.general-ledger', $url))->assertOk()->assertSee('Zubaida Khan');
        $this->get(route('reports.journals'))->assertOk()->assertSee('Zubaida Khan');

        $this->actingAs($this->userWith('finance-reports.index'));
        $this->get(route('reports.general-ledger', $url))->assertForbidden();
        $this->get(route('reports.journals'))->assertOk()->assertDontSee('Zubaida Khan');
    }

    public function test_month_close_checks_drafts_cash_count_and_the_date(): void
    {
        [$cash] = $this->books();
        $october = FiscalPeriod::query()->where('name', 'Oct 2026')->firstOrFail();
        $november = FiscalPeriod::query()->where('name', 'Nov 2026')->firstOrFail();
        $this->get(route('fiscal-periods.checklist', $october))->assertOk()->assertSee('Main Cash')->assertSee('1,000.00');
        $this->post(route('fiscal-periods.lock', $november), ['counts' => [$cash->id => '1450']])->assertSessionHas('error');

        $draft = $this->draftInvoice($this->customer(), '100', extra: ['invoice_date' => '2026-10-20', 'due_date' => '2026-11-20']);
        $this->post(route('fiscal-periods.lock', $october), ['counts' => [$cash->id => '1000']])->assertSessionHas('error');
        $this->post(route('documents.action', ['customer-invoices', $draft->id, 'cancel']), ['reason' => 'Not needed']);

        $this->post(route('fiscal-periods.lock', $october))->assertSessionHas('error');
        $this->post(route('fiscal-periods.lock', $october), ['counts' => [$cash->id => '990']])->assertSessionHas('error');
        $this->post(route('fiscal-periods.lock', $october), ['counts' => [$cash->id => '-1']])->assertSessionHasErrors('counts.*');
        $this->assertSame('Open', $october->fresh()->status);
        $this->post(route('fiscal-periods.lock', $october), ['counts' => [$cash->id => '990'], 'notes' => [$cash->id => 'Found the next day']])->assertSessionHas('success');
        $this->assertSame(['1000.00', '990.00'], [CashCount::sole()->book_balance, CashCount::sole()->counted]);

        // Fault 3: nothing can change the closing balance of a locked month.
        $this->expectException(AccountingException::class);
        $this->postLines('2026-10-31', [['debit', $this->ledger('5301'), '1'], ['credit', $this->ledger('3100'), '1']]);
    }

    public function test_year_close_moves_profit_keeps_reports_and_can_be_reopened(): void
    {
        [$cash] = $this->books();
        $year = FiscalYear::query()->where('name', '2026-27')->firstOrFail();
        $this->post(route('fiscal-years.close', $year))->assertSessionHas('error');
        Carbon::setTestNow('2027-07-10 09:00:00');
        app(FiscalCalendarService::class)->ensureYearFor('2027-07-10');
        foreach ($year->periods as $period) {
            $this->post(route('fiscal-periods.lock', $period), ['counts' => [$cash->id => app(LedgerReports::class)->cashBook($cash, '2026-07-01', $period->end_date->toDateString())->rows[array_key_last(app(LedgerReports::class)->cashBook($cash, '2026-07-01', $period->end_date->toDateString())->rows)]['cells']['balance']]])->assertSessionHas('success');
        }
        $reports = fn () => app(StatementReports::class);
        $before = $reports()->profitLoss('2026-07-01', '2027-06-30');
        $this->assertSame('450.00', $this->row($reports()->balanceSheet('2027-07-10'), 'Profit of earlier years')['amount']);

        $this->actingAs($this->userWith('fiscal-periods.index', 'fiscal-periods.lock'))->post(route('fiscal-years.close', $year))->assertForbidden();
        $this->actingAs($this->admin)->post(route('fiscal-years.close', $year))->assertSessionHas('success');
        $this->post(route('fiscal-years.close', $year))->assertSessionHas('error');
        $this->assertSame('-450.00', $this->balanceOf($this->ledger('retained_earnings')));
        $this->assertSame('0.00', $this->balanceOf($this->ledger('4100')));
        $this->assertEquals($before->rows, $reports()->profitLoss('2026-07-01', '2027-06-30')->rows, 'the closed year still shows its income and expenses');
        $sheet = $reports()->balanceSheet('2027-07-10');
        $this->assertTrue($sheet->agrees);
        $this->assertSame(['450.00', '0.00'], [$this->row($sheet, 'Retained earnings')['amount'], $this->row($sheet, 'Profit for the year')['amount']]);
        $this->assertTrue($reports()->balanceSheet('2027-06-30')->agrees);
        $this->post(route('fiscal-periods.reopen', $year->periods->last()), ['reason' => 'late bill'])->assertSessionHas('error');

        $this->post(route('fiscal-years.reopen', $year), [])->assertSessionHasErrors('reason');
        $this->post(route('fiscal-years.reopen', $year), ['reason' => 'Late bill'])->assertSessionHas('success');
        $this->assertSame('0.00', $this->balanceOf($this->ledger('retained_earnings')));
        $this->assertEquals($before->rows, $reports()->profitLoss('2026-07-01', '2027-06-30')->rows);
        $this->postLines('2027-06-30', [['debit', $this->ledger('5301'), '50'], ['credit', $this->ledger('3100'), '50']]);
        $this->post(route('fiscal-periods.lock', $year->periods->last()), ['counts' => [$cash->id => '1450']])->assertSessionHas('success');
        $this->post(route('fiscal-years.close', $year))->assertSessionHas('success');
        $this->assertSame('-400.00', $this->balanceOf($this->ledger('retained_earnings')));
        $this->assertSame(3, JournalEntry::query()->where('type', JournalEntry::CLOSING)->count());
        $this->assertBooksBalance();
    }
}
