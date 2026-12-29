<?php

namespace App\Http\Requests\Operations;

use App\Models\Sample;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSampleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('samples.create');
    }

    /**
     * Only the name and the date are needed, and both fill themselves in: a sample can be booked in
     * at the door with nothing typed and completed later.
     */
    protected function prepareForValidation(): void
    {
        $this->merge([
            'receive_date' => $this->input('receive_date') ?: now()->toDateString(),
            'product_name' => trim((string) $this->input('product_name')) ?: (trim((string) $this->input('article')) ?: 'Unnamed sample'),
        ]);
    }

    public function rules(): array
    {
        return [
            'category_id' => ['nullable', 'exists:product_categories,id'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'supplier_id' => ['nullable', 'exists:suppliers,id'],
            'product_name' => ['required', 'string', 'max:255'],
            'article' => ['nullable', 'string', 'max:255'],
            'sample_reference' => ['nullable', Rule::in(Sample::REFERENCE_CATEGORIES)],
            'company_stripe_number' => ['nullable', 'string', 'max:255'],
            'customer_stripe_number' => ['nullable', 'string', 'max:255'],
            'physical_location' => ['nullable', 'string', 'max:255'],
            'receive_date' => ['required', 'date'], // defaults to today
            'alert_days' => ['nullable', 'integer', 'min:1'],
            'remarks' => ['nullable', 'string'],
            'variations' => ['nullable', 'array'],
            'variations.*.color_id' => ['nullable', 'exists:sample_colors,id'],
            'variations.*.size_id' => ['nullable', 'exists:sample_sizes,id'],
            'variations.*.quantity' => ['nullable', 'integer', 'min:1'], // 1 when a colour or size is chosen

        ];
    }
}
