<?php

namespace App\Services\Payroll;

use App\Exceptions\AccountingException;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\JournalEntry;
use App\Models\PayrollComponent;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\SalaryRunLine;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\DocumentPoster;
use App\Services\Accounting\JournalDraft;
use App\Services\Accounting\Money;
use App\Services\Accounting\PostingService;
use App\Services\Hr\PayrollRules;
use App\Services\Hr\WorkCalendar;
use App\Services\NumberSequenceService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Payroll runs: draft and recalculate, then post (Dr salaries; Cr salaries payable, loans, advances). */
class PayrollService implements DocumentPoster
{
    public function __construct(
        private readonly PayrollCalculator $calculator,
        private readonly LoanService $loans,
        private readonly PayrollRules $rules,
        private readonly PostingService $posting,
        private readonly AccountingSettings $settings,
        private readonly NumberSequenceService $numbers,
    ) {}

    /** @param list<int>|null $employeeIds null = everyone who can still be paid for this month */
    public function create(string $month, string $date, ?array $employeeIds, ?string $note, int $userId): PayrollRun
    {
        return DB::transaction(function () use ($month, $date, $employeeIds, $note, $userId) {
            $run = PayrollRun::create(['number' => $this->numbers->document('PAY', 'payroll', $date), 'month' => $month, 'run_date' => $date, 'note' => $note, 'doc_status' => 'Draft', 'created_by' => $userId]);
            $this->add($run, $employeeIds ?? collect($this->candidates($month))->where('problem', null)->pluck('employee.id')->all());

            return $run->refresh();
        });
    }

    /** @param list<int> $employeeIds */
    public function add(PayrollRun $run, array $employeeIds): void
    {
        $this->change($run, function (PayrollRun $run) use ($employeeIds) {
            foreach (Employee::query()->whereKey($employeeIds)->orderBy('id')->lockForUpdate()->get() as $employee) {
                $this->store($run, $employee, new PayrollLine);
            }
            if ($run->lines()->doesntExist()) {
                throw new AccountingException('There is nobody left to pay for this month.');
            }
        });
    }

    /** Bring a draft up to date with attendance, leave, salaries, rules and loans. Typed values are kept. */
    public function recalculate(PayrollRun $run): void
    {
        $this->change($run, function (PayrollRun $run) {
            foreach ($run->lines()->with('components')->orderBy('employee_id')->get() as $line) {
                $this->store($run, $this->lock($line->employee_id), $line);
            }
        });
    }

    public function remove(PayrollLine $line): void
    {
        $this->change($line->run, fn () => $line->delete());
    }

    /**
     * Type values over the calculated ones, and set the other deductions, of one employee.
     *
     * @param  array<int, array{entered: ?string, reason: ?string}>  $values  by component id; an empty value goes back to the calculated one
     * @param  list<array{label: string, amount: string, reason: ?string}>  $others
     */
    public function adjust(PayrollLine $line, array $values, array $others): void
    {
        $this->change($line->run, function (PayrollRun $run) use ($line, $values, $others) {
            $employee = $this->lock($line->employee_id);
            $line->load('components');
            if (array_diff_key($values, $line->components->keyBy('id')->all()) !== []) {
                throw new AccountingException('This payroll was recalculated or changed while you were editing, so nothing was saved. Check the new figures and enter your changes again.');
            }
            foreach ($line->components as $part) {
                $value = $values[$part->id]['entered'] ?? null;
                if ($part->kind === 'other') {
                    $part->delete();
                } elseif (array_key_exists($part->id, $values)) {
                    if ($value !== null && $part->employee_loan_id && Money::cmp($value, $balance = $this->loans->balance($part->loan)) > 0) {
                        throw new AccountingException('Only PKR '.Money::format($balance)." is left on {$part->loan->number}.");
                    }
                    $part->update(['entered' => $value, 'reason' => $value === null ? null : ($values[$part->id]['reason'] ?? null)]);
                }
            }
            foreach ($others as $i => $other) {
                $line->components()->create(['kind' => 'other', 'sort' => 500 + $i, 'label' => $other['label'], 'calculated' => '0', 'entered' => $other['amount'], 'reason' => $other['reason'] ?? null, 'amount' => '0']);
            }
            $this->store($run, $employee, $line->load('components'));
        });
    }

    /**
     * Everyone employed in the month, with the reason when they can't be added to a payroll.
     *
     * @return list<array{employee: Employee, problem: ?string}>
     */
    public function candidates(string $month): array
    {
        [$from, $to] = WorkCalendar::monthDates($month);
        $taken = PayrollLine::query()->with('run')->whereIn('active_key', Employee::query()->pluck('id')->map(fn ($id) => "{$id}:{$month}"))->get()->keyBy('employee_id');
        $old = SalaryRunLine::query()->whereHas('salaryRun', fn ($q) => $q->where(['month' => $month, 'status' => 'Paid']))->pluck('employee_id')->all();
        // Inactive people without a leaving date are listed, so nobody is left out unnoticed.
        $employees = Employee::query()->with('salaries')->where(fn ($q) => $q->employedBetween($from, $to)->orWhere(fn ($q) => $q->where('status', false)->whereNull('leaving_date')))->orderBy('employee_name')->get();

        return $employees->map(fn (Employee $e) => ['employee' => $e, 'problem' => match (true) {
            in_array($e->id, $old, true) => 'already paid in the old salary sheet',
            isset($taken[$e->id]) => "already in {$taken[$e->id]->run->number}",
            ! $e->status && ! $e->leaving_date => 'inactive, but has no leaving date',
            ! $e->salaries->contains(fn ($s) => $s->effective_from->toDateString() <= min($to, $e->leaving_date?->toDateString() ?? $to)) => 'no salary entered for this month',
            default => null,
        }])->all();
    }

    /** @param PayrollRun $document */
    public function post(Model $document): ?JournalEntry
    {
        // Another payroll or a repayment may have been posted since the approval.
        $this->checkUnchanged($document);
        $lines = $document->lines()->with(['components.loan', 'employee'])->orderBy('employee_id')->get();
        $draft = new JournalDraft($document->run_date->toDateString(), 'PAYROLL', "payroll:{$document->id}:post", "Payroll {$document->monthName()}", $document, $document->number);
        $sum = fn (string ...$kinds) => Money::sum($lines->map(fn ($l) => $l->total(...$kinds))->all());
        $draft->debit($this->settings->account('salaries_expense'), Money::sub($sum('basic'), $sum('absence', 'late')))
            ->debit($this->settings->account('allowances_expense'), $sum('allowance'))
            ->debit($this->settings->account('overtime_expense'), $sum('overtime'))
            ->credit($this->settings->account('payroll_other_deductions'), $sum('other', 'penalty', 'brought_forward'));
        foreach ($lines as $line) {
            $this->lock($line->employee_id);
            $party = ['party_type' => 'employee', 'party_id' => $line->employee_id];
            if (Money::cmp($line->total('brought_forward'), $this->calculator->broughtForward($line->employee_id)) > 0) {
                throw $this->outdated($line);
            }
            foreach ($line->components->whereNotNull('employee_loan_id') as $part) {
                if (Money::cmp($part->amount, $this->loans->balance($part->loan)) > 0) {
                    throw $this->outdated($line);
                }
                $draft->credit($this->settings->account($part->loan->purpose()), $part->amount, $party + ['description' => $part->loan->number]);
            }
            $draft->credit($this->settings->account('salaries_payable'), $line->net, $party);
        }

        return $draft->lines === [] ? null : $this->posting->post($draft);
    }

    /** @param PayrollRun $document */
    public function reverse(Model $document, string $date, string $reason): ?JournalEntry
    {
        if ($document->payments()->whereHas('voucher', fn ($q) => $q->whereIn('doc_status', ['Draft', 'Approved', 'Posted']))->exists()) {
            throw new AccountingException("Salaries of {$document->number} have been paid, or a payment is waiting. Reverse or cancel the payment first.");
        }
        foreach ($document->lines()->with(['employee', 'components'])->orderBy('employee_id')->get() as $line) {
            $this->lock($line->employee_id);
            $left = Money::add(Money::sub($this->calculator->broughtForward($line->employee_id), $line->carried_forward), $line->total('brought_forward'));
            if (Money::isNegative($left)) {
                throw new AccountingException("A later payroll already took the amount carried forward for {$line->employee->employee_name}. Reverse that payroll first.");
            }
        }

        return $document->journalEntry ? $this->posting->reverse($document->journalEntry, $date, $reason) : null;
    }

    /** @param PayrollRun $document */
    public function saved(Model $document): void
    {
        if (in_array($document->doc_status, ['Cancelled', 'Reversed'], true)) {
            $document->lines()->update(['active_key' => null]); // these salaries may be paid by another run
        } elseif ($document->doc_status === 'Approved') {
            $this->checkUnchanged($document);
        }
    }

    /** What is still to be paid per line. @return Collection<int, array{paid: string, waiting: string, left: string}> by line id */
    public function unpaid(PayrollRun $run): Collection
    {
        $sums = DB::table('payroll_payment_lines AS pl')->join('payroll_payments AS p', 'p.id', '=', 'pl.payroll_payment_id')->join('vouchers AS v', 'v.id', '=', 'p.voucher_id')
            ->where('p.payroll_run_id', $run->id)->whereIn('v.doc_status', ['Draft', 'Approved', 'Posted'])->groupBy('pl.payroll_line_id')
            ->selectRaw("pl.payroll_line_id, SUM(CASE WHEN v.doc_status = 'Posted' THEN pl.amount ELSE 0 END) AS paid, SUM(CASE WHEN v.doc_status = 'Posted' THEN 0 ELSE pl.amount END) AS waiting")->get()->keyBy('payroll_line_id');

        return $run->lines()->pluck('net', 'id')->map(function ($net, $id) use ($sums) {
            [$paid, $waiting] = [Money::of($sums[$id]->paid ?? 0), Money::of($sums[$id]->waiting ?? 0)];

            return ['paid' => $paid, 'waiting' => $waiting, 'left' => Money::sub($net, $paid, $waiting)];
        });
    }

    /** What is left on the loans and advances of these lines after this payroll. @return array<int, list<array{label: string, balance: string}>> by line id */
    public function loanBalances(PayrollRun $run, Collection $lines): array
    {
        $loans = EmployeeLoan::query()->whereIn('employee_id', $lines->pluck('employee_id'))->get();
        $balances = $this->loans->balances($loans->modelKeys(), $run->isPosted() ? $run->run_date->toDateString() : null);

        return $lines->mapWithKeys(fn ($line) => [$line->id => $loans->where('employee_id', $line->employee_id)->map(fn ($loan) => [
            'label' => $loan->title().' '.$loan->number,
            'balance' => $run->isPosted() ? ($balances[$loan->id] ?? '0.00') : Money::sub($balances[$loan->id] ?? '0', Money::sum($line->components->where('employee_loan_id', $loan->id)->pluck('amount')->all())),
        ])->filter(fn ($b) => Money::isPositive($b['balance']))->values()->all()])->all();
    }

    /** Nothing may have changed since the draft was calculated: the approver approves what they saw. */
    private function checkUnchanged(PayrollRun $run): void
    {
        $lines = $run->lines()->with('components')->orderBy('employee_id')->get();
        if ($lines->isEmpty()) {
            throw new AccountingException('This payroll has no employees.');
        }
        foreach ($lines as $line) {
            $employee = $this->lock($line->employee_id);
            $now = $this->calculator->calculate($run, $employee, ...$this->typed($line));
            if (is_string($now) || $now['line']['fingerprint'] !== $line->fingerprint) {
                throw $this->outdated($line);
            }
            if ($this->rules->for($employee)['negative_net'] === 'stop' && $line->components->contains(fn ($p) => ! $p->isEarning() && Money::cmp($p->entered ?? $p->calculated, $p->amount) > 0)) {
                throw new AccountingException("The deductions of {$employee->employee_name} are more than the pay, and the payroll rules don't allow that. Reduce them first.");
            }
        }
    }

    private function outdated(PayrollLine $line): AccountingException
    {
        return new AccountingException("Attendance, leave, salary, rules or loans of {$line->employee->employee_name} have changed since this payroll was calculated. Return it to draft if needed, recalculate and check it again.");
    }

    /** Only a draft can change, and its totals follow its lines. */
    private function change(PayrollRun $run, callable $do): void
    {
        DB::transaction(function () use ($run, $do) {
            $fresh = PayrollRun::query()->lockForUpdate()->findOrFail($run->id);
            if (! $fresh->isDraft()) {
                throw new AccountingException("{$fresh->number} is {$fresh->doc_status}, so it can't be changed.");
            }
            $do($fresh);
            $fresh->update(array_map(Money::of(...), (array) $fresh->lines()->toBase()->selectRaw('COALESCE(SUM(earnings), 0) AS earnings, COALESCE(SUM(deductions), 0) AS deductions, COALESCE(SUM(net), 0) AS net')->first())
                + ($fresh->wasRecentlyCreated || $run->wasRecentlyCreated ? [] : ['updated_by' => auth()->id()]));
        }, 3);
    }

    private function store(PayrollRun $run, Employee $employee, PayrollLine $line): void
    {
        $result = $this->calculator->calculate($run, $employee, ...$this->typed($line));
        if (is_string($result)) {
            throw new AccountingException("{$employee->employee_name}: {$result}.".($line->exists ? ' Remove them from this payroll.' : ''));
        }
        try {
            $line->fill($result['line'] + ['payroll_run_id' => $run->id, 'active_key' => "{$employee->id}:{$run->month}"])->save();
        } catch (UniqueConstraintViolationException) {
            throw new AccountingException("{$employee->employee_name} is already in another payroll for {$run->monthName()}.");
        }
        $line->components()->delete();
        PayrollComponent::query()->insert(array_map(fn ($p, $i) => ['payroll_line_id' => $line->id, 'sort' => $i] + $p, $result['parts'], array_keys($result['parts'])));
    }

    /** The values typed by hand on a line. @return array{0: array, 1: array} */
    private function typed(PayrollLine $line): array
    {
        $typed = $line->exists ? $line->components->whereNotNull('entered') : collect();

        return [
            $typed->where('kind', '<>', 'other')->mapWithKeys(fn ($p) => [PayrollCalculator::key($p) => ['entered' => $p->entered, 'reason' => $p->reason]])->all(),
            $typed->where('kind', 'other')->map(fn ($p) => ['label' => $p->label, 'entered' => $p->entered, 'reason' => $p->reason])->values()->all(),
        ];
    }

    private function lock(int $employeeId): Employee
    {
        return Employee::query()->withTrashed()->lockForUpdate()->findOrFail($employeeId);
    }
}
