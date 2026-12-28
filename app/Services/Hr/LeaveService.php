<?php

namespace App\Services\Hr;

use App\Exceptions\AccountingException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSummary;
use App\Models\Employee;
use App\Models\LeaveAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\User;
use App\Services\Accounting\AccountingSettings;
use App\Services\Payroll\PayrollLock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Leave requests, approval and balances. Approved requests are the only source of leave days. */
class LeaveService
{
    public function __construct(
        private readonly PayrollRules $rules,
        private readonly WorkCalendar $calendar,
        private readonly AccountingSettings $settings,
        private readonly PayrollLock $lock,
    ) {}

    /** @param array{employee_id: int, leave_type_id: int, from_date: string, to_date: string, half_day?: bool, reason?: ?string} $data */
    public function request(array $data, User $by): LeaveRequest
    {
        return DB::transaction(function () use ($data, $by) {
            $employee = Employee::query()->lockForUpdate()->findOrFail($data['employee_id']);
            $half = (bool) ($data['half_day'] ?? false);
            $days = $this->check($employee, $data['from_date'], $data['to_date'], $half);

            return LeaveRequest::create(['days' => $days, 'half_day' => $half, 'status' => 'Pending', 'created_by' => $by->id] + $data);
        });
    }

    public function decide(LeaveRequest $request, bool $approve, User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($request, $approve, $by, $note) {
            $employee = Employee::query()->withTrashed()->lockForUpdate()->findOrFail($request->employee_id);
            $request = LeaveRequest::query()->with('type')->lockForUpdate()->findOrFail($request->id);
            if ($request->status !== 'Pending') {
                throw new AccountingException("This request is already {$request->status}.");
            }
            if ($approve) {
                if ($this->settings->secondApproverRequired('leaves') && $request->created_by === $by->id) {
                    throw new AccountingException('Someone else must approve this: you entered it.');
                }
                [$from, $to] = [$request->from_date->toDateString(), $request->to_date->toDateString()];
                $this->lock->check([$employee->id], substr($from, 0, 7), substr($to, 0, 7));
                $days = $this->check($employee, $from, $to, $request->half_day, $request->id);
                $left = $this->balance($employee, $request->type, $from);
                if ($request->type->is_paid && bccomp($days, $left, 1) > 0) {
                    throw new AccountingException("{$employee->employee_name} has {$left} days of {$request->type->name} left, but this asks for {$days}. Use an unpaid leave type for the rest, or adjust the entitlement.");
                }
                $worked = AttendanceRecord::query()->where('employee_id', $employee->id)->whereBetween('work_date', [$from, $to])
                    ->whereIn('status', $request->half_day ? ['Present'] : ['Present', 'Half day'])->orderBy('work_date')->first();
                if ($worked) {
                    throw new AccountingException("Attendance shows {$employee->employee_name} at work on {$worked->work_date->format('d M Y')}. Correct one of them first.");
                }
                $summary = AttendanceSummary::query()->where('employee_id', $employee->id)->whereBetween('month', [substr($from, 0, 7), substr($to, 0, 7)])->orderBy('month')->first();
                if ($summary) {
                    // It may already count these days as absent or present, and only the person who entered it knows.
                    throw new AccountingException("{$employee->employee_name} has a monthly attendance summary for ".date('F Y', strtotime("{$summary->month}-01")).'. Clear it, approve the leave, then enter the summary again without these days.');
                }
                $request->days = $days;
            }
            $request->fill(['status' => $approve ? 'Approved' : 'Rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note])->save();
        });
    }

    /** Take back a pending or approved request. */
    public function cancel(LeaveRequest $request, User $by, string $reason): void
    {
        DB::transaction(function () use ($request, $by, $reason) {
            Employee::query()->withTrashed()->lockForUpdate()->findOrFail($request->employee_id);
            $request = LeaveRequest::query()->lockForUpdate()->findOrFail($request->id);
            if (! in_array($request->status, ['Pending', 'Approved'], true)) {
                throw new AccountingException("This request is already {$request->status}.");
            }
            if ($request->status === 'Approved') {
                $this->lock->check([$request->employee_id], $request->from_date->format('Y-m'), $request->to_date->format('Y-m'));
            }
            $request->update(['status' => 'Cancelled', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $reason]);
        });
    }

    /** Days left of a leave type in the leave year that contains $date. */
    public function balance(Employee $employee, LeaveType $type, string $date): string
    {
        [$from, $to] = $this->year($date);
        $used = LeaveRequest::query()->where(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'status' => 'Approved'])->whereBetween('from_date', [$from, $to])->sum('days');
        $adjusted = LeaveAdjustment::query()->where(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year_start' => $from])->sum('days');

        return bcsub(bcadd((string) $type->yearly_days, (string) $adjusted, 1), (string) $used, 1);
    }

    /** @return list<array{type: LeaveType, entitled: string, adjusted: string, used: string, left: string}> */
    public function balances(Employee $employee, string $date): array
    {
        return LeaveType::query()->where('is_active', true)->where('is_paid', true)->orderBy('name')->get()->map(function ($type) use ($employee, $date) {
            [$from, $to] = $this->year($date);
            $left = $this->balance($employee, $type, $date);
            $adjusted = bcadd((string) LeaveAdjustment::query()->where(['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'year_start' => $from])->sum('days'), '0', 1);

            return ['type' => $type, 'entitled' => (string) $type->yearly_days, 'adjusted' => $adjusted, 'used' => bcsub(bcadd((string) $type->yearly_days, $adjusted, 1), $left, 1), 'left' => $left];
        })->all();
    }

    /** @return array{0: string, 1: string} first and last day of the leave year */
    public function year(string $date): array
    {
        $month = (int) $this->settings->get('leave_year_start_month');
        $d = CarbonImmutable::parse($date);
        $start = CarbonImmutable::create($d->month >= $month ? $d->year : $d->year - 1, $month, 1);

        return [$start->toDateString(), $start->addYear()->subDay()->toDateString()];
    }

    /**
     * Approved leave per employee and working day.
     *
     * @param  list<int>  $employeeIds
     * @return array<int, array<string, array{days: string, paid: bool, type: string}>>
     */
    public function approved(array $employeeIds, string $from, string $to): array
    {
        $result = [];
        $requests = LeaveRequest::query()->with(['type', 'employee' => fn ($q) => $q->withTrashed()])->where('status', 'Approved')->whereIn('employee_id', $employeeIds)
            ->where('from_date', '<=', $to)->where('to_date', '>=', $from)->get();
        foreach ($requests as $r) {
            foreach ($this->calendar->workingDates($this->rules->for($r->employee), max($from, $r->from_date->toDateString()), min($to, $r->to_date->toDateString())) as $date) {
                $result[$r->employee_id][$date] = ['days' => $r->half_day ? '0.5' : '1.0', 'paid' => $r->type->is_paid, 'type' => $r->type->name];
            }
        }

        return $result;
    }

    /** @return string number of working days asked for */
    private function check(Employee $employee, string $from, string $to, bool $half, ?int $except = null): string
    {
        if ($half && $from !== $to) {
            throw new AccountingException('A half day can only be asked for one date.');
        }
        if (! $employee->employedOn($from) || ! $employee->employedOn($to)) {
            throw new AccountingException("{$employee->employee_name} is not employed on all of these days.");
        }
        if ($this->year($from) !== $this->year($to)) {
            throw new AccountingException('These dates are in two leave years. Enter one request for each year.');
        }
        $overlap = LeaveRequest::query()->where('employee_id', $employee->id)->whereIn('status', ['Pending', 'Approved'])->when($except, fn ($q) => $q->whereKeyNot($except))
            ->where('from_date', '<=', $to)->where('to_date', '>=', $from)->first();
        if ($overlap) {
            throw new AccountingException("There is already a request from {$overlap->from_date->format('d M Y')} to {$overlap->to_date->format('d M Y')}.");
        }
        $days = count($this->calendar->workingDates($this->rules->for($employee), $from, $to));
        if ($days === 0) {
            throw new AccountingException('These dates are all weekly off days or holidays, so no leave is needed.');
        }

        return $half ? '0.5' : "{$days}.0";
    }
}
