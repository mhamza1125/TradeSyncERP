@extends('index')
@section('title', $line->employee->employee_name.' '.$run->number.' - TradeSyncERP')
@section('content')
@php
    use App\Services\Accounting\Money;
    $others = $line->components->where('kind', 'other');
    $rows = old('others', $others->map(fn ($p) => ['label' => $p->label, 'amount' => $p->entered, 'reason' => $p->reason])->values()->all());
@endphp
<x-ts.page :title="$line->employee->employee_name" :crumbs="['Payroll' => route('payroll.index'), $run->number => route('payroll.show', $run), $line->employee->employee_name]">
    <x-slot:actions><a class="btn btn-light-brand" target="_blank" href="{{ route('payroll.payslips', ['run' => $run, 'line' => $line->id]) }}"><i class="feather-printer me-2"></i>Payslip</a></x-slot:actions>
    <div class="card"><div class="card-body"><div class="row g-3">
        @foreach(array_filter([
            'Month' => $run->monthName(), 'Status' => $run->doc_status, 'Basic salary per month' => Money::format($line->monthly_basic),
            'Days employed' => "{$line->employed_days} of {$line->month_days}", 'Daily rate' => number_format($line->daily_rate, 2), 'Hourly rate' => number_format($line->hourly_rate, 2),
            'Attendance' => ['daily' => 'Entered daily', 'summary' => 'Monthly summary'][$line->attendance] ?? 'Not entered: paid as always present',
            'Absent' => $line->absent_days > 0 ? (float) $line->absent_days.' days' : null, 'Unpaid leave' => $line->unpaid_leave_days > 0 ? (float) $line->unpaid_leave_days.' days' : null, 'Paid leave' => $line->paid_leave_days > 0 ? (float) $line->paid_leave_days.' days' : null,
            'Late' => $line->late_minutes ? "{$line->late_minutes} minutes".($line->late_count ? ", {$line->late_count} times" : '') : null, 'Overtime' => $line->overtime_minutes ? "{$line->overtime_minutes} minutes" : null,
        ]) as $label => $value)
        <div class="col-6 col-md-3"><span class="text-muted d-block">{{ $label }}</span>{{ $value }}</div>
        @endforeach
    </div></div></div>
    <form method="POST" action="{{ route('payroll.lines.update', $line) }}" class="card" data-once>
        @csrf @method('PUT')
        <div class="card-header"><h5 class="card-title">Pay</h5>@if($mayEdit)<span class="text-muted fs-12">Type a value to use it instead of the calculated one, with a reason. Empty it to go back.</span>@endif</div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Item</th><th class="text-end">Calculated</th><th style="min-width:130px" class="text-end">Entered</th><th style="min-width:180px">Reason</th><th class="text-end">Paid or taken</th></tr></thead>
            <tbody>
            @foreach($line->components->where('kind', '<>', 'other') as $p)
                <tr><td>{{ $p->isEarning() ? '' : 'Less: ' }}{{ $p->label }}</td><td class="text-end">@money($p->calculated)</td>
                @if($mayEdit && $p->kind !== 'brought_forward')
                    <td><input type="number" step="0.01" min="0" name="values[{{ $p->id }}][entered]" value="{{ old("values.{$p->id}.entered", $p->entered) }}" class="form-control text-end" aria-label="{{ $p->label }}, entered">@error("values.{$p->id}.entered")<div class="text-danger fs-12">{{ $message }}</div>@enderror</td>
                    <td><input name="values[{{ $p->id }}][reason]" value="{{ old("values.{$p->id}.reason", $p->reason) }}" class="form-control" maxlength="500" aria-label="{{ $p->label }}, reason">@error("values.{$p->id}.reason")<div class="text-danger fs-12">{{ $message }}</div>@enderror</td>
                @else
                    <td class="text-end">{{ $p->entered === null ? '—' : Money::format($p->entered) }}</td><td class="text-wrap">{{ $p->reason ?? '—' }}</td>
                @endif
                <td class="text-end">@money($p->amount)</td></tr>
            @endforeach
            @if(! $mayEdit) @foreach($others as $p)<tr><td>Less: {{ $p->label }}</td><td class="text-end">—</td><td class="text-end">@money($p->entered)</td><td class="text-wrap">{{ $p->reason ?? '—' }}</td><td class="text-end">@money($p->amount)</td></tr>@endforeach @endif
            </tbody>
            <tfoot>
                <tr><th colspan="4">Net pay</th><th class="text-end">@money($line->net)</th></tr>
                @if(Money::isPositive($line->carried_forward))<tr><td colspan="4">Deductions the pay could not cover, carried to the next month</td><td class="text-end">@money($line->carried_forward)</td></tr>@endif
            </tfoot>
        </table></div></div>
        @if($mayEdit)
        <div class="card-body">
            <h6>Other deductions</h6>
            <table class="table" id="otherRows" data-lines data-next="{{ count($rows) }}">
                <thead><tr><th>What for</th><th style="width:150px">Amount</th><th>Note</th><th></th></tr></thead>
                <tbody>@foreach($rows as $i => $row) @include('payroll._other-row', ['i' => $i, 'row' => $row]) @endforeach</tbody>
                <template data-row>@include('payroll._other-row', ['i' => '__i__', 'row' => []])</template>
            </table>
            @foreach($errors->get('others.*') as $messages)<div class="text-danger mb-2">{{ $messages[0] }}</div>@endforeach
            <button type="button" class="btn btn-sm btn-light-brand" data-add-row="#otherRows">Add a deduction</button>
        </div>
        <div class="card-footer"><button class="btn btn-primary">Save and recalculate</button></div>
        @endif
    </form>
</x-ts.page>
@endsection
