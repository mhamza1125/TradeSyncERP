<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;

class PostSelectedVouchersRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'vouchers.post';
    }

    public function rules(): array
    {
        return ['ids' => ['required', 'array', 'max:100'], 'ids.*' => ['integer']];
    }

    public function messages(): array
    {
        return ['ids.required' => 'Tick at least one voucher first.'];
    }
}
