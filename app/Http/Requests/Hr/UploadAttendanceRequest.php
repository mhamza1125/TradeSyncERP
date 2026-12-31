<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;

class UploadAttendanceRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'attendance.edit';
    }

    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:5120', 'extensions:dat,txt,csv']];
    }

    public function messages(): array
    {
        return ['file.extensions' => 'Choose the machine\'s .dat or .txt file, or a .csv file. Save an Excel file as CSV first.'];
    }
}
