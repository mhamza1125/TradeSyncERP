<?php

namespace App\Http\Requests\Payroll;

use App\Http\Requests\PermissionRequest;

class SkipInstallmentRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'employee-loans.create';
    }

    public function rules(): array
    {
        return ['reason' => self::reason()];
    }
}
