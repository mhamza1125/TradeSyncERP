<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;
use Illuminate\Validation\Rule;

class SaveAttendanceImportRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'attendance.edit';
    }

    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'mark_absent' => ['boolean'],
            'people' => ['required', 'array', 'max:1000'],
            'people.*.code' => ['required', 'string', 'max:30'],
            'people.*.employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->withoutTrashed()],
        ];
    }
}
