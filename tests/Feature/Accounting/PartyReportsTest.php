<?php

namespace Tests\Feature\Accounting;

use App\Services\Reports\PartyReports;
use App\Services\Reports\Report;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsAccounting;
use Tests\TestCase;

class PartyReportsTest extends TestCase
{
    use BuildsAccounting, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAccounting();
    }

    public function test_fault_10_the_customer_ledger_shows_invoices_receipts_and_a_running_balance_per_currency(): void
    {
        $c = $this->customer();
        $bank = $this->moneyAccount('HBL', 'Bank');
        $i = $this->invoice($c, '1000');
        $this->invoice($c, '700', 'EUR', '300');
        $this->settle('customer', ['party_id' => $c->id, 'currency' => 'USD', 'account_id' => $bank->id, 'exchange_rate' => '285', 'amount' => '1200', 'allocations' => [$i->id => '1000']]);
        $report = app(PartyReports::class)->ledger('customer', $c->id, '2026-11-01', '2026-11-30');
        $cells = array_map(fn ($r) => [$r['cells']['details'], $r['cells']['balance'] ?? null, $r['cells']['pkr'] ?? null], $report->rows);
        $this->assertSame(['EUR', null, null], $cells[0]);
        $this->assertSame(['Opening balance', '700.00', '210000.00'], $cells[1]);
        $this->assertSame(['Closing balance in EUR', '700.00', '210000.00'], $cells[2]);
        $this->assertSame(['Opening balance', '1000.00', '280000.00'], $cells[4]);
        $this->assertSame(['-200.00', '-57000.00'], array_slice($cells[5], 1)); // 200 USD of advance at 285
        $this->assertSame(['Closing balance in USD', '-200.00', '-57000.00'], $cells[6]);

        $url = ['party_id' => $c->id, 'from' => '2026-07-01', 'to' => '2026-11-30'];
        $this->get(route('reports.customer-ledger', $url))->assertOk()->assertSee($i->invoice_number)->assertSee('-200.00');
        $this->get(route('reports.customer-ledger', $url + ['format' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $csv = $this->get(route('reports.customer-ledger', $url + ['format' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('-57000.00', $csv);
        $this->get(route('reports.customer-ledger'))->assertOk()->assertSee('Choose');
    }

    public function test_ageing_by_due_date_never_adds_currencies_and_agrees_with_the_ledger(): void
    {
        $c = $this->customer();
        $this->invoice($c, '100');                                                                         // due 31 Oct: 20 days late
        $this->invoice($c, '200', extra: ['invoice_date' => '2026-07-10', 'due_date' => '2026-08-01']);    // over 90
        $this->invoice($c, '50', 'EUR', '300', ['invoice_date' => '2026-11-15', 'due_date' => '2026-12-15']);
        $bank = $this->moneyAccount('HBL', 'Bank');
        $this->settle('customer', ['party_id' => $c->id, 'currency' => 'USD', 'account_id' => $bank->id, 'exchange_rate' => '280', 'amount' => '10']); // advance only
        $report = app(PartyReports::class)->ageing('customer', '2026-11-20');
        $rows = array_column($report->rows, 'cells');
        $this->assertSame(['50.00', '50.00', '15000.00'], [$rows[0]['current'], $rows[0]['total'], $rows[0]['pkr']]);
        $this->assertSame(['100.00', '200.00', '300.00', '10.00', '81200.00'], [$rows[2]['d30'], $rows[2]['older'], $rows[2]['total'], $rows[2]['advance'], $rows[2]['pkr']]);
        $last = end($rows);
        $this->assertSame('96200.00', $last['pkr']);
        $this->assertArrayNotHasKey('total', $last);
        $this->assertTrue($report->agrees);
        // As it was on an earlier date: nothing had been received and the euro invoice didn't exist.
        $this->assertCount(3, app(PartyReports::class)->ageing('customer', '2026-10-05')->rows);

        foreach (['receivables-ageing', 'payables-ageing'] as $key) {
            foreach ([[], ['format' => 'pdf'], ['format' => 'csv']] as $format) {
                $this->get(route("reports.{$key}", $format))->assertOk();
            }
        }
        $this->actingAs($this->userWith('customer-invoices.index'))->get(route('reports.receivables-ageing'))->assertForbidden();
    }

    public function test_csv_does_not_let_text_run_as_a_formula(): void
    {
        $report = (new Report('T', 'S', ['a' => ['A', 'text'], 'm' => ['M', 'money']]))->row(['a' => '=1+1', 'm' => '-5.00']);
        $out = fopen('php://memory', 'w+');
        $report->writeCsv($out);
        rewind($out);
        $this->assertStringContainsString("'=1+1,-5.00", stream_get_contents($out));
    }
}
