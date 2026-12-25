<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;

class ReopenPeriodRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'fiscal-periods.reopen';
    }

    public function rules(): array
    {
        return ['reason' => self::reason()];
    }
}
