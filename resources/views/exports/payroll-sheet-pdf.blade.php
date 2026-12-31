{{-- The salary sheet of one payroll run: one row per employee, attendance and every earning and
     deduction, grouped by department. A4 landscape (set by the controller): too many columns for portrait. --}}
@php
    use App\Services\Accounting\Money;
    $cols = ['basic' => ['basic'], 'allowance' => ['allowance'], 'overtime' => ['overtime'], 'gross' => null,
        'time' => ['absence', 'late'], 'loans' => ['loan', 'advance'], 'other' => ['other', 'penalty', 'brought_forward'], 'deductions' => null, 'net' => null];
    $amounts = fn ($line) => collect($cols)->map(fn ($kinds, $k) => match ($k) {
        'gross' => $line->earnings, 'deductions' => $line->deductions, 'net' => $line->net, default => $line->total(...$kinds),
    })->all();
    $add = fn (array $sum, array $row) => collect($row)->map(fn ($v, $k) => Money::add($sum[$k] ?? '0', $v))->all();
    $groups = $lines->groupBy(fn ($l) => $l->department ?: '—')->sortKeys();
    $grand = [];
    $n = 0;
    $days = fn ($v) => rtrim(rtrim(number_format((float) $v, 1), '0'), '.');
@endphp
<!DOCTYPE html>
<html lang="en">
<head><title>Salary sheet {{ $run->monthName() }}</title>@include('exports.partials._pdf-head')
<style>
    .sheet th, .sheet td { font-size: 7pt !important; padding: 3px 4px !important; }
    .sheet thead th { white-space: nowrap; }
    .sheet .grp td { background: #eef2f6; font-weight: bold; }
    .sheet .sub td { font-weight: bold; border-top: 1px solid #9aa5b1; }
    .sheet .tot td { font-weight: bold; border-top: 2px solid #444; background: #f5f5f5; }
    .sheet .sign { width: 70px; }
    .sheet .muted { color: #757575; font-size: 6.5pt; }
</style></head>
<body>
@include('exports.partials._pdf-watermark', ['status' => $run->doc_status])
@include('exports.partials._pdf-company-footer')
@include('exports.partials._pdf-company-header')
<div class="doc-banner"><table><tr>
    <td><div class="db-title">Salary sheet {{ $run->monthName() }}</div><div class="db-sub">{{ $run->isPosted() ? 'Posted' : strtoupper($run->doc_status).' — not final' }}{{ $department ? ' · '.$department : '' }}</div></td>
    <td class="db-right"><div class="db-code">{{ $run->number }}</div><div class="db-date">Payroll date {{ $run->run_date->format('d M Y') }} · {{ $lines->count() }} {{ Str::plural('employee', $lines->count()) }}</div></td>
</tr></table></div>
<table class="data-table sheet">
    <thead><tr>
        <th>#</th><th>Employee</th><th class="text-right">Days</th><th class="text-right">Absent</th><th class="text-right">Leave paid / unpaid</th><th class="text-right">Late min</th><th class="text-right">OT hrs</th>
        <th class="text-right">Basic</th><th class="text-right">Allowances</th><th class="text-right">Overtime</th><th class="text-right">Gross</th>
        <th class="text-right">Absence, late</th><th class="text-right">Loans, adv.</th><th class="text-right">Other</th><th class="text-right">Deductions</th>
        <th class="text-right">Net pay</th><th class="sign">Signature</th>
    </tr></thead>
    <tbody>
    @foreach($groups as $name => $group)
        @if($groups->count() > 1)<tr class="grp"><td colspan="17">{{ $name }}</td></tr>@endif
        @php $sub = []; @endphp
        @foreach($group as $line)
            @php $row = $amounts($line); $sub = $add($sub, $row); $grand = $add($grand, $row); @endphp
            <tr>
                <td>{{ ++$n }}</td>
                <td>{{ $line->employee->employee_name }}@if($line->designation)<br><span class="muted">{{ $line->designation }}</span>@endif</td>
                <td class="text-right">{{ $line->employed_days }}/{{ $line->month_days }}</td>
                <td class="text-right">{{ $days($line->absent_days) }}</td>
                <td class="text-right">{{ $days($line->paid_leave_days) }} / {{ $days($line->unpaid_leave_days) }}</td>
                <td class="text-right">{{ (int) $line->late_minutes }}</td>
                <td class="text-right">{{ $days($line->overtime_minutes / 60) }}</td>
                @foreach($row as $k => $v)<td class="text-right">@if($k === 'net' || $k === 'gross')<strong>@money($v)</strong>@else @money($v) @endif</td>@endforeach
                <td class="sign"></td>
            </tr>
        @endforeach
        @if($groups->count() > 1)
            <tr class="sub"><td></td><td colspan="6">Total {{ $name }}</td>@foreach($sub as $v)<td class="text-right">@money($v)</td>@endforeach<td></td></tr>
        @endif
    @endforeach
        <tr class="tot"><td></td><td colspan="6">Total</td>@foreach($grand as $v)<td class="text-right">@money($v)</td>@endforeach<td></td></tr>
    </tbody>
</table>
<p style="font-size:7pt; margin-top:6px; color:#616161">Amounts in PKR. Deductions are shown as positive amounts. Days = days employed of the days in the month.</p>
<table style="width:100%; margin-top:40px; font-size:8.5pt; text-align:center"><tr>@foreach(['Prepared by', 'Checked by', 'Approved by'] as $label)<td style="width:33%; padding:0 24px"><div style="border-top:1px solid #444; padding-top:4px">{{ $label }}</div></td>@endforeach</tr></table>
</body>
</html>
