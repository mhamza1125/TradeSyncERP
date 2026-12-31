<?php

namespace App\Http\Controllers\Hr;

use App\Exceptions\AccountingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\SaveHrListRequest;
use App\Models\AttendanceRecord;
use App\Models\DeductionType;
use App\Models\Department;
use App\Models\Designation;
use App\Models\Holiday;
use App\Models\LeaveAdjustment;
use App\Models\LeaveType;
use App\Models\PayrollRule;
use App\Models\Shift;
use Illuminate\Database\Eloquent\Model;

/** The short lists behind HR and payroll, all on one kind of page. */
class HrListController extends Controller
{
    /** list => [title, model, fields: name => [label, type, rules]] */
    public const LISTS = [
        'departments' => ['Departments', Department::class, ['name' => ['Name', 'text', ['required', 'string', 'max:255']]]],
        'designations' => ['Designations', Designation::class, ['name' => ['Name', 'text', ['required', 'string', 'max:255']]]],
        'shifts' => ['Shifts', Shift::class, ['name' => ['Name', 'text', ['required', 'string', 'max:100']], 'start_time' => ['Starts', 'time', ['required', 'date_format:H:i']], 'end_time' => ['Ends', 'time', ['required', 'date_format:H:i', 'different:start_time']]]],
        'holidays' => ['Holidays', Holiday::class, ['holiday_date' => ['Date', 'date', ['required', 'date_format:Y-m-d']], 'name' => ['Name', 'text', ['required', 'string', 'max:100']]]],
        'deduction-types' => ['Deduction rules', DeductionType::class, ['name' => ['Rule', 'text', ['required', 'string', 'max:100']], 'basis' => ['Costs', 'select', ['required', 'in:fixed,days'], DeductionType::BASES], 'default_value' => ['Amount or days', 'number', ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:9999999999999.99']]]],
        'leave-types' => ['Leave types', LeaveType::class, ['name' => ['Name', 'text', ['required', 'string', 'max:100']], 'yearly_days' => ['Days per year', 'number', ['required', 'numeric', 'decimal:0,1', 'min:0', 'max:366']], 'is_paid' => ['Paid', 'check', ['required', 'boolean']]]],
    ];

    public function __construct()
    {
        $this->middleware('permission:hr-settings.edit');
    }

    public function index(string $list)
    {
        [$title, $model, $fields] = self::LISTS[$list];
        $rows = $model::query()->when($list === 'holidays', fn ($q) => $q->orderByDesc('holiday_date'), fn ($q) => $q->orderBy('name'))
            ->when(in_array($list, ['departments', 'designations'], true), fn ($q) => $q->withCount('employees'))->paginate(50);

        return view('hr.lists', compact('list', 'title', 'fields', 'rows'));
    }

    public function store(SaveHrListRequest $request, string $list)
    {
        self::LISTS[$list][1]::create($request->validated());

        return redirect()->route('hr-lists.index', $list)->with('success', 'Added.');
    }

    public function update(SaveHrListRequest $request, string $list, int $id)
    {
        self::LISTS[$list][1]::query()->findOrFail($id)->update($request->validated());

        return redirect()->route('hr-lists.index', $list)->with('success', 'Saved.');
    }

    public function destroy(string $list, int $id)
    {
        $row = self::LISTS[$list][1]::query()->findOrFail($id);
        if ($list === 'holidays') {
            if (AttendanceRecord::query()->where('work_date', $row->holiday_date)->where('status', 'Holiday')->exists()) {
                throw new AccountingException('Attendance already marks this day as a holiday. Change the attendance first.');
            }
            $row->delete();
        } elseif ($this->used($list, $row)) {
            throw new AccountingException("{$row->name} is in use, so it can't be deleted. Make it inactive instead.");
        } else {
            $row->delete();
        }

        return redirect()->route('hr-lists.index', $list)->with('success', 'Deleted.');
    }

    private function used(string $list, Model $row): bool
    {
        return match ($list) {
            'departments' => $row->employees()->withTrashed()->exists() || PayrollRule::query()->where(['scope' => 'department', 'scope_id' => $row->id])->exists(),
            'designations' => $row->employees()->withTrashed()->exists(),
            'shifts' => PayrollRule::query()->where(['rule' => 'shift_id', 'value' => (string) $row->id])->exists(),
            'deduction-types' => $row->deductions()->exists(),
            'leave-types' => $row->requests()->exists() || LeaveAdjustment::query()->where('leave_type_id', $row->id)->exists(),
        };
    }
}
