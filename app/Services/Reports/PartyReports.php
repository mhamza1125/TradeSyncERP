<?php

namespace App\Services\Reports;

use App\Models\CustomerInvoice;
use App\Models\SupplierBill;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\DocumentBalances;
use App\Services\Accounting\Money;
use App\Services\Accounting\PartyNames;
use App\Support\DocumentLinks;

/** Customer and supplier ledgers and ageing. Different currencies are never added together: only their PKR book value is. */
class PartyReports
{
    /** Account keys per side, and the sign that makes "owed" positive. */
    private const SIDES = [
        'customer' => ['receivables', 'customer_advances', CustomerInvoice::class, 'Customer'],
        'supplier' => ['payables', 'supplier_advances', SupplierBill::class, 'Supplier'],
    ];

    public function __construct(
        private readonly BalanceService $balances,
        private readonly DocumentBalances $documents,
        private readonly AccountingSettings $settings,
        private readonly PartyNames $names,
    ) {}

    public function ledger(string $side, int $partyId, string $from, string $to): Report
    {
        [$control, $advances, , $label] = self::SIDES[$side];
        $name = $this->names->names($side, [$partyId])[$partyId] ?? '—';
        $report = new Report("{$label} ledger: {$name}", Period::text($from, $to), [
            'date' => ['Date', 'date'], 'document' => ['Document', 'text'], 'details' => ['Details', 'text'],
            'debit' => ['Debit', 'money'], 'credit' => ['Credit', 'money'],
            'balance' => [$side === 'customer' ? 'Balance they owe' : 'Balance we owe', 'money'], 'pkr' => ['Balance in PKR', 'money'],
        ]);
        $accounts = [$this->settings->account($control)->id, $this->settings->account($advances)->id];
        $lines = fn () => $this->balances->lines(null, $to)->whereIn('jl.ledger_account_id', $accounts)->where('jl.party_type', $side)->where('jl.party_id', $partyId);
        $sign = $side === 'customer' ? fn ($v) => Money::of($v) : fn ($v) => Money::neg(Money::of($v));

        $currencies = $lines()->distinct()->orderBy('jl.currency')->pluck('jl.currency');
        $rows = $lines()->where('je.entry_date', '>=', $from)
            ->groupBy('jl.currency', 'je.id', 'je.entry_date', 'je.number', 'je.reference', 'je.narration', 'je.source_type', 'je.source_id')
            ->orderBy('je.entry_date')->orderBy('je.id')
            ->selectRaw('jl.currency, je.id, je.entry_date, je.number, je.reference, je.narration, je.source_type, je.source_id,
                SUM(jl.fc_debit) AS fc_debit, SUM(jl.fc_credit) AS fc_credit, SUM(jl.debit - jl.credit) AS pkr')->get()->groupBy('currency');
        foreach ($currencies as $currency) {
            $open = $lines()->where('je.entry_date', '<', $from)->where('jl.currency', $currency)
                ->selectRaw('COALESCE(SUM(jl.fc_debit - jl.fc_credit), 0) AS fc, COALESCE(SUM(jl.debit - jl.credit), 0) AS pkr')->first();
            [$balance, $pkr] = [$sign($open->fc), $sign($open->pkr)];
            [$debits, $credits] = ['0.00', '0.00'];
            $report->row(['details' => $currency], 'heading');
            $report->row(['date' => $from, 'details' => 'Opening balance', 'balance' => $balance, 'pkr' => $pkr]);
            foreach ($rows[$currency] ?? [] as $r) {
                // Receivable and advance in one entry (an advance being used) show as one movement each way.
                [$balance, $pkr] = [Money::add($balance, $sign(Money::sub($r->fc_debit, $r->fc_credit))), Money::add($pkr, $sign($r->pkr))];
                [$debits, $credits] = [Money::add($debits, $r->fc_debit), Money::add($credits, $r->fc_credit)];
                $report->row(['date' => $r->entry_date, 'document' => $r->reference ?: $r->number, 'details' => $r->narration, 'debit' => Money::isZero($r->fc_debit) ? null : $r->fc_debit, 'credit' => Money::isZero($r->fc_credit) ? null : $r->fc_credit, 'balance' => $balance, 'pkr' => $pkr],
                    url: DocumentLinks::url($r->source_type, $r->source_id));
            }
            $report->row(['date' => $to, 'details' => "Closing balance in {$currency}", 'debit' => $debits, 'credit' => $credits, 'balance' => $balance, 'pkr' => $pkr], 'total');
        }

        return $report;
    }

    public function ageing(string $side, string $on): Report
    {
        [$control, $advances, $class, $label] = self::SIDES[$side];
        $buckets = ['current' => 'Not due', 'd30' => '1–30 days', 'd60' => '31–60', 'd90' => '61–90', 'older' => 'Over 90'];
        $report = new Report($side === 'customer' ? 'Receivables ageing' : 'Payables ageing', 'As on '.date('d M Y', strtotime($on)).', by due date',
            ['party' => [$label, 'text'], 'currency' => ['Currency', 'text']] + array_map(fn ($l) => [$l, 'money'], $buckets)
            + ['total' => ['Total owed', 'money'], 'advance' => ['Unused advance', 'money'], 'pkr' => ['PKR value, net', 'money']]);

        $groups = [];
        $blank = array_fill_keys([...array_keys($buckets), 'total', 'advance', 'pkr'], '0.00');
        $owedPkr = '0.00';
        foreach ($this->documents->open($class, $on) as $d) {
            $days = (int) floor((strtotime($on) - strtotime($d->due_date ?? $d->date)) / 86400);
            $bucket = match (true) {
                $days <= 0 => 'current', $days <= 30 => 'd30', $days <= 60 => 'd60', $days <= 90 => 'd90', default => 'older'
            };
            $g = &$groups[$d->currency][$d->party_id];
            $g ??= $blank;
            foreach ([$bucket => $d->due, 'total' => $d->due, 'pkr' => $d->base] as $key => $value) {
                $g[$key] = Money::add($g[$key], $value);
            }
            unset($g);
            $owedPkr = Money::add($owedPkr, $d->base);
        }
        $advanceAccount = $this->settings->account($advances);
        $sign = $side === 'customer' ? 'jl.fc_credit - jl.fc_debit' : 'jl.fc_debit - jl.fc_credit';
        $signPkr = str_replace('fc_', '', $sign);
        foreach ($this->balances->lines($advanceAccount, $on)->groupBy('jl.party_id', 'jl.currency')
            ->selectRaw("jl.party_id, jl.currency, SUM({$sign}) AS fc, SUM({$signPkr}) AS pkr")->get() as $a) {
            if (Money::isZero($a->fc) && Money::isZero($a->pkr)) {
                continue;
            }
            $g = &$groups[$a->currency][$a->party_id];
            $g ??= $blank;
            [$g['advance'], $g['pkr']] = [Money::add($g['advance'], $a->fc), Money::sub($g['pkr'], $a->pkr)];
            unset($g);
        }

        ksort($groups);
        $ids = array_unique(array_merge([], ...array_map(array_keys(...), array_values($groups))));
        $names = $this->names->names($side, $ids);
        $pkr = '0.00';
        foreach ($groups as $currency => $parties) {
            $total = $blank;
            uksort($parties, fn ($a, $b) => strcasecmp($names[$a] ?? '', $names[$b] ?? ''));
            foreach ($parties as $id => $g) {
                $report->row(['party' => $names[$id] ?? '—', 'currency' => $currency] + $g, url: route("reports.{$side}-ledger", ['party_id' => $id, 'to' => $on]));
                foreach ($g as $key => $value) {
                    $total[$key] = Money::add($total[$key], $value);
                }
            }
            $report->row(['party' => "Total {$currency}", 'currency' => $currency] + $total, 'total');
            $pkr = Money::add($pkr, $total['pkr']);
        }
        $report->row(['party' => 'Total in PKR', 'pkr' => $pkr], 'total');

        // The list of open documents must agree with the control account in the general ledger.
        $book = $this->balances->balance($this->settings->account($control), $on);
        $book = $side === 'customer' ? $book : Money::neg($book);
        $gap = Money::sub($owedPkr, $book);
        $report->note(Money::isZero($gap)
            ? 'Open documents agree with the general ledger: PKR '.Money::format($book).'.'
            : 'Open documents are PKR '.Money::format($owedPkr).' but the general ledger shows '.Money::format($book).': a difference of '.Money::format($gap).'.', ! Money::isZero($gap));

        return $report;
    }
}
