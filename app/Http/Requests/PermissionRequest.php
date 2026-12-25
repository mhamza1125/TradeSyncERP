<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Finance and payroll requests check their permission here as well as on the route (docs/FINANCE_RULES.md). */
abstract class PermissionRequest extends FormRequest
{
    abstract protected function permission(): string;

    public function authorize(): bool
    {
        return (bool) $this->user()?->can($this->permission());
    }

    /** Rule set for a money amount that fits decimal(15,2) and has at most 2 decimals. */
    protected static function money(bool $required = true, string $min = '0.01'): array
    {
        return [$required ? 'required' : 'nullable', 'numeric', 'decimal:0,2', "min:{$min}", 'max:9999999999999.99'];
    }

    protected static function rate(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'numeric', 'decimal:0,6', 'min:0.000001', 'max:999999999.999999'];
    }

    protected static function reason(): array
    {
        return ['required', 'string', 'min:3', 'max:500'];
    }
}
