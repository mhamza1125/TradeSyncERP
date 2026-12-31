<?php

namespace App\Http\Controllers\Hr;

use App\Exceptions\AccountingException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Hr\ReviewAttendanceImportRequest;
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
        // Only the punches are kept, until they are saved or replaced: att2000.mdb also holds fingerprints and passwords.
        Storage::disk('local')->put($this->path(), json_encode($this->import->read($request->file('file')->getRealPath()), JSON_THROW_ON_ERROR));

        return redirect()->route('attendance.import.review');
    }

    /** The month of the last punch, unless another period is asked for. */
    public function review(ReviewAttendanceImportRequest $request)
    {
        if (! Storage::disk('local')->exists($this->path())) {
            return redirect()->route('attendance.import');
        }
        $data = $this->data();
        [$from, $to] = [$request->validated('from') ?? max($data['from'], substr($data['to'], 0, 8).'01'), $request->validated('to') ?? $data['to']];
        $employees = Employee::query()->orderBy('employee_name')->get(['id', 'employee_name', 'attendance_code']);
        // The number matched last time, else exactly the same name.
        $byCode = $employees->whereNotNull('attendance_code')->pluck('id', 'attendance_code');
        $byName = $employees->mapWithKeys(fn ($e) => [mb_strtolower(trim($e->employee_name)) => $e->id]);
        $known = collect($data['punches'])->map(fn ($p, $code) => $byCode[$code] ?? $byName[mb_strtolower($data['names'][$code] ?? '')] ?? null)->filter()->all();

        return view('hr.attendance-import', ['data' => $data, 'from' => $from, 'to' => $to, 'known' => $known, 'employees' => $employees->pluck('employee_name', 'id'),
            'summary' => $this->import->summary($data['punches'], $known, $from, $to)]);
    }

    public function save(SaveAttendanceImportRequest $request)
    {
        $people = collect($request->validated('people'))->mapWithKeys(fn ($p) => [$p['code'] => $p['employee_id'] ? (int) $p['employee_id'] : null])->all();
        $result = $this->import->save($this->data()['punches'], $people, $request->validated('from'), $request->validated('to'), $request->boolean('mark_absent'), $request->user());
        $skipped = collect($result['skipped'])->map(fn ($n, $why) => "{$n} {$why}")->implode(', ');

        // The punches stay until the next upload, so another month of the same file can be saved.
        return redirect()->route('attendance.month', ['month' => substr($request->validated('from'), 0, 7)])
            ->with('success', "{$result['saved']} days at work and {$result['absent']} absences saved.".($result['single'] ? " {$result['single']} days have only one punch: check them on the daily sheet." : '').($skipped ? " Left as they were: {$skipped}." : ''));
    }

    private function data(): array
    {
        if (! Storage::disk('local')->exists($this->path())) {
            throw new AccountingException('Upload the file again.');
        }

        return json_decode(Storage::disk('local')->get($this->path()), true, flags: JSON_THROW_ON_ERROR);
    }

    /** One per user: a new upload replaces the last one. */
    private function path(): string
    {
        return 'attendance-imports/'.auth()->id().'.json';
    }
}
