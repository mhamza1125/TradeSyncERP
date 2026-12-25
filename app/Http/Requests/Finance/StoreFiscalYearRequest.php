<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;

class StoreFiscalYearRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'fiscal-periods.lock';
    }

    public function rules(): array
    {
        return ['date' => ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01']];
    }
}
