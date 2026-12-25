<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;
use Illuminate\Validation\Rule;

class StoreLeaveAdjustmentRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'leaves.approve';
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')],
            'days' => ['required', 'numeric', 'decimal:0,1', 'between:-366,366', 'not_in:0'],
            'reason' => self::reason(),
        ];
    }
}
