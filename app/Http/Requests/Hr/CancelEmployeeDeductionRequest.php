<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;

class CancelEmployeeDeductionRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'employee-deductions.edit';
    }

    public function rules(): array
    {
        return ['reason' => self::reason()];
    }
}
