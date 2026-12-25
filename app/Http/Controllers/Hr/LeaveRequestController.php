<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\DecideLeaveRequest;
use App\Http\Requests\Hr\StoreLeaveAdjustmentRequest;
use App\Http\Requests\Hr\StoreLeaveRequest;
use App\Models\Employee;
use App\Models\LeaveAdjustment;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Services\Accounting\AccountingSettings;
use App\Services\Hr\LeaveService;
use Illuminate\Http\Request;

class LeaveRequestController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:leaves.index')->only(['index', 'balances']);
        $this->middleware('permission:leaves.create')->only('store');
        $this->middleware('permission:leaves.approve')->only(['decide', 'adjust']);
    }

    public function index(Request $request)
    {
        $leaves = LeaveRequest::query()->with(['employee' => fn ($q) => $q->withTrashed(), 'type', 'creator', 'decider'])
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('employee_id'), fn ($q, $id) => $q->where('employee_id', $id))
            ->orderByRaw("CASE WHEN status = 'Pending' THEN 0 ELSE 1 END")->orderByDesc('from_date')->orderByDesc('id')->paginate(25)->withQueryString();

        return view('hr.leaves', ['leaves' => $leaves, 'employees' => $this->employees(), 'types' => LeaveType::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')]);
    }

    public function balances(Request $request, LeaveService $service, AccountingSettings $settings)
    {
        $today = $settings->today();
        $employees = Employee::query()->employedBetween($today, $today)->orderBy('employee_name')->paginate(25)->withQueryString();
        $balances = $employees->getCollection()->mapWithKeys(fn ($e) => [$e->id => $service->balances($e, $today)]);

        return view('hr.leave-balances', ['employees' => $employees, 'balances' => $balances, 'year' => $service->year($today), 'today' => $today,
            'all' => $this->employees(), 'types' => LeaveType::query()->where('is_active', true)->where('is_paid', true)->orderBy('name')->pluck('name', 'id')]);
    }

    public function store(StoreLeaveRequest $request, LeaveService $service)
    {
        $leave = $service->request($request->validated(), $request->user());

        return redirect()->route('leaves.index')->with('success', "Leave request saved: {$leave->days} working days. It counts once it is approved.");
    }

    public function decide(DecideLeaveRequest $request, LeaveRequest $leave, LeaveService $service)
    {
        $action = $request->validated('action');
        $action === 'cancel' ? $service->cancel($leave, $request->user(), $request->validated('reason')) : $service->decide($leave, $action === 'approve', $request->user(), $request->validated('reason'));

        return back()->with('success', ['approve' => 'Leave approved.', 'reject' => 'Leave rejected.', 'cancel' => 'Leave cancelled.'][$action]);
    }

    public function adjust(StoreLeaveAdjustmentRequest $request, LeaveService $service, AccountingSettings $settings)
    {
        LeaveAdjustment::create($request->validated() + ['year_start' => $service->year($settings->today())[0], 'created_by' => $request->user()->id]);

        return redirect()->route('leaves.balances')->with('success', 'Entitlement adjusted.');
    }

    private function employees()
    {
        return Employee::query()->where('status', true)->orderBy('employee_name')->pluck('employee_name', 'id');
    }
}
