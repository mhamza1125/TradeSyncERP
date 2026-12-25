<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;
use App\Services\Accounting\AccountingSettings;

class SaveAttendanceDayRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'attendance.edit';
    }

    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(AccountingSettings::class)->today()],
            'rows' => ['required', 'array', 'max:100'],
            'rows.*.status' => ['nullable', 'in:Present,Half day,Absent,Off,Holiday'],
            'rows.*.time_in' => ['nullable', 'date_format:H:i'],
            'rows.*.time_out' => ['nullable', 'date_format:H:i'],
            'rows.*.note' => ['nullable', 'string', 'max:500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['rows' => array_map(function ($row) {
            foreach (['time_in', 'time_out'] as $field) {
                $row[$field] = isset($row[$field]) ? substr((string) $row[$field], 0, 5) : null; // stored times have seconds
            }

            return $row;
        }, array_filter((array) $this->input('rows'), 'is_array'))]);
    }

    public function attributes(): array
    {
        return ['rows.*.time_in' => 'time in', 'rows.*.time_out' => 'time out', 'rows.*.status' => 'status'];
    }
}
