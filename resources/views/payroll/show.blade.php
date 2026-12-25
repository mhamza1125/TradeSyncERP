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
        <a class="btn btn-light-brand" target="_blank" href="{{ route('payroll.payslips', $run) }}"><i class="feather-printer me-2"></i>Payslips</a>
        @if($edit)<form method="POST" action="{{ route('payroll.recalculate', $run) }}" data-once>@csrf<button class="btn btn-light-brand">Recalculate</button></form>@endif
        @include('partials.document-actions', ['doc' => $run, 'type' => 'payroll'])
    </x-slot:actions>
    @include('partials.document-status', ['doc' => $run])
    @if($run->isDraft() && $noAttendance)
    <div class="alert alert-warning">No attendance was entered for {{ $noAttendance }} {{ $noAttendance === 1 ? 'employee' : 'employees' }}. They are paid as if they were always present. <a href="{{ route('attendance.month', ['month' => $run->month]) }}">Enter attendance</a>, then recalculate.</div>
    @endif
    <div class="card"><div class="card-body"><div class="row g-3">
        @foreach(['Payroll date' => $run->run_date->format('d M Y'), 'Employees' => $run->lines->count(), 'Earnings' => Money::format($run->earnings), 'Deductions' => Money::format($run->deductions), 'Net pay' => Money::format($run->net), 'Note' => $run->note] as $label => $value)
        @if($value !== null)<div class="col-6 col-md-2"><span class="text-muted d-block">{{ $label }}</span><strong>{{ $value }}</strong></div>@endif
        @endforeach
    </div></div></div>
    @if($departments->count() > 1)
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="department_id" type="select" :options="$departments" empty="All departments" :value="request('department_id')" col="col-md-4" aria-label="Department" />
        <div class="col-md-2 mb-3"><button class="btn btn-light-brand w-100">Show</button></div>
    </div></div></form>
    @endif
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Employee</th><th class="text-end">Days</th><th class="text-end">Earnings</th><th class="text-end">Absence, late</th><th class="text-end">Loans, advances</th><th class="text-end">Other</th><th class="text-end">Net pay</th>@if($posted)<th class="text-end">Still to pay</th>@endif @if($edit)<th></th>@endif</tr></thead>
        <tbody>
        @forelse($lines as $line)
            <tr>
                <td><a href="{{ route('payroll.lines.show', $line) }}">{{ $line->employee->employee_name }}</a>
                    @if($line->components->contains(fn ($p) => $p->entered !== null))<span class="ts-chip ts-chip-conditional">Adjusted</span>@endif
                    @if($line->attendance === null)<span class="ts-chip">No attendance</span>@endif
                    @if(Money::isPositive($line->carried_forward))<span class="ts-chip ts-chip-fail">Carried forward @money($line->carried_forward)</span>@endif
                    <div class="text-muted fs-12">{{ $line->department ?: '—' }}</div></td>
                <td class="text-end">{{ $line->employed_days }}</td>
                <td class="text-end">@money($line->earnings)</td><td class="text-end">@money($line->total('absence', 'late'))</td><td class="text-end">@money($line->total('loan', 'advance'))</td><td class="text-end">@money($line->total('other', 'brought_forward'))</td>
                <td class="text-end fw-semibold">@money($line->net)</td>
                @if($posted)<td class="text-end">@money(Money::sub($line->net, $unpaid[$line->id]['paid']))@if(Money::isPositive($unpaid[$line->id]['waiting']))<div class="text-muted fs-12">@money($unpaid[$line->id]['waiting']) waiting</div>@endif</td>@endif
                @if($edit)<td class="text-end"><form method="POST" action="{{ route('payroll.lines.destroy', $line) }}" data-once data-confirm="Remove {{ $line->employee->employee_name }} from this payroll?">@csrf @method('DELETE')<button class="btn btn-sm btn-light-brand">Remove</button></form></td>@endif
            </tr>
        @empty <x-ts.empty :cols="9" text="No employees." />
        @endforelse
        </tbody>
    </table></div></div></div>
    @if($payable->isNotEmpty())
    <form method="POST" action="{{ route('payroll.pay', $run) }}" class="card" data-once>
        @csrf
        <div class="card-header"><h5 class="card-title">Pay salaries</h5><span class="text-muted fs-12">Makes one payment voucher{{ request('department_id') ? ' for this department' : '' }}. Set an amount to 0 to leave someone out.</span></div>
        <div class="card-body pb-0"><div class="row">
            <x-ts.field name="account_id" label="Pay from" type="select" :options="$accounts" empty="— Choose —" required />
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
        <div class="card-footer"><button class="btn btn-primary">Make payment voucher</button></div>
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
        <div class="card-body pb-0"><div class="row">
            <x-ts.field name="employee_ids[]" id="add_employee" type="select" :options="$ready->mapWithKeys(fn ($c) => [$c['employee']->id => $c['employee']->employee_name])" empty="— Choose —" required aria-label="Employee" />
            <div class="col-md-2 mb-3"><button class="btn btn-light-brand w-100">Add</button></div>
        </div></div>
    </form>
    @endif
    @include('payroll._left-out', ['not' => $not->reject(fn ($c) => isset($inHere[$c['employee']->id]))])
</x-ts.page>
@endsection
