@extends('index')
@section('title', $run->number.' - TradeSyncERP')
@section('content')
@php
    use App\Services\Accounting\Money;
    $edit = $run->isDraft() && auth()->user()->can('payroll.edit');
    $posted = $run->isPosted();
    $noAttendance = $run->lines->whereNull('attendance')->count();
    $payable = $posted && auth()->user()->can('payroll.pay') ? $lines->filter(fn ($l) => Money::isPositive($unpaid[$l->id]['left'])) : collect();
@endphp
<x-ts.page :title="'Payroll '.$run->monthName()" :crumbs="['Payroll' => route('payroll.index'), $run->number]">
    <x-slot:actions>
        <a class="btn btn-light-brand" target="_blank" href="{{ route('payroll.sheet', array_filter([$run, 'department_id' => request('department_id')])) }}"><i class="feather-printer me-2"></i>Salary sheet</a>
        <a class="btn btn-light-brand" target="_blank" href="{{ route('payroll.payslips', $run) }}"><i class="feather-file-text me-2"></i>Payslips</a>
        @if($edit)<form method="POST" action="{{ route('payroll.recalculate', $run) }}" data-once>@csrf<button class="btn btn-light-brand">Recalculate</button></form>@endif
        @include('partials.document-actions', ['doc' => $run, 'type' => 'payroll'])
    </x-slot:actions>
    @include('partials.document-status', ['doc' => $run])
    @if($run->isDraft() && $noAttendance)
    <div class="alert alert-warning">No attendance was entered for {{ $noAttendance }} {{ $noAttendance === 1 ? 'employee' : 'employees' }}. They are paid as if they were always present. <a href="{{ route('attendance.month', ['month' => $run->month]) }}">Enter attendance</a>, then recalculate.</div>
    @endif
    <div class="card"><div class="card-body"><x-ts.facts :items="array_filter(['Payroll date' => $run->run_date->format('d M Y'), 'Employees' => $run->lines->count(), 'Earnings' => Money::format($run->earnings), 'Deductions' => Money::format($run->deductions), 'Net pay' => Money::format($run->net), 'Note' => $run->note], fn ($v) => filled($v))" :wide="['Note']" /></div></div>
    @if($departments->count() > 1)
    <form method="GET" class="card"><div class="card-body"><div class="row">
        <x-ts.field name="department_id" type="select" :options="$departments" empty="All departments" :value="request('department_id')" col="col-md-4" aria-label="Department" />
        <div class="col-md-2 mb-3"><button class="btn btn-light-brand w-100">Show</button></div>
    </div></div></form>
    @endif
    @php $days = fn ($d) => rtrim(rtrim(number_format((float) $d, 1), '0'), '.'); @endphp
    <div class="card"><div class="card-header"><h5 class="card-title">Salary sheet</h5><span class="text-muted fs-12">One row per employee. Click a name for the full breakdown.</span></div>
    <div class="card-body p-0"><div class="table-responsive"><table class="table table-hover table-sm mb-0 text-nowrap fs-12">
        <thead>
            <tr class="text-muted"><th rowspan="2" class="align-bottom">Employee</th><th colspan="5" class="text-center border-start">Attendance</th><th colspan="4" class="text-center border-start">Earnings</th><th colspan="4" class="text-center border-start">Deductions</th><th rowspan="2" class="text-end align-bottom border-start">Net pay</th>@if($posted)<th rowspan="2" class="text-end align-bottom">Still to pay</th>@endif @if($edit)<th rowspan="2"></th>@endif</tr>
            <tr><th class="text-end border-start">Days</th><th class="text-end">Absent</th><th class="text-end" title="Paid / unpaid">Leave</th><th class="text-end" title="Minutes">Late</th><th class="text-end" title="Hours">OT</th>
                <th class="text-end border-start">Basic</th><th class="text-end">Allowances</th><th class="text-end">Overtime</th><th class="text-end">Gross</th>
                <th class="text-end border-start">Absence, late</th><th class="text-end">Loans, adv.</th><th class="text-end">Other</th><th class="text-end">Total</th></tr>
        </thead>
        <tbody>
        @forelse($lines as $line)
            @php $r = $sheet['rows'][$line->id]; @endphp
            <tr>
                <td><a href="{{ route('payroll.lines.show', $line) }}" class="fw-semibold">{{ $line->employee->employee_name }}</a>
                    @if($line->components->contains(fn ($p) => $p->entered !== null))<span class="ts-chip ts-chip-conditional">Adjusted</span>@endif
                    @if($line->attendance === null)<span class="ts-chip">No attendance</span>@endif
                    @if(Money::isPositive($line->carried_forward))<span class="ts-chip ts-chip-fail">Carried forward @money($line->carried_forward)</span>@endif
                    <div class="text-muted">{{ collect([$line->designation, $line->department])->filter()->join(' · ') ?: '—' }}</div></td>
                <td class="text-end border-start">{{ $line->employed_days }}/{{ $line->month_days }}</td>
                <td class="text-end">{{ $days($line->absent_days) }}</td>
                <td class="text-end">{{ $days($line->paid_leave_days) }} / {{ $days($line->unpaid_leave_days) }}</td>
                <td class="text-end">{{ (int) $line->late_minutes }}</td>
                <td class="text-end">{{ $days($line->overtime_minutes / 60) }}</td>
                <td class="text-end border-start">@money($r['basic'])</td><td class="text-end">@money($r['allowance'])</td><td class="text-end">@money($r['overtime'])</td><td class="text-end fw-semibold">@money($r['gross'])</td>
                <td class="text-end border-start">@money($r['time'])</td><td class="text-end">@money($r['loans'])</td><td class="text-end">@money($r['other'])</td><td class="text-end fw-semibold">@money($r['deductions'])</td>
                <td class="text-end fw-bold border-start">@money($r['net'])</td>
                @if($posted)<td class="text-end">@money(Money::sub($line->net, $unpaid[$line->id]['paid']))@if(Money::isPositive($unpaid[$line->id]['waiting']))<div class="text-muted">@money($unpaid[$line->id]['waiting']) waiting</div>@endif</td>@endif
                @if($edit)<td class="text-end"><form method="POST" action="{{ route('payroll.lines.destroy', $line) }}" data-once data-confirm="Remove {{ $line->employee->employee_name }} from this payroll?">@csrf @method('DELETE')<button class="btn btn-sm btn-light-brand">Remove</button></form></td>@endif
            </tr>
        @empty <x-ts.empty :cols="17" text="No employees." />
        @endforelse
        </tbody>
        @if($lines->isNotEmpty())
        @php $t = $sheet['totals']; @endphp
        <tfoot class="fw-semibold"><tr><td colspan="6" class="text-end">Total ({{ $lines->count() }})</td>
            <td class="text-end border-start">@money($t['basic'])</td><td class="text-end">@money($t['allowance'])</td><td class="text-end">@money($t['overtime'])</td><td class="text-end">@money($t['gross'])</td>
            <td class="text-end border-start">@money($t['time'])</td><td class="text-end">@money($t['loans'])</td><td class="text-end">@money($t['other'])</td><td class="text-end">@money($t['deductions'])</td>
            <td class="text-end border-start">@money($t['net'])</td>@if($posted)<td></td>@endif @if($edit)<td></td>@endif</tr></tfoot>
        @endif
    </table></div></div></div>
    @if($payable->isNotEmpty())
    <form method="POST" action="{{ route('payroll.pay', $run) }}" class="card" data-once>
        @csrf
        <div class="card-header"><h5 class="card-title">Pay salaries</h5><span class="text-muted fs-12">Makes one payment voucher{{ request('department_id') ? ' for this department' : '' }}. Set an amount to 0 to leave someone out.</span></div>
        <div class="card-body"><div class="row">
            <x-ts.field name="account_id" label="Pay from" type="select" :options="$accounts" empty="— Choose —" required col="col-md-5" />
            <x-ts.field name="pay_date" label="Date" type="date" :value="$today" :max="$today" :min="$run->run_date->toDateString()" required col="col-md-2" />
            <x-ts.field name="cheque_no" label="Cheque or reference" maxlength="100" col="col-md-3" />
            <x-ts.field name="cheque_date" label="Cheque date" type="date" col="col-md-2" />
        </div></div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0"><thead><tr><th>Employee</th><th class="text-end">Still to pay</th><th style="width:200px">Pay now</th></tr></thead><tbody>
            @foreach($payable as $line)
            <tr><td>{{ $line->employee->employee_name }}</td><td class="text-end">@money($unpaid[$line->id]['left'])</td>
                <td><input type="number" step="0.01" min="0" max="{{ $unpaid[$line->id]['left'] }}" name="amounts[{{ $line->id }}]" value="{{ old("amounts.{$line->id}", $unpaid[$line->id]['left']) }}" class="form-control text-end" style="min-width:120px" data-pay aria-label="Pay to {{ $line->employee->employee_name }}">@error("amounts.{$line->id}")<div class="text-danger fs-12">{{ $message }}</div>@enderror</td></tr>
            @endforeach
        </tbody><tfoot><tr><th colspan="2" class="text-end">Total</th><th class="text-end" data-sum="[data-pay]"></th></tr></tfoot></table></div></div>
        <div class="card-footer">@include('partials.save-buttons', ['type' => 'vouchers', 'class' => '', 'draftLabel' => 'Make draft voucher', 'cancel' => null])</div>
    </form>
    @endif
    @if($run->payments->isNotEmpty())
    <div class="card"><div class="card-header"><h5 class="card-title">Payments</h5></div><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Date</th><th>Voucher</th><th>Paid to</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
        <tbody>@foreach($run->payments as $p)<tr><td class="text-nowrap">{{ $p->voucher->voucher_date->format('d M Y') }}</td><td>@can('vouchers.index')<a href="{{ route('vouchers.show', $p->voucher) }}">{{ $p->voucher->number }}</a>@else{{ $p->voucher->number }}@endcan</td><td>{{ $p->voucher->paid_to }}</td><td><x-status-chip :status="$p->voucher->doc_status" /></td><td class="text-end">@money($p->voucher->total)</td></tr>@endforeach</tbody>
    </table></div></div></div>
    @endif
    @php [$ready, $not] = collect($candidates)->partition(fn ($c) => $c['problem'] === null); $inHere = $run->lines->pluck('employee_id')->flip(); @endphp
    @if($edit && $ready->isNotEmpty())
    <form method="POST" action="{{ route('payroll.employees.add', $run) }}" class="card" data-once>
        @csrf
        <div class="card-header"><h5 class="card-title">Add an employee</h5></div>
        <div class="card-body"><div class="row">
            <x-ts.field name="employee_ids[]" id="add_employee" type="select" :options="$ready->mapWithKeys(fn ($c) => [$c['employee']->id => $c['employee']->employee_name])" empty="— Choose —" required aria-label="Employee" />
            <div class="col-md-2 mb-3"><button class="btn btn-light-brand w-100">Add</button></div>
        </div></div>
    </form>
    @endif
    @include('payroll._left-out', ['not' => $not->reject(fn ($c) => isset($inHere[$c['employee']->id]))])
</x-ts.page>
@endsection
