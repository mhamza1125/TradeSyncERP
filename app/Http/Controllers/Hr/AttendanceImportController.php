<?php

namespace App\Http\Controllers\Hr;

use App\Exceptions\AccountingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\SaveAttendanceImportRequest;
use App\Http\Requests\Hr\UploadAttendanceRequest;
use App\Models\Employee;
use App\Services\Hr\AttendanceImport;
use Illuminate\Support\Facades\Storage;

/** Upload the file of an attendance machine, match its numbers to employees, then save the days. */
class AttendanceImportController extends Controller
{
    public function __construct(private readonly AttendanceImport $import)
    {
        $this->middleware('permission:attendance.edit');
    }

    public function create()
    {
        return view('hr.attendance-import', ['data' => null]);
    }

    public function store(UploadAttendanceRequest $request)
    {
        $this->import->read($request->file('file')->getRealPath()); // refuse an unreadable file straight away
        $request->file('file')->storeAs('attendance-imports', $this->name(), 'local'); // one per user: a new upload replaces the last one

        return redirect()->route('attendance.import.review');
    }

    public function review()
    {
        if (! Storage::disk('local')->exists("attendance-imports/{$this->name()}")) {
            return redirect()->route('attendance.import');
        }

        return view('hr.attendance-import', ['data' => $this->read(), 'employees' => Employee::query()->orderBy('employee_name')->pluck('employee_name', 'id'),
            'known' => Employee::query()->whereNotNull('attendance_code')->pluck('id', 'attendance_code')]);
    }

    public function save(SaveAttendanceImportRequest $request)
    {
        $people = collect($request->validated('people'))->mapWithKeys(fn ($p) => [$p['code'] => $p['employee_id'] ? (int) $p['employee_id'] : null])->all();
        $result = $this->import->save($this->read()['punches'], $people, $request->validated('from'), $request->validated('to'), $request->boolean('mark_absent'), $request->user());
        Storage::disk('local')->delete("attendance-imports/{$this->name()}");
        $skipped = collect($result['skipped'])->map(fn ($n, $why) => "{$n} {$why}")->implode(', ');

        return redirect()->route('attendance.month', ['month' => substr($request->validated('from'), 0, 7)])
            ->with('success', "{$result['saved']} days at work and {$result['absent']} absences saved.".($skipped ? " Left as they were: {$skipped}." : ''));
    }

    private function read(): array
    {
        $path = "attendance-imports/{$this->name()}";
        if (! Storage::disk('local')->exists($path)) {
            throw new AccountingException('Upload the file again.');
        }

        return $this->import->read(Storage::disk('local')->path($path));
    }

    private function name(): string
    {
        return auth()->id().'.txt';
    }
}
