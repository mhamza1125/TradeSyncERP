<?php

namespace App\Http\Requests\Masters;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSupplierRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('suppliers.create');
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'remarks' => ['nullable', 'string'],
            'status' => ['boolean'],
            'is_factory' => ['boolean'],
            'is_vendor' => ['boolean', Rule::when($this->has('is_factory') && ! $this->boolean('is_factory'), 'accepted')],
        ];
    }

    public function messages(): array
    {
        return ['is_vendor.accepted' => 'Choose at least one: a factory we inspect, or a company we buy from.'];
    }
}
