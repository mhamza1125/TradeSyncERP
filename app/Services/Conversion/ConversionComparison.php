<?php

namespace App\Services\Conversion;

use App\Models\Account;
use App\Models\CustomerInvoice;
use App\Models\CustomerPayment;
use App\Models\Transaction;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\ControlAccounts;
use App\Services\Accounting\Money;
use App\Services\Finance\LedgerService;
use App\Services\Reports\Report;
use App\Services\Reports\StatementReports;
use Illuminate\Support\Facades\DB;

/** Every cash, bank and customer balance before and after, with each difference explained from the records themselves. */
class ConversionComparison
{
    public function __construct(
        private readonly LedgerService $old, private readonly AccountingSettings $settings,
        private readonly ControlAccounts $controls, private readonly StatementReports $statements,
    ) {}

    public function report(ConversionLog $log): Report
    {
        $today = $this->settings->today();
        $report = new Report('Before and after', "Balances on {$today}", ['account' => ['Account or customer', 'text'], 'currency' => ['Currency', 'text'], 'before' => ['Before', 'money'],
            'after' => ['After', 'money'], 'difference' => ['Difference', 'money'], 'why' => ['Why', 'text'], 'since' => ['Entered in the new books', 'money']]);

        $report->row(['account' => 'Cash and bank'], 'heading');
        foreach (Account::query()->orderBy('id')->get() as $account) {
            $this->compare($report, $account->account_name, $account->currency, $this->old->balanceAt($account, $today), ...$this->account($account, $today, $log));
        }
        $report->row(['account' => 'Customers (unpaid invoices)'], 'heading');
        foreach (CustomerInvoice::query()->with('customer')->get()->groupBy('customer_id')->sortBy(fn ($g) => $g->first()->customer?->customer_name) as $invoices) {
            foreach ($invoices->groupBy(fn ($i) => $i->currency_code ?? 'not known') as $currency => $group) {
                $this->customer($report, $group, $currency, $log);
            }
        }

        $trial = $this->statements->trialBalance($this->settings->today(), $today);
        $report->note($trial->agrees ? 'The trial balance balances.' : 'The trial balance does not balance.', ! $trial->agrees);
        foreach ($this->controls->compare($today) as $c) {
            Money::isZero($c['gap']) ? $report->note("{$c['name']} agrees with its ledger.") : $report->note("{$c['name']} does not agree with its ledger: ".Money::format($c['gap']).'.', true);
        }

        return $report;
    }

    /** @return array{0: string, 1: list<array{0: string, 1: string}>, 2: string} balance after, explained differences, entered since */
    private function account(Account $account, string $today, ConversionLog $log): array
    {
        $lines = fn (bool $converted) => DB::table('journal_lines AS l')->join('journal_entries AS e', 'e.id', '=', 'l.journal_entry_id')
            ->where('l.ledger_account_id', $account->ledger_account_id)->where('e.is_converted', $converted)->where('e.entry_date', '<=', $today);
        $net = 'SUM(l.fc_debit - l.fc_credit)';
        $posted = $lines(true)->join('vouchers AS v', fn ($j) => $j->on('v.id', '=', 'e.source_id')->where('e.source_type', (new Voucher)->getMorphClass()))
            ->groupBy('v.legacy_ref')->selectRaw("v.legacy_ref, {$net} AS n")->pluck('n', 'legacy_ref');

        $why = [];
        $opening = Money::sub($posted["account:{$account->id}"] ?? '0', $account->opening_balance);
        if (! Money::isZero($opening)) {
            $why[] = [$opening, 'opening balance: '.($log->left["account:{$account->id}"] ?? 'not converted')];
        }
        $old = Transaction::query()->notVoided()->where(fn ($q) => $q->where('debit_account_id', $account->id)->orWhere('credit_account_id', $account->id))->orderBy('id')->get();
        foreach ($old as $t) {
            $ref = "transaction:{$t->id}";
            $before = $t->transaction_date->toDateString() <= $today ? LedgerService::effect($t, $account->id) : '0.00';
            $gap = Money::sub($posted[$ref] ?? '0', $before);
            if (! Money::isZero($gap)) {
                $why[] = [$gap, match (true) {
                    ! isset($posted[$ref]) => "transaction {$t->id}: ".($log->left[$ref] ?? 'not converted'),
                    $t->transaction_date->toDateString() > $today => "transaction {$t->id} was dated in the future and is now included",
                    default => "transaction {$t->id}: the old books used ".Money::format($before).", really {$account->currency} ".Money::format($posted[$ref]),
                }];
            }
        }

        return [Money::of($lines(true)->selectRaw("{$net} AS n")->value('n') ?? '0'), $why, Money::of($lines(false)->selectRaw("{$net} AS n")->value('n') ?? '0')];
    }

    private function customer(Report $report, $invoices, string $currency, ConversionLog $log): void
    {
        [$before, $after, $since, $why] = ['0.00', '0.00', '0.00', []];
        foreach ($invoices as $i) {
            $label = $i->invoice_number;
            $converted = $i->old_amount_due !== null;
            if ($i->doc_status !== null && ! $converted && ! str_starts_with($label, 'OLD-OPEN-')) {
                $since = Money::add($since, $i->amount_due); // entered in the new books

                continue;
            }
            $old = str_starts_with($label, 'OLD-OPEN-') ? '0.00' : Money::of($converted ? $i->old_amount_due : $i->amount_due);
            $before = Money::add($before, $old);
            if ($i->doc_status === null || ! in_array($i->doc_status, ['Posted', 'Reversed'], true)) {
                if (! Money::isZero($old)) {
                    $why[] = [Money::neg($old), "{$label}: ".($i->doc_status === null ? $log->left["invoice:{$i->id}"] ?? 'not converted' : strtolower($i->doc_status).', so nothing is owed')];
                }

                continue;
            }
            // Only what the conversion itself settled.
            $settled = DB::table('settlement_allocations AS a')->join('settlements AS s', 's.id', '=', 'a.settlement_id')->join('vouchers AS v', 'v.id', '=', 's.voucher_id')
                ->where(['a.document_type' => $i->getMorphClass(), 'a.document_id' => $i->id])->where('v.legacy_ref', 'like', 'transaction:%')->whereIn('v.doc_status', ['Posted', 'Reversed'])
                ->selectRaw('COALESCE(SUM(a.amount), 0) AS paid, COALESCE(SUM(s.deduction), 0) AS deducted')->first();
            $due = Money::sub($i->total_amount, $settled->paid);
            $after = Money::add($after, $due);
            $since = Money::add($since, Money::sub($i->amount_due, $due));
            if ($old === '0.00' && str_starts_with($label, 'OLD-OPEN-')) {
                $why[] = [$due, 'opening balance the old books never counted'];

                continue;
            }
            $received = Money::sum(CustomerPayment::query()->notVoided()->where(fn ($q) => $q->where('customer_invoice_id', $i->id)
                ->orWhere(fn ($q) => $q->whereNull('customer_invoice_id')->where('invoice_reference', $label)))->pluck('received_fc')->all());
            $should = Money::max(Money::sub($i->total_amount, $received), '0');
            foreach ([
                [Money::sub($should, $old), "{$label}: the old amount due was wrong. Total ".Money::format($i->total_amount).', received '.Money::format($received).', but it showed '.Money::format($old).' due'],
                [Money::neg(Money::of($settled->deducted)), "{$label}: accepted as a deduction"],
                [Money::sub(Money::add($due, $settled->deducted), $should), "{$label}: payments matched differently, recorded as an advance, or not converted"],
            ] as $item) {
                if (! Money::isZero($item[0])) {
                    $why[] = $item;
                }
            }
        }
        $this->compare($report, $invoices->first()->customer?->customer_name ?? 'Unknown customer', $currency, $before, $after, $why, $since);
    }

    private function compare(Report $report, string $name, string $currency, string $before, string $after, array $why, string $since): void
    {
        $difference = Money::sub($after, $before);
        $open = Money::sub($difference, ...array_column($why, 0));
        $text = array_map(fn ($w) => (Money::isNegative($w[0]) ? '−' : '+').Money::format(ltrim($w[0], '-'))." {$w[1]}", $why);
        if (! Money::isZero($open)) {
            $text[] = 'NOT EXPLAINED: '.Money::format($open);
            $report->note("{$name}: a difference of {$currency} ".Money::format($open).' is not explained.', true);
        }
        $report->row(['account' => $name, 'currency' => $currency, 'before' => $before, 'after' => $after, 'difference' => $difference, 'why' => implode('; ', $text), 'since' => $since]);
    }
}
