<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\SaveAttendanceDayRequest;
use App\Http\Requests\Hr\SaveAttendanceMonthRequest;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSummary;
use App\Models\Department;
use App\Models\Employee;
use App\Services\Accounting\AccountingSettings;
use App\Services\Hr\AttendanceService;
use App\Services\Hr\LeaveService;
use App\Services\Hr\PayrollRules;
use App\Services\Hr\WorkCalendar;
use Illuminate\Http\Request;

class AttendanceController extends Controller
{
    public function __construct(private readonly AccountingSettings $settings)
    {
        $this->middleware('permission:attendance.index')->only(['day', 'month']);
        $this->middleware('permission:attendance.edit')->only(['saveDay', 'saveMonth']);
    }

    public function day(Request $request, WorkCalendar $calendar, LeaveService $leaves, PayrollRules $rules)
    {
        $today = $this->settings->today();
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? min($request->query('date'), $today) : $today;
        $employees = $this->employees($request, $date, $date);
        $ids = $employees->getCollection()->modelKeys();

        return view('hr.attendance-day', $this->shared() + [
            'date' => $date, 'today' => $today, 'employees' => $employees, 'holiday' => $calendar->holiday($date),
            'records' => AttendanceRecord::query()->whereIn('employee_id', $ids)->where('work_date', $date)->get()->keyBy('employee_id'),
            'summarised' => AttendanceSummary::query()->whereIn('employee_id', $ids)->where('month', substr($date, 0, 7))->pluck('employee_id')->flip(),
            'leave' => $leaves->approved($ids, $date, $date),
            'dayOff' => $employees->getCollection()->mapWithKeys(fn ($e) => [$e->id => $calendar->dayOff($rules->for($e), $date)]),
        ]);
    }

    public function saveDay(SaveAttendanceDayRequest $request, AttendanceService $service)
    {
        $service->saveDay($request->validated('date'), $request->validated('rows'), $request->user());

        return redirect()->route('attendance.day', ['date' => $request->validated('date')] + $request->only(['department_id', 'page']))->with('success', 'Attendance saved.');
    }

    public function month(Request $request, AttendanceService $service)
    {
        $current = substr($this->settings->today(), 0, 7);
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) $request->query('month')) ? min($request->query('month'), $current) : $current;
        [$from, $to] = WorkCalendar::monthDates($month);
        $employees = $this->employees($request, $from, $to);

        return view('hr.attendance-month', $this->shared() + ['month' => $month, 'current' => $current, 'employees' => $employees,
            'data' => $service->months($employees->getCollection()->modelKeys(), $month)]);
    }

    public function saveMonth(SaveAttendanceMonthRequest $request, AttendanceService $service)
    {
        $service->saveMonth($request->validated('month'), $request->validated('rows'), $request->user());

        return redirect()->route('attendance.month', ['month' => $request->validated('month')] + $request->only(['department_id', 'page']))->with('success', 'Monthly attendance saved.');
    }

    private function employees(Request $request, string $from, string $to)
    {
        return Employee::query()->employedBetween($from, $to)->when($request->query('department_id'), fn ($q, $d) => $q->where('department_id', $d))
            ->orderBy('employee_name')->orderBy('id')->paginate(50)->withQueryString();
    }

    private function shared(): array
    {
        return ['departments' => Department::query()->orderBy('name')->pluck('name', 'id'), 'mayEdit' => auth()->user()->can('attendance.edit')];
    }
}
