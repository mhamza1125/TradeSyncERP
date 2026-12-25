<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;
use Illuminate\Validation\Rule;

class StoreLeaveRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'leaves.create';
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'leave_type_id' => ['required', 'integer', Rule::exists('leave_types', 'id')->where('is_active', true)],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'half_day' => ['nullable', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
