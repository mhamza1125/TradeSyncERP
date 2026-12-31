<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;

class ReviewAttendanceImportRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'attendance.edit';
    }

    public function rules(): array
    {
        return ['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']];
    }
}
