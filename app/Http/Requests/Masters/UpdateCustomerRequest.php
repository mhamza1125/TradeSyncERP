<?php

namespace App\Http\Requests\Masters;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('customers.edit');
    }

    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:255'],
            'contact_person' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string'],
            'brand' => ['required', 'string', 'max:255'],
            'currency_id' => ['nullable', 'exists:currencies,id'],
            'status' => ['boolean'],
        ];
    }
}
