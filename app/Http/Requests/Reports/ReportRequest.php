<?php

namespace App\Http\Requests\Reports;

use App\Http\Requests\PermissionRequest;
use App\Services\Accounting\AccountingSettings;
use App\Services\Accounting\FiscalCalendarService;
use Illuminate\Validation\Rule;

class ReportRequest extends PermissionRequest
{
    protected function permission(): string
    {
        return 'finance-reports.index';
    }

    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'party_id' => ['nullable', 'integer'],
            'account_id' => ['nullable', 'integer'],
            'ledger_account_id' => ['nullable', 'integer'],
            'employee_id' => ['nullable', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'level' => ['nullable', 'integer', 'between:1,9'],
            'drafts' => ['nullable', 'boolean'],
            'format' => ['nullable', Rule::in(['pdf', 'csv'])],
        ];
    }

    public function to(): string
    {
        return $this->validated('to') ?? app(AccountingSettings::class)->today();
    }

    /** From the start of the financial year unless another date is chosen. The day book shows one day. */
    public function from(): string
    {
        return $this->validated('from') ?? ($this->routeIs('reports.day-book') ? $this->to() : app(FiscalCalendarService::class)->yearStart($this->to()));
    }
}
