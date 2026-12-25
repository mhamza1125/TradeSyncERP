<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\PermissionRequest;
use Illuminate\Validation\Rule;

class SaveAllowanceTypeRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return $this->route('allowanceType') ? 'allowance-types.edit' : 'allowance-types.create';
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('allowance_types', 'name')->ignore($this->route('allowanceType'))],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
