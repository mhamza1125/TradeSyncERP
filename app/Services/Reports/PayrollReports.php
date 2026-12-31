<?php

namespace App\Services\Reports;

use App\Models\EmployeeLoan;
use App\Models\PayrollLine;
use App\Services\Accounting\ControlAccounts;
use App\Services\Accounting\Money;
use App\Services\Payroll\LoanService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Salary sheet, department cost, and loan and advance ledger, from posted payrolls. */
class PayrollReports
{
    public function __construct(private readonly LoanService $loans, private readonly ControlAccounts $control) {}

    public function salarySheet(string $from, string $to, ?int $department = null, ?int $employee = null): Report
    {
        $report = new Report('Salary sheet', $this->months($from, $to), [
            'account' => ['Employee', 'text'], 'department' => ['Department', 'text'], 'document' => ['Payroll', 'text'], 'basic' => ['Basic', 'money'], 'allowance' => ['Allowances', 'money'], 'overtime' => ['Overtime', 'money'],
            'time' => ['Absence and late', 'money'], 'loans' => ['Loans and advances', 'money'], 'other' => ['Other deductions', 'money'], 'net' => ['Net pay', 'money'], 'paid' => ['Paid', 'money'],
        ]);
        $lines = $this->lines($from, $to)->when($department, fn ($q) => $q->where('department_id', $department))->when($employee, fn ($q) => $q->where('employee_id', $employee))->with(['employee', 'components', 'run'])->get();
        $paid = $this->paid($lines->modelKeys());
        $sum = [];
        foreach ($lines->groupBy('run.month')->sortKeys() as $month => $group) {
            $report->row(['account' => date('F Y', strtotime("{$month}-01"))], 'heading');
            $subtotal = [];
            foreach ($group->sortBy('employee.employee_name') as $line) {
                $cells = ['basic' => $line->total('basic'), 'allowance' => $line->total('allowance'), 'overtime' => $line->total('overtime'), 'time' => $line->total('absence', 'late'), 'loans' => $line->total('loan', 'advance'),
                    'other' => $line->total('other', 'penalty', 'brought_forward'), 'net' => $line->net, 'paid' => $paid[$line->id] ?? '0.00'];
                foreach ($cells as $k => $v) {
                    $subtotal[$k] = Money::add($subtotal[$k] ?? '0', $v);
                    $sum[$k] = Money::add($sum[$k] ?? '0', $v);
                }
                $report->row(['account' => $line->employee->employee_name, 'department' => $line->department, 'document' => $line->run->number] + $cells, null, route('payroll.lines.show', $line));
            }
            $report->row(['account' => 'Total '.date('F Y', strtotime("{$month}-01"))] + $subtotal, 'total');
        }
        if ($lines->pluck('run.month')->unique()->count() > 1) {
            $report->row(['account' => 'Total'] + $sum, 'total');
        }

        return $report->note('Posted payrolls only. Deductions are shown as positive amounts.');
    }

    public function departmentCost(string $from, string $to): Report
    {
        $report = new Report('Department cost', $this->months($from, $to), [
            'account' => ['Department', 'text'], 'people' => ['Employees', 'text'], 'salaries' => ['Salaries', 'money'], 'allowance' => ['Allowances', 'money'], 'overtime' => ['Overtime', 'money'], 'cost' => ['Total cost', 'money'],
        ]);
        $total = [];
        foreach ($this->lines($from, $to)->with('components')->get()->groupBy(fn ($l) => $l->department ?: 'No department')->sortKeys() as $name => $lines) {
            $of = fn (string ...$kinds) => Money::sum($lines->map(fn ($l) => $l->total(...$kinds))->all());
            $cells = ['salaries' => Money::sub($of('basic'), $of('absence', 'late')), 'allowance' => $of('allowance'), 'overtime' => $of('overtime')];
            $cells['cost'] = Money::sum($cells);
            foreach ($cells as $k => $v) {
                $total[$k] = Money::add($total[$k] ?? '0', $v);
            }
            $report->row(['account' => $name, 'people' => (string) $lines->pluck('employee_id')->unique()->count()] + $cells);
        }
        if ($total) {
            $report->row(['account' => 'Total'] + $total, 'total');
        }

        return $report->note('What each department cost: salaries after unpaid absence and lateness, plus allowances and overtime. The department is the one the employee was in at the time.');
    }

    public function loanLedger(string $from, string $to, ?int $employee = null): Report
    {
        $report = new Report('Loan and advance ledger', Period::text($from, $to), [
            'date' => ['Date', 'date'], 'document' => ['Document', 'text'], 'details' => ['Details', 'text'], 'given' => ['Given', 'money'], 'recovered' => ['Recovered', 'money'], 'balance' => ['Balance', 'money'],
        ]);
        $loans = EmployeeLoan::query()->with('employee')->when($employee, fn ($q) => $q->where('employee_id', $employee))->get()->keyBy('id');
        $moves = $this->loans->movements($employee ? $loans->modelKeys() : null, $to)->orderBy('date')->orderByDesc('amount')->get()->groupBy('loan_id');
        $total = '0.00';
        foreach ($loans->sortBy([['employee.employee_name', 'asc'], ['loan_date', 'asc'], ['id', 'asc']]) as $loan) {
            if (! isset($moves[$loan->id])) {
                continue;
            }
            [$before, $during] = $moves[$loan->id]->partition(fn ($m) => $m->date < $from);
            $balance = Money::sum($before->pluck('amount')->all());
            if ($during->isEmpty() && Money::isZero($balance)) {
                continue; // settled before these dates
            }
            $url = route('employee-loans.show', $loan);
            $report->row(['document' => $loan->number, 'details' => "{$loan->employee->employee_name}, ".strtolower($loan->title())], 'heading', $url);
            if ($before->isNotEmpty()) {
                $report->row(['date' => $from, 'details' => 'Opening balance', 'balance' => $balance]);
            }
            foreach ($during as $m) {
                $balance = Money::add($balance, $m->amount);
                $report->row(['date' => $m->date, 'document' => $m->document, 'details' => $m->what, 'given' => Money::isPositive($m->amount) ? $m->amount : null, 'recovered' => Money::isNegative($m->amount) ? Money::neg($m->amount) : null, 'balance' => $balance]);
            }
            $total = Money::add($total, $balance);
        }
        $report->row(['details' => 'Total still owed', 'balance' => $total], 'total');
        if (! $employee) {
            $book = Money::sum(collect($this->control->compare($to))->whereIn('purpose', ['employee_loans', 'salary_advances'])->pluck('book')->all());
            $report->note(Money::cmp($book, $total) === 0 ? 'Agrees with the loan and advance accounts in the general ledger.' : 'Does not agree with the general ledger, which shows '.Money::format($book).'.', Money::cmp($book, $total) !== 0);
        }

        return $report;
    }

    private function lines(string $from, string $to)
    {
        return PayrollLine::query()->whereHas('run', fn ($q) => $q->where('doc_status', 'Posted')->whereBetween('month', [$from, $to]));
    }

    private function paid(array $lineIds): Collection
    {
        return DB::table('payroll_payment_lines AS l')->join('payroll_payments AS p', 'p.id', '=', 'l.payroll_payment_id')->join('vouchers AS v', 'v.id', '=', 'p.voucher_id')
            ->where('v.doc_status', 'Posted')->whereIn('l.payroll_line_id', $lineIds)->groupBy('l.payroll_line_id')->selectRaw('l.payroll_line_id, SUM(l.amount) AS paid')->pluck('paid', 'payroll_line_id');
    }

    private function months(string $from, string $to): string
    {
        $name = fn ($m) => date('F Y', strtotime("{$m}-01"));

        return $from === $to ? $name($from) : "{$name($from)} to {$name($to)}";
    }
}
