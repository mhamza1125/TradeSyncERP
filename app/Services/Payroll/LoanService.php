<?php

namespace App\Services\Payroll;

use App\Exceptions\AccountingException;
use App\Models\Account;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LoanInstallment;
use App\Models\LoanRepayment;
use App\Models\User;
use App\Models\Voucher;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\Money;
use App\Services\Accounting\VoucherService;
use App\Services\Accounting\VoucherSource;
use App\Services\NumberSequenceService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Employee loans and salary advances: paid out and paid back by voucher, recovered by payroll.
 * The balance is always calculated from posted vouchers and payrolls, never typed.
 */
class LoanService implements VoucherSource
{
    public function __construct(
        private readonly VoucherService $vouchers,
        private readonly AccountingSettings $settings,
        private readonly NumberSequenceService $numbers,
        private readonly PayrollLock $lock,
    ) {}

    /** @param array<string, mixed> $data validated by StoreEmployeeLoanRequest */
    public function create(array $data, User $by): EmployeeLoan
    {
        return DB::transaction(function () use ($data, $by) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
            if (! $employee->employedOn($data['loan_date'])) {
                throw new AccountingException("{$employee->employee_name} is not employed on this date.");
            }
            $opening = (bool) ($data['is_opening'] ?? false);
            $loan = EmployeeLoan::create([
                'number' => $this->numbers->document($data['kind'] === 'loan' ? 'LOAN' : 'ADV', "employee-{$data['kind']}", $data['loan_date']),
                'installment' => Money::min(Money::of($data['installment']), Money::of($data['amount'])), 'is_opening' => $opening, 'created_by' => $by->id,
                'account_id' => $opening ? null : $data['account_id'],
            ] + $data);
            $this->schedule($loan);

            $party = ['employee', $employee->id];
            $account = $opening ? null : Account::query()->findOrFail($data['account_id']);
            $lines = [VoucherService::line($this->settings->account($loan->purpose()), 'debit', $loan->amount, ...$party, description: $loan->number)];
            if ($opening) {
                $lines[] = VoucherService::line($this->settings->account('opening_balance_equity'), 'credit', $loan->amount);
            }
            $voucher = $this->vouchers->generate($loan->kind === 'loan' ? 'loan' : 'salary_advance', $loan, $account, true, $data['loan_date'], $loan->amount, '1', $lines, [
                'paid_to' => $employee->employee_name, 'cheque_no' => $data['cheque_no'] ?? null, 'cheque_date' => $data['cheque_date'] ?? null,
                'narration' => $loan->title()." {$loan->number}".($opening ? ', opening balance' : ''),
            ]);
            $loan->update(['voucher_id' => $voucher->id]);

            return $loan;
        }, 3);
    }

    /** Money paid back outside payroll, or a write-off. It shortens the end of the schedule. */
    public function repay(EmployeeLoan $loan, array $data, User $by): LoanRepayment
    {
        return DB::transaction(function () use ($loan, $data, $by) {
            $this->lockEmployee($loan);
            $this->checkRepayment($loan, $data['amount'], $data['repay_date']);
            $repayment = LoanRepayment::create(['employee_loan_id' => $loan->id, 'created_by' => $by->id] + $data);
            $writeOff = $data['kind'] === 'write_off';
            $lines = [VoucherService::line($this->settings->account($loan->purpose()), 'credit', $data['amount'], 'employee', $loan->employee_id, $loan->number)];
            if ($writeOff) {
                array_unshift($lines, VoucherService::line($this->settings->account('loan_write_off'), 'debit', $data['amount']));
            }
            $voucher = $this->vouchers->generate('loan_repayment', $loan, $writeOff ? null : Account::query()->findOrFail($data['account_id']), false, $data['repay_date'], Money::of($data['amount']), '1', $lines, [
                'paid_to' => $loan->employee->employee_name, 'cheque_no' => $data['cheque_no'] ?? null,
                'narration' => ($writeOff ? 'Written off: ' : 'Repayment of ').$loan->title()." {$loan->number}".(($data['reason'] ?? null) ? " ({$data['reason']})" : ''),
            ]);
            $repayment->update(['voucher_id' => $voucher->id]);

            return $repayment;
        }, 3);
    }

    /** Leave a month out. Its instalment moves to the month after the last one. */
    public function skip(LoanInstallment $installment, string $reason, User $by): void
    {
        DB::transaction(function () use ($installment, $reason, $by) {
            $loan = $installment->loan;
            $this->lockEmployee($loan);
            $installment = LoanInstallment::query()->lockForUpdate()->findOrFail($installment->id);
            if ($installment->skip_reason !== null) {
                throw new AccountingException('This month is already skipped.');
            }
            $this->lock->check([$loan->employee_id], $installment->month, $installment->month);
            $last = $loan->installments()->max('month');
            $installment->update(['skip_reason' => $reason, 'skipped_by' => $by->id]);
            $loan->installments()->create(['month' => CarbonImmutable::parse("{$last}-01")->addMonth()->format('Y-m'), 'amount' => $installment->amount]);
        });
    }

    /**
     * What payroll should recover from an employee: everything scheduled up to the month and not recovered yet, never more
     * than the balance. In the last month of employment, the whole balance.
     *
     * @return list<array{loan: EmployeeLoan, balance: string, due: string}>
     */
    public function due(int $employeeId, string $month, string $date, bool $final): array
    {
        $loans = EmployeeLoan::query()->with('installments')->where('employee_id', $employeeId)->where('loan_date', '<=', $date)
            ->whereHas('voucher', fn ($q) => $q->where('doc_status', 'Posted'))->orderBy('loan_date')->orderBy('id')->get();
        $balances = $this->balances($loans->modelKeys());
        $recovered = DB::table('payroll_components AS c')->join('payroll_lines AS l', 'l.id', '=', 'c.payroll_line_id')->join('payroll_runs AS r', 'r.id', '=', 'l.payroll_run_id')
            ->where('r.doc_status', 'Posted')->whereIn('c.employee_loan_id', $loans->modelKeys())->groupBy('c.employee_loan_id')->selectRaw('c.employee_loan_id, SUM(c.amount) AS total')->pluck('total', 'employee_loan_id');
        $result = [];
        foreach ($loans as $loan) {
            $balance = $balances[$loan->id] ?? '0.00';
            if (! Money::isPositive($balance)) {
                continue;
            }
            $scheduled = Money::sum($loan->installments->filter(fn ($i) => $i->skip_reason === null && $i->month <= $month)->pluck('amount')->all());
            $due = $final ? $balance : Money::max('0.00', Money::min($balance, Money::sub($scheduled, $recovered[$loan->id] ?? '0')));
            $result[] = compact('loan', 'balance', 'due');
        }

        return $result;
    }

    public function balance(EmployeeLoan $loan, ?string $date = null): string
    {
        return $this->balances([$loan->id], $date)[$loan->id] ?? '0.00';
    }

    /** @param list<int>|null $loanIds null = all @return Collection<int, string> by loan id */
    public function balances(?array $loanIds = null, ?string $date = null): Collection
    {
        return DB::query()->fromSub($this->movements($loanIds, $date), 'm')->groupBy('loan_id')->selectRaw('loan_id, SUM(amount) AS balance')
            ->pluck('balance', 'loan_id')->map(fn ($b) => Money::of($b));
    }

    /** Every posted movement of loans (+ paid out, − recovered): loan_id, date, document, what, amount. Undone ones are left out. */
    public function movements(?array $loanIds = null, ?string $date = null): Builder
    {
        $counts = fn (Builder $q, string $doc, string $day) => $q
            ->where(fn ($q) => $q->where("{$doc}.doc_status", 'Posted')->when($date, fn ($q) => $q->orWhere(fn ($q) => $q->where("{$doc}.doc_status", 'Reversed')->where("{$doc}.reversed_on", '>', $date))))
            ->when($date, fn ($q) => $q->where("{$doc}.{$day}", '<=', $date));
        $only = fn (Builder $q, string $column) => $loanIds === null ? $q : $q->whereIn($column, $loanIds);

        $paid = $only($counts(DB::table('employee_loans AS x')->join('vouchers AS v', 'v.id', '=', 'x.voucher_id'), 'v', 'voucher_date'), 'x.id')
            ->selectRaw("x.id AS loan_id, v.voucher_date AS date, v.number AS document, CASE WHEN x.is_opening THEN 'Opening balance' ELSE 'Paid out' END AS what, x.amount AS amount");
        $back = $only($counts(DB::table('loan_repayments AS x')->join('vouchers AS v', 'v.id', '=', 'x.voucher_id'), 'v', 'voucher_date'), 'x.employee_loan_id')
            ->selectRaw("x.employee_loan_id AS loan_id, v.voucher_date AS date, v.number AS document, CASE WHEN x.kind = 'write_off' THEN 'Written off' ELSE 'Paid back' END AS what, -x.amount AS amount");
        $pay = $only($counts(DB::table('payroll_components AS c')->join('payroll_lines AS l', 'l.id', '=', 'c.payroll_line_id')->join('payroll_runs AS r', 'r.id', '=', 'l.payroll_run_id'), 'r', 'run_date')
            ->whereNotNull('c.employee_loan_id')->where('c.amount', '>', 0), 'c.employee_loan_id')
            ->selectRaw("c.employee_loan_id AS loan_id, r.run_date AS date, r.number AS document, 'Taken from salary' AS what, -c.amount AS amount");

        return $paid->unionAll($back)->unionAll($pay);
    }

    public function prepare(Voucher $voucher): void
    {
        $loan = EmployeeLoan::query()->findOrFail($voucher->source_id);
        $this->lockEmployee($loan);
        if ($voucher->purpose === 'loan_repayment') {
            $this->checkRepayment($loan, $voucher->total, $voucher->voucher_date->toDateString());
        }
    }

    public function reversing(Voucher $voucher, string $date): void
    {
        $loan = EmployeeLoan::query()->findOrFail($voucher->source_id);
        $this->lockEmployee($loan);
        if ($voucher->purpose !== 'loan_repayment' && Money::cmp($this->balance($loan), $loan->amount) !== 0) {
            throw new AccountingException("Part of {$loan->number} has already been recovered. Reverse those recoveries first.");
        }
    }

    public function saved(Voucher $voucher): void {}

    private function schedule(EmployeeLoan $loan): void
    {
        $left = Money::of($loan->amount);
        for ($month = CarbonImmutable::parse("{$loan->first_month}-01"); Money::isPositive($left); $month = $month->addMonth()) {
            $amount = Money::min($loan->installment, $left);
            $loan->installments()->create(['month' => $month->format('Y-m'), 'amount' => $amount]);
            $left = Money::sub($left, $amount);
        }
    }

    private function checkRepayment(EmployeeLoan $loan, string $amount, string $date): void
    {
        if ($loan->voucher->doc_status !== 'Posted') {
            throw new AccountingException("{$loan->number} has not been paid out yet.");
        }
        if ($date < $loan->loan_date->toDateString()) {
            throw new AccountingException("{$loan->number} was only paid out on {$loan->loan_date->format('d M Y')}.");
        }
        $balance = $this->balance($loan);
        if (Money::cmp($amount, $balance) > 0) {
            throw new AccountingException('Only PKR '.Money::format($balance)." is left on {$loan->number}.");
        }
    }

    /** One balance can't be used twice at the same moment. */
    private function lockEmployee(EmployeeLoan $loan): void
    {
        Employee::query()->withTrashed()->whereKey($loan->employee_id)->lockForUpdate()->first();
    }
}
