<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;

class LockPeriodRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'fiscal-periods.lock';
    }

    public function rules(): array
    {
        return [
            'counts' => ['nullable', 'array'],
            'counts.*' => self::money(false, '0'),
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function attributes(): array
    {
        return ['counts.*' => 'counted cash'];
    }
}
