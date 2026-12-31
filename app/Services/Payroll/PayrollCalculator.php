<?php

namespace App\Services\Payroll;

use App\Models\Employee;
use App\Models\PayrollComponent as Part;
use App\Models\PayrollRun;
use App\Models\SalaryRunLine;
use App\Services\Accounting\Money;
use App\Services\Hr\AttendanceService;
use App\Services\Hr\PayrollRules;
use App\Services\Hr\WorkCalendar;
use Illuminate\Support\Facades\DB;

/** Works out one employee's pay for a month (docs/PAYROLL_RULES.md). It only reads: PayrollService stores the result. */
class PayrollCalculator
{
    public function __construct(
        private readonly PayrollRules $rules,
        private readonly WorkCalendar $calendar,
        private readonly AttendanceService $attendance,
        private readonly LoanService $loans,
        private readonly DeductionService $deductions,
    ) {}

    /**
     * @param  array<string, array{entered: string, reason: ?string}>  $entered  values typed over calculated ones, by self::key()
     * @param  list<array{label: string, entered: string, reason: ?string}>  $others  other deductions added by hand
     * @return array{line: array<string, mixed>, parts: list<array<string, mixed>>}|string the reason when the employee can't be paid
     */
    public function calculate(PayrollRun $run, Employee $employee, array $entered = [], array $others = []): array|string
    {
        [$from, $to] = WorkCalendar::monthDates($run->month);
        $start = max($from, $employee->joining_date?->toDateString() ?? $from);
        $end = min($to, $employee->leaving_date?->toDateString() ?? $to);
        if ($start > $end || (! $employee->leaving_date && ! $employee->status)) {
            return $employee->leaving_date || $employee->status ? 'not employed in this month' : 'inactive, but has no leaving date';
        }
        if (SalaryRunLine::query()->where('employee_id', $employee->id)->whereHas('salaryRun', fn ($q) => $q->where(['month' => $run->month, 'status' => 'Paid']))->exists()) {
            return 'already paid in the old salary sheet';
        }
        $salary = $employee->salaryOn($end);
        if (! $salary) {
            return 'no salary entered for this month';
        }
        $salary->loadMissing('allowances.type');
        $rules = $this->rules->for($employee);
        $att = $this->attendance->month($employee, $run->month);
        $days = count(WorkCalendar::dates($from, $to));
        $employed = count(WorkCalendar::dates($start, $end));
        if ($att['entered'] === 'summary' && bccomp(array_reduce(['present', 'absent', 'paid_leave', 'unpaid_leave'], fn ($c, $k) => bcadd($c, $att[$k], 1), '0'), (string) $employed, 1) > 0) {
            return "the monthly attendance has more days than the {$employed} they were employed. Correct it first";
        }

        $divisor = match ($rules['daily_rate_basis']) {
            'calendar' => (string) $days,
            'working' => (string) max(1, count($this->calendar->workingDates($rules, $from, $to))),
            default => $rules['daily_rate_days'],
        };
        $daily = Money::div($salary->basic, $divisor, 4);
        $hourly = Money::div($daily, $rules['hours_per_day'], 4);

        $parts = [];
        $add = function (string $kind, string $label, string $amount, array $extra = []) use (&$parts, $entered) {
            $part = ['kind' => $kind, 'label' => $label, 'allowance_type_id' => null, 'employee_loan_id' => null, 'employee_deduction_id' => null, 'calculated' => Money::of($amount), 'entered' => null, 'reason' => null, ...$extra];
            if ($typed = $entered[self::key($part)] ?? null) {
                $part = ['entered' => Money::of($typed['entered']), 'reason' => $typed['reason']] + $part;
            }
            $parts[] = $part;
        };

        // Someone who joins or leaves during the month gets the calendar days they were employed.
        $basic = Money::share($salary->basic, $employed, $days);
        $add('basic', 'Basic salary', $basic);
        foreach ($salary->allowances as $a) {
            $full = $a->kind === 'percent' ? Money::share($salary->basic, $a->value, 100) : $a->value;
            $add('allowance', $a->type->name, Money::share($full, $employed, $days), ['allowance_type_id' => $a->allowance_type_id]);
        }
        $add('overtime', 'Overtime', $rules['overtime'] === 'yes' ? Money::share(Money::mul($hourly, $rules['overtime_rate'], 4), $att['overtime_minutes'], 60) : '0');

        $missed = bcadd($rules['absence_deduction'] === 'yes' ? $att['absent'] : '0', $att['unpaid_leave'], 1);
        $working = count($this->calendar->workingDates($rules, $start, $end));
        // Away on every working day: nothing was earned, whatever the daily rate is.
        $absence = bccomp($missed, '0', 1) > 0 && bccomp($missed, (string) $working, 1) >= 0 ? $basic : Money::min($basic, Money::mul($daily, $missed));
        $add('absence', 'Unpaid absence and leave', $absence);
        $late = match ($rules['late_method']) {
            'hourly' => Money::share($hourly, $att['late_minutes'], 60),
            'count' => Money::mul($daily, intdiv($att['late_count'], (int) $rules['lates_per_day'])),
            default => '0',
        };
        $add('late', 'Late arrival', Money::min(Money::sub($basic, $absence), $late));

        foreach ($this->deductions->due($run, $employee->id, $to, $daily) as $d) {
            $add('penalty', $d['label'], $d['amount'], ['employee_deduction_id' => $d['deduction']->id]);
        }
        $owed = $this->broughtForward($employee->id);
        if (Money::isPositive($owed)) {
            $add('brought_forward', 'Brought forward from an earlier month', $owed);
        }
        foreach ($others as $other) {
            $parts[] = ['kind' => 'other', 'label' => $other['label'], 'allowance_type_id' => null, 'employee_loan_id' => null, 'employee_deduction_id' => null, 'calculated' => '0.00', 'entered' => Money::of($other['entered']), 'reason' => $other['reason']];
        }
        // The last salary recovers everything that is still owed.
        $final = $employee->leaving_date !== null && $end === $employee->leaving_date->toDateString();
        $due = $this->loans->due($employee->id, $run->month, $run->run_date->toDateString(), $final);
        foreach (['advance', 'loan'] as $kind) {
            foreach (array_filter($due, fn ($d) => $d['loan']->kind === $kind) as $d) {
                $add($kind, $d['loan']->title().' '.$d['loan']->number, $d['due'], ['employee_loan_id' => $d['loan']->id]);
            }
        }

        [$parts, $totals] = $this->apply($parts);
        $line = [
            'employee_id' => $employee->id, 'department_id' => $employee->department_id, 'department' => $employee->department, 'designation' => $employee->designation,
            'monthly_basic' => $salary->basic, 'month_days' => $days, 'employed_days' => $employed, 'daily_rate' => $daily, 'hourly_rate' => $hourly,
            'attendance' => $att['entered'], 'present_days' => $att['present'], 'absent_days' => $att['absent'], 'paid_leave_days' => $att['paid_leave'], 'unpaid_leave_days' => $att['unpaid_leave'],
            'late_minutes' => $att['late_minutes'], 'late_count' => $att['late_count'], 'overtime_minutes' => $att['overtime_minutes'],
        ] + $totals;
        // Without empty deduction links, payrolls approved before deductions existed keep their fingerprint.
        $line['fingerprint'] = md5(json_encode([$line, array_map(fn ($p) => array_filter($p, fn ($v, $k) => $k !== 'employee_deduction_id' || $v !== null, ARRAY_FILTER_USE_BOTH), $parts)]));

        return ['line' => $line, 'parts' => $parts];
    }

    /** What identifies a component when a run is recalculated. */
    public static function key(array|Part $part): string
    {
        return $part['kind'].':'.($part['allowance_type_id'] ?? $part['employee_loan_id'] ?? $part['employee_deduction_id'] ?? '');
    }

    /** Deductions an earlier pay could not cover, from posted payrolls. */
    public function broughtForward(int $employeeId): string
    {
        $lines = fn () => DB::table('payroll_lines AS l')->join('payroll_runs AS r', 'r.id', '=', 'l.payroll_run_id')->where('r.doc_status', 'Posted')->where('l.employee_id', $employeeId);

        return Money::sub($lines()->sum('l.carried_forward'), $lines()->join('payroll_components AS c', 'c.payroll_line_id', '=', 'l.id')->where('c.kind', 'brought_forward')->sum('c.amount'));
    }

    /**
     * Take the deductions in order for as long as there is pay left. What a loan or advance doesn't get stays in its
     * balance; what another deduction doesn't get is carried forward.
     */
    private function apply(array $parts): array
    {
        $earnings = '0.00';
        $basic = '0.00';
        foreach ($parts as &$part) {
            if (in_array($part['kind'], Part::EARNINGS, true)) {
                $part['amount'] = $part['entered'] ?? $part['calculated'];
                $earnings = Money::add($earnings, $part['amount']);
                $basic = $part['kind'] === 'basic' ? $part['amount'] : $basic;
            }
        }
        unset($part);
        $left = $earnings;
        $carried = '0.00';
        foreach (Part::DEDUCTIONS as $kind) {
            foreach ($parts as &$part) {
                if ($part['kind'] !== $kind) {
                    continue;
                }
                $wanted = $part['entered'] ?? $part['calculated'];
                $time = in_array($kind, ['absence', 'late'], true);
                // Time not worked can cost the basic salary, never the allowances.
                $part['amount'] = Money::min($wanted, $time ? Money::min($basic, $left) : $left);
                $left = Money::sub($left, $part['amount']);
                $basic = $time ? Money::sub($basic, $part['amount']) : $basic;
                $carried = in_array($kind, ['penalty', 'other'], true) ? Money::add($carried, Money::sub($wanted, $part['amount'])) : $carried;
            }
            unset($part);
        }

        return [$parts, ['earnings' => $earnings, 'deductions' => Money::sub($earnings, $left), 'net' => $left, 'carried_forward' => $carried]];
    }
}
