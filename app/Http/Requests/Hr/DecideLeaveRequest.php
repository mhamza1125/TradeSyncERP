<?php

namespace App\Http\Requests\Hr;

use App\Http\Requests\PermissionRequest;

class DecideLeaveRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'leaves.approve';
    }

    public function rules(): array
    {
        return [
            'action' => ['required', 'in:approve,reject,cancel'],
            'reason' => ['nullable', 'required_unless:action,approve', 'string', 'min:3', 'max:500'],
        ];
    }
}
