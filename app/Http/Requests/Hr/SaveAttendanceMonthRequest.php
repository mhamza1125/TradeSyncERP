<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;
use App\Services\Accounting\AccountingSettings;

class SaveAttendanceMonthRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'attendance.edit';
    }

    public function rules(): array
    {
        return [
            'month' => ['required', 'date_format:Y-m', 'before_or_equal:'.substr(app(AccountingSettings::class)->today(), 0, 7)],
            'rows' => ['required', 'array', 'max:100'],
            'rows.*' => ['array'],
            'rows.*.present_days' => ['nullable', 'numeric', 'multiple_of:0.5', 'between:0,31'],
            'rows.*.absent_days' => ['nullable', 'numeric', 'multiple_of:0.5', 'between:0,31'],
            'rows.*.late_minutes' => ['nullable', 'integer', 'between:0,44640'],
            'rows.*.late_count' => ['nullable', 'integer', 'between:0,31'],
            'rows.*.overtime_minutes' => ['nullable', 'integer', 'between:0,44640'],
            'rows.*.note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['rows.*.present_days' => 'present days', 'rows.*.absent_days' => 'absent days', 'rows.*.late_minutes' => 'late minutes', 'rows.*.late_count' => 'times late', 'rows.*.overtime_minutes' => 'overtime minutes'];
    }
}
