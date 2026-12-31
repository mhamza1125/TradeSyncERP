<?php

namespace App\Services\Reports;

use App\Models\Account;
use App\Models\LedgerAccount;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\BalanceService;
use App\Services\Accounting\Money;
use App\Services\Accounting\PartyNames;
use App\Services\Accounting\PostingPreview;
use App\Services\Accounting\SalaryPrivacy;
use App\Support\DocumentLinks;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;

/** General ledger, journal listing, day book, and cash and bank book. */
class LedgerReports
{
    public function __construct(
        private readonly BalanceService $balances,
        private readonly AccountingSettings $settings,
        private readonly PartyNames $names,
        private readonly SalaryPrivacy $privacy,
        private readonly PostingPreview $preview,
    ) {}

    public function generalLedger(LedgerAccount $account, string $from, string $to): Report
    {
        $report = new Report("General ledger: {$account->label}", Period::text($from, $to), [
            'date' => ['Date', 'date'], 'document' => ['Document', 'text'], 'details' => ['Details', 'text'],
            'debit' => ['Debit', 'money'], 'credit' => ['Credit', 'money'], 'balance' => ['Balance (PKR)', 'money'],
        ]);
        $balance = $this->balances->balance($account, $this->before($from));
        $report->row(['date' => $from, 'details' => 'Opening balance', 'balance' => $balance]);
        [$debits, $credits] = ['0.00', '0.00'];
        $lines = $this->rows($this->balances->lines($account, $to)->where('je.entry_date', '>=', $from));
        $names = $this->partyNames($lines, $account->party_type === 'employee');
        foreach ($lines as $l) {
            $balance = Money::add($balance, Money::sub($l->debit, $l->credit));
            [$debits, $credits] = [Money::add($debits, $l->debit), Money::add($credits, $l->credit)];
            $report->row(['date' => $l->entry_date, 'document' => $this->document($l), 'details' => $this->details($l, $names), 'debit' => $this->blank($l->debit), 'credit' => $this->blank($l->credit), 'balance' => $balance],
                url: DocumentLinks::url($l->source_type, $l->source_id) ?? $this->journalUrl($l));
        }

        return $report->row(['date' => $to, 'details' => 'Closing balance', 'debit' => $debits, 'credit' => $credits, 'balance' => $balance], 'total');
    }

    /** Every journal with its lines. */
    public function journals(string $from, string $to): Report
    {
        $report = new Report('Journal listing', Period::text($from, $to), [
            'date' => ['Date', 'date'], 'document' => ['Journal', 'text'], 'details' => ['Account and details', 'text'], 'debit' => ['Debit', 'money'], 'credit' => ['Credit', 'money'],
        ]);
        $lines = $this->rows($this->balances->lines(null, $to)->where('je.entry_date', '>=', $from));
        $names = $this->partyNames($lines);
        [$debits, $credits] = ['0.00', '0.00'];
        foreach ($lines->groupBy('entry_id') as $entry) {
            $e = $entry->first();
            $report->row(['date' => $e->entry_date, 'document' => $e->number, 'details' => trim("{$e->reference} {$e->narration}")], 'heading', $this->journalUrl($e));
            foreach ($entry as $l) {
                $report->row(['details' => trim("{$l->account} ".($names["{$l->party_type}:{$l->party_id}"] ?? '')), 'debit' => $this->blank($l->debit), 'credit' => $this->blank($l->credit)]);
                [$debits, $credits] = [Money::add($debits, $l->debit), Money::add($credits, $l->credit)];
            }
        }

        return $report->row(['details' => 'Total', 'debit' => $debits, 'credit' => $credits], 'total');
    }

    /** What happened on a day (or a few): each document once, then what every cash and bank account opened and closed with. */
    public function dayBook(string $from, string $to): Report
    {
        $report = new Report('Day book', Period::text($from, $to), [
            'date' => ['Date', 'date'], 'document' => ['Document', 'text'], 'details' => ['Details', 'text'],
            'in' => ['Money in (PKR)', 'money'], 'out' => ['Money out (PKR)', 'money'], 'other' => ['Without cash or bank', 'money'],
        ]);
        $cash = Account::query()->whereNotNull('ledger_account_id')->orderBy('account_type')->orderBy('account_name')->get();
        $entries = $this->balances->lines(null, $to)->where('je.entry_date', '>=', $from)
            ->leftJoin('accounts AS c', 'c.ledger_account_id', '=', 'jl.ledger_account_id')
            ->groupBy('je.id', 'je.entry_date', 'je.number', 'je.reference', 'je.narration', 'je.source_type', 'je.source_id')->orderBy('je.entry_date')->orderBy('je.id')
            ->selectRaw('je.id AS entry_id, je.entry_date, je.number, je.reference, je.narration, je.source_type, je.source_id, SUM(jl.debit) AS total, COUNT(c.id) AS cash_lines,
                SUM(CASE WHEN c.id IS NULL THEN 0 ELSE jl.debit END) AS cash_in, SUM(CASE WHEN c.id IS NULL THEN 0 ELSE jl.credit END) AS cash_out')->get();
        $totals = ['in' => '0.00', 'out' => '0.00', 'other' => '0.00'];
        foreach ($this->privacy->hide($entries) as $e) {
            $row = ['in' => Money::of($e->cash_in), 'out' => Money::of($e->cash_out), 'other' => $e->cash_lines ? '0.00' : Money::of($e->total)];
            $report->row(['date' => $e->entry_date, 'document' => $this->document($e), 'details' => $e->narration] + array_map($this->blank(...), $row),
                url: DocumentLinks::url($e->source_type, $e->source_id) ?? $this->journalUrl($e));
            foreach ($row as $k => $v) {
                $totals[$k] = Money::add($totals[$k], $v);
            }
        }
        $report->row(['details' => 'Total'] + $totals, 'total');
        foreach ($cash as $account) {
            $open = $this->balances->cash($account, $this->before($from));
            $close = $this->balances->cash($account, $to);
            if (! Money::isZero($open) || ! Money::isZero($close)) {
                $report->note("{$account->account_name}: opened with {$account->currency} ".Money::format($open).' and closed with '.Money::format($close).'.');
            }
        }

        return $report;
    }

    /** One cash or bank account, in its own currency. */
    public function cashBook(Account $account, string $from, string $to): Report
    {
        $foreign = $account->currency !== $this->settings->baseCurrency();
        $report = new Report(($account->account_type === 'Cash' ? 'Cash book: ' : 'Bank book: ').$account->account_name, Period::text($from, $to), [
            'date' => ['Date', 'date'], 'document' => ['Document', 'text'], 'details' => ['Details', 'text'],
            'in' => ["Received ({$account->currency})", 'money'], 'out' => ['Paid', 'money'], 'balance' => ['Balance', 'money'],
        ] + ($foreign ? ['pkr' => ['Balance in PKR', 'money']] : []));
        $ledger = (int) $account->ledger_account_id;
        $balance = $this->balances->cash($account, $this->before($from));
        $pkr = $this->balances->balance($ledger, $this->before($from));
        $report->row(['date' => $from, 'details' => 'Opening balance', 'balance' => $balance, 'pkr' => $pkr]);
        [$in, $out] = ['0.00', '0.00'];
        foreach ($this->rows($this->balances->lines($ledger, $to)->where('je.entry_date', '>=', $from)) as $l) {
            [$balance, $pkr] = [Money::add($balance, Money::sub($l->fc_debit, $l->fc_credit)), Money::add($pkr, Money::sub($l->debit, $l->credit))];
            [$in, $out] = [Money::add($in, $l->fc_debit), Money::add($out, $l->fc_credit)];
            $report->row(['date' => $l->entry_date, 'document' => $this->document($l), 'details' => $l->narration, 'in' => $this->blank($l->fc_debit), 'out' => $this->blank($l->fc_credit), 'balance' => $balance, 'pkr' => $pkr],
                url: DocumentLinks::url($l->source_type, $l->source_id) ?? $this->journalUrl($l));
        }

        return $report->row(['date' => $to, 'details' => 'Closing balance', 'in' => $in, 'out' => $out, 'balance' => $balance, 'pkr' => $pkr], 'total');
    }

    private function rows(Builder $lines): Collection
    {
        return $this->privacy->hide($lines->join('ledger_accounts AS a', 'a.id', '=', 'jl.ledger_account_id')->orderBy('je.entry_date')->orderBy('je.id')->orderBy('jl.line_no')
            ->selectRaw("je.id AS entry_id, je.entry_date, je.number, je.reference, je.narration, je.source_type, je.source_id, CONCAT(a.code, ' ', a.name) AS account, a.party_type AS control,
                jl.debit, jl.credit, jl.fc_debit, jl.fc_credit, jl.party_type, jl.party_id, jl.description")->get());
    }

    /** Employees are hidden from users without salary-figures.view wherever an employee account is involved. */
    private function partyNames(Collection $lines, bool $payroll = false): array
    {
        $payroll = $payroll || $lines->contains(fn ($l) => $l->control === 'employee');
        $names = [];
        foreach ($lines->whereNotNull('party_type')->groupBy('party_type') as $type => $rows) {
            foreach ($this->names->names($type, $rows->pluck('party_id')->unique()->all(), $payroll) as $id => $name) {
                $names["{$type}:{$id}"] = $name;
            }
        }

        return $names;
    }

    private function document(object $line): string
    {
        return ($this->preview->isDraft($line->entry_id) ? 'DRAFT ' : '').($line->reference ?: $line->number);
    }

    private function details(object $line, array $names): string
    {
        return implode(' · ', array_unique(array_filter([$names["{$line->party_type}:{$line->party_id}"] ?? null, $line->description, $line->narration])));
    }

    private function journalUrl(object $line): ?string
    {
        return auth()->user()?->can('journals.index') ? route('journals.show', $line->entry_id) : null;
    }

    private function blank(string $amount): ?string
    {
        return Money::isZero($amount) ? null : $amount;
    }

    private function before(string $date): string
    {
        return date('Y-m-d', strtotime("{$date} -1 day"));
    }
}
