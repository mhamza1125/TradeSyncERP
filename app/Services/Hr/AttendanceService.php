<?php

namespace App\Services\Hr;

use App\Exceptions\AccountingException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSummary;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\Payroll\PayrollLock;
use Illuminate\Support\Facades\DB;

/**
 * Attendance is entered day by day or as one summary for a month, never both for the same employee and month.
 * Leave comes from approved requests in both cases.
 */
class AttendanceService
{
    /** @var array<int, ?Shift> */
    private array $shifts = [];

    public function __construct(
        private readonly PayrollRules $rules,
        private readonly WorkCalendar $calendar,
        private readonly LeaveService $leaves,
        private readonly PayrollLock $lock,
    ) {}

    /**
     * Save one day. A row without a status removes that day's record.
     *
     * @param  array<int, array{status?: ?string, time_in?: ?string, time_out?: ?string, note?: ?string}>  $rows  by employee id
     */
    public function saveDay(string $date, array $rows, User $by, string $source = 'manual'): void
    {
        DB::transaction(function () use ($date, $rows, $by, $source) {
            $month = substr($date, 0, 7);
            // Locking the employees makes "daily or monthly, never both" safe when two people save at once.
            $employees = Employee::query()->whereKey(array_keys($rows))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $this->lock->check($employees->modelKeys(), $month, $month);
            $leave = $this->leaves->approved($employees->modelKeys(), $date, $date);
            foreach ($rows as $id => $row) {
                $employee = $employees[$id] ?? throw new AccountingException('An employee on this sheet no longer exists. Reload the page.');
                $record = AttendanceRecord::query()->where('employee_id', $id)->where('work_date', $date)->first();
                if (blank($row['status'] ?? null)) {
                    $record?->delete();

                    continue;
                }
                if (AttendanceSummary::query()->where(['employee_id' => $id, 'month' => $month])->exists()) {
                    throw new AccountingException("{$employee->employee_name} already has a monthly summary for {$month}. Clear it first to enter single days.");
                }
                if (! $employee->employedOn($date)) {
                    throw new AccountingException("{$employee->employee_name} is not employed on ".date('d M Y', strtotime($date)).'.');
                }
                $onLeave = $leave[$id][$date] ?? null;
                if ($onLeave && ($row['status'] === 'Present' || ($row['status'] === 'Half day' && $onLeave['days'] === '1.0'))) {
                    throw new AccountingException("{$employee->employee_name} has approved leave on ".date('d M Y', strtotime($date)).'. Cancel the leave first.');
                }
                $rules = $this->rules->for($employee);
                $working = in_array($row['status'], ['Present', 'Half day'], true);
                ($record ?? new AttendanceRecord(['employee_id' => $id, 'work_date' => $date]))->fill([
                    'status' => $row['status'], 'time_in' => $working ? ($row['time_in'] ?? null) : null, 'time_out' => $working ? ($row['time_out'] ?? null) : null,
                    // A half day may start or end at noon, so its times are not compared with the shift.
                    'late_minutes' => $row['status'] === 'Present' ? $this->lateMinutes($rules, $row['time_in'] ?? null) : 0,
                    'overtime_minutes' => $row['status'] === 'Present' ? $this->overtimeMinutes($rules, $row['time_in'] ?? null, $row['time_out'] ?? null) : 0,
                    'note' => $row['note'] ?? null, 'source' => $source, 'entered_by' => $by->id,
                ])->save();
            }
        });
    }

    /**
     * Save summaries for a month. A row with nothing in it removes the summary.
     *
     * @param  array<int, array<string, ?string>>  $rows  by employee id
     */
    public function saveMonth(string $month, array $rows, User $by, string $source = 'manual'): void
    {
        DB::transaction(function () use ($month, $rows, $by, $source) {
            [$from, $to] = WorkCalendar::monthDates($month);
            $employees = Employee::query()->whereKey(array_keys($rows))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $this->lock->check($employees->modelKeys(), $month, $month);
            $leave = $this->leaves->approved($employees->modelKeys(), $from, $to);
            foreach ($rows as $id => $row) {
                $employee = $employees[$id] ?? throw new AccountingException('An employee on this sheet no longer exists. Reload the page.');
                $summary = AttendanceSummary::query()->where(['employee_id' => $id, 'month' => $month])->first();
                $numbers = array_intersect_key($row, array_flip(['present_days', 'absent_days', 'late_minutes', 'late_count', 'overtime_minutes']));
                if (array_filter($numbers, fn ($v) => ! blank($v)) === []) {
                    $summary?->delete();

                    continue;
                }
                if (AttendanceRecord::query()->where('employee_id', $id)->whereBetween('work_date', [$from, $to])->exists()) {
                    throw new AccountingException("{$employee->employee_name} already has daily attendance in {$month}. Use the daily sheet for this month.");
                }
                $employed = count(array_filter(WorkCalendar::dates($from, $to), $employee->employedOn(...)));
                $sum = array_reduce($leave[$id] ?? [], fn ($c, $l) => bcadd($c, $l['days'], 1), bcadd((string) ($row['present_days'] ?? 0), (string) ($row['absent_days'] ?? 0), 1));
                if (bccomp($sum, (string) $employed, 1) > 0) {
                    throw new AccountingException("{$employee->employee_name}: present, absent and leave days add up to {$sum}, but only {$employed} days of {$month} were in employment.");
                }
                ($summary ?? new AttendanceSummary(['employee_id' => $id, 'month' => $month]))
                    ->fill(array_map(fn ($v) => blank($v) ? 0 : $v, $numbers) + ['note' => $row['note'] ?? null, 'source' => $source, 'entered_by' => $by->id])->save();
            }
        });
    }

    /**
     * What payroll uses for a month.
     *
     * @return array{entered: 'daily'|'summary'|null, present: string, absent: string, paid_leave: string, unpaid_leave: string, late_minutes: int, late_count: int, overtime_minutes: int}
     */
    public function month(Employee $employee, string $month): array
    {
        return $this->months([$employee->id], $month)[$employee->id];
    }

    /** @param list<int> $employeeIds @return array<int, array> by employee id */
    public function months(array $employeeIds, string $month): array
    {
        [$from, $to] = WorkCalendar::monthDates($month);
        $leave = $this->leaves->approved($employeeIds, $from, $to);
        $records = AttendanceRecord::query()->whereIn('employee_id', $employeeIds)->whereBetween('work_date', [$from, $to])->get()->groupBy('employee_id');
        $summaries = AttendanceSummary::query()->whereIn('employee_id', $employeeIds)->where('month', $month)->get()->keyBy('employee_id');
        $employees = Employee::query()->withTrashed()->findMany($employeeIds)->keyBy('id');
        $result = [];
        foreach ($employeeIds as $id) {
            $r = ['entered' => null, 'present' => '0.0', 'absent' => '0.0', 'paid_leave' => '0.0', 'unpaid_leave' => '0.0', 'late_minutes' => 0, 'late_count' => 0, 'overtime_minutes' => 0];
            // The joining or leaving date may have been corrected after attendance was entered: only days in employment count.
            $leave[$id] = array_filter($leave[$id] ?? [], fn ($day) => $employees[$id]->employedOn($day), ARRAY_FILTER_USE_KEY);
            $rules = $this->rules->for($employees[$id]);
            foreach ($leave[$id] as $l) {
                $key = $l['paid'] ? 'paid_leave' : 'unpaid_leave';
                $r[$key] = bcadd($r[$key], $l['days'], 1);
            }
            if ($s = $summaries[$id] ?? null) {
                $r = ['entered' => 'summary', 'present' => $s->present_days, 'absent' => $s->absent_days, 'late_minutes' => $s->late_minutes, 'late_count' => $s->late_count, 'overtime_minutes' => $s->overtime_minutes] + $r;
            }
            foreach ($records[$id] ?? [] as $record) {
                $r['entered'] = 'daily';
                if (! $employees[$id]->employedOn($record->work_date->toDateString())) {
                    continue;
                }
                $covered = $leave[$id][$record->work_date->toDateString()]['days'] ?? '0.0';
                $missed = ['Absent' => '1.0', 'Half day' => '0.5'][$record->status] ?? '0.0';
                $r['present'] = bcadd($r['present'], ['Present' => '1.0', 'Half day' => '0.5'][$record->status] ?? '0.0', 1);
                // Leave approved for the same day replaces the absence.
                $r['absent'] = bccomp($missed, $covered, 1) > 0 ? bcadd($r['absent'], bcsub($missed, $covered, 1), 1) : $r['absent'];
                $late = $this->late($rules, $record);
                $r['late_minutes'] += $late;
                $r['late_count'] += $late > 0 ? 1 : 0;
                $r['overtime_minutes'] += $record->status === 'Present' && $record->time_in && $record->time_out ? $this->overtimeMinutes($rules, $record->time_in, $record->time_out) : $record->overtime_minutes;
            }
            $result[$id] = $r;
        }

        return $result;
    }

    /** By today's rules when the time is known, so a corrected shift or grace time also corrects the days already entered. */
    public function late(array $rules, AttendanceRecord $record): int
    {
        return $record->status === 'Present' && $record->time_in ? $this->lateMinutes($rules, $record->time_in) : $record->late_minutes;
    }

    /** Minutes after the start of the shift; within the grace time it is 0. */
    public function lateMinutes(array $rules, ?string $timeIn): int
    {
        $shift = $this->shift($rules);
        if (! $shift || ! $timeIn) {
            return 0;
        }
        $late = $this->minutes($timeIn) - $this->minutes($shift->start_time);
        if ($late < -720) {
            $late += 1440; // a night shift reached after midnight
        }

        return $late > (int) $rules['grace_minutes'] ? $late : 0;
    }

    private function overtimeMinutes(array $rules, ?string $timeIn, ?string $timeOut): int
    {
        $shift = $this->shift($rules);
        if ($rules['overtime'] !== 'yes' || ! $shift || ! $timeIn || ! $timeOut) {
            return 0;
        }
        $start = $this->minutes($shift->start_time);
        $end = $this->minutes($shift->end_time);
        $end += $end <= $start ? 1440 : 0;
        $out = $this->minutes($timeOut);
        $out += $out < $this->minutes($timeIn) ? 1440 : 0;

        return max(0, $out - $end);
    }

    private function shift(array $rules): ?Shift
    {
        $id = (int) $rules['shift_id'];

        return $id === 0 ? null : ($this->shifts[$id] ??= Shift::query()->find($id));
    }

    private function minutes(string $time): int
    {
        [$h, $m] = explode(':', $time);

        return (int) $h * 60 + (int) $m;
    }
}
