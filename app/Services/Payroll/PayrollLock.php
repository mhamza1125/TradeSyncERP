<?php

namespace App\Services\Payroll;

use App\Exceptions\AccountingException;
use App\Models\Employee;
use Illuminate\Support\Facades\DB;

/** Attendance, leave and salaries can't change for a month whose payroll is approved or posted. The caller holds the employee's lock. */
class PayrollLock
{
    /** @param list<int> $employeeIds @return array<int, string> employee id => number of the approved or posted payroll of that month */
    public function locked(array $employeeIds, string $month): array
    {
        return DB::table('payroll_lines AS l')->join('payroll_runs AS r', 'r.id', '=', 'l.payroll_run_id')->whereIn('r.doc_status', ['Approved', 'Posted'])
            ->whereIn('l.employee_id', $employeeIds)->where('r.month', $month)->pluck('r.number', 'l.employee_id')->all();
    }

    /** @param list<int> $employeeIds */
    public function check(array $employeeIds, string $fromMonth, ?string $toMonth = null): void
    {
        $line = DB::table('payroll_lines AS l')->join('payroll_runs AS r', 'r.id', '=', 'l.payroll_run_id')->whereIn('r.doc_status', ['Approved', 'Posted'])
            ->whereIn('l.employee_id', $employeeIds)->where('r.month', '>=', $fromMonth)->when($toMonth, fn ($q) => $q->where('r.month', '<=', $toMonth))
            ->orderBy('r.month')->select('l.employee_id', 'r.number', 'r.month', 'r.doc_status')->first();
        if ($line) {
            $name = Employee::query()->withTrashed()->whereKey($line->employee_id)->value('employee_name');
            throw new AccountingException("{$name}'s payroll for ".date('F Y', strtotime("{$line->month}-01"))." ({$line->number}) is {$line->doc_status}, so this can't be changed any more. ".($line->doc_status === 'Approved' ? 'Return that payroll to draft first.' : 'Reverse that payroll first, or correct it in the next one.'));
        }
    }
}
