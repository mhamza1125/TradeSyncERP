<?php

namespace App\Http\Requests\Reports;

class PayrollReportRequest extends ReportRequest
{
    protected function permission(): string
    {
        return 'payroll.index';
    }

    /** Payroll is looked at month by month. */
    public function from(): string
    {
        return $this->validated('from') ?? ($this->routeIs('reports.salary-sheet') ? substr($this->to(), 0, 7).'-01' : parent::from());
    }
}
