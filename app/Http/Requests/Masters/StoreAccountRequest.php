<?php

namespace App\Http\Requests\Masters;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('accounts.create');
    }

    public function rules(): array
    {
        return [
            'account_name' => ['required', 'string', 'max:255'],
            'account_type' => ['required', 'in:Cash,Bank'],
            'bank_id' => ['nullable', 'exists:banks,id', 'required_if:account_type,Bank'],
            'account_number' => ['nullable', 'string', 'max:100'],
            'currency' => ['required', 'string', 'exists:currencies,currency_code'],
            'overdraft_limit' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999999.99', Rule::prohibitedIf(fn () => $this->input('account_type') === 'Cash' && (float) $this->input('overdraft_limit') > 0)],
            'status' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['overdraft_limit.prohibited' => 'Cash can never be overdrawn, so only a bank account can have an overdraft limit.'];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['overdraft_limit' => $this->input('overdraft_limit') ?: '0']);
    }
}
