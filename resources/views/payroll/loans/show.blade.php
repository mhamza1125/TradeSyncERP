@extends('index')
@section('title', $loan->number.' - TradeSyncERP')
@section('content')
@php use App\Services\Accounting\Money; $may = auth()->user()->can('employee-loans.create'); $open = Money::isPositive($balance); $running = '0.00'; @endphp
<x-ts.page :title="$loan->title().' '.$loan->number" :crumbs="['Loans and advances' => route('employee-loans.index'), $loan->number]">
    <x-slot:actions>
        @can('vouchers.index')<a class="btn btn-light-brand" href="{{ route('vouchers.show', $loan->voucher) }}">Open voucher</a>@endcan
        @include('partials.document-actions', ['doc' => $loan->voucher, 'type' => 'vouchers'])
    </x-slot:actions>
    @include('partials.document-status', ['doc' => $loan->voucher])
    <div class="card"><div class="card-body"><div class="row g-3">
        @foreach(array_filter(['Employee' => $loan->employee->employee_name, 'Date' => $loan->loan_date->format('d M Y'), 'Amount' => Money::format($loan->amount), 'Per month' => Money::format($loan->installment), 'Balance' => Money::format($balance), 'Paid from' => $loan->is_opening ? 'Opening balance' : $loan->account?->account_name, 'Reason' => $loan->reason]) as $label => $value)
        <div class="col-6 col-md-3"><span class="text-muted d-block">{{ $label }}</span>{{ $value }}</div>
        @endforeach
    </div></div></div>
    <div class="row">
        <div class="col-xxl-7"><div class="card"><div class="card-header"><h5 class="card-title">Ledger</h5></div><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Date</th><th>Document</th><th>What</th><th class="text-end">Given</th><th class="text-end">Recovered</th><th class="text-end">Balance</th></tr></thead><tbody>
            @forelse($movements as $m)
                @php $running = Money::add($running, $m->amount); @endphp
                <tr><td class="text-nowrap">{{ date('d M Y', strtotime($m->date)) }}</td><td class="text-nowrap">{{ $m->document }}</td><td>{{ $m->what }}</td><td class="text-end">{{ Money::isPositive($m->amount) ? Money::format($m->amount) : '' }}</td><td class="text-end">{{ Money::isNegative($m->amount) ? Money::format(Money::neg($m->amount)) : '' }}</td><td class="text-end">@money($running)</td></tr>
            @empty <x-ts.empty :cols="6" text="Nothing is posted yet." />
            @endforelse
        </tbody></table></div></div></div></div>
        <div class="col-xxl-5"><div class="card"><div class="card-header"><h5 class="card-title">Schedule</h5></div><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Month</th><th class="text-end">Amount</th><th></th></tr></thead><tbody>
            @foreach($loan->installments as $i)
                <tr><td>{{ date('M Y', strtotime($i->month.'-01')) }}</td><td class="text-end">@money($i->amount)</td>
                    <td class="text-end">@if($i->skip_reason !== null)<span class="text-muted" title="{{ $i->skip_reason }}">Skipped: {{ $i->skip_reason }}</span>@elseif($may && $open && $i->month >= substr($today, 0, 7))<button type="button" class="btn btn-sm btn-light-brand" data-reason-action="{{ route('employee-loans.skip', $i) }}" data-reason-title="Skip {{ date('F Y', strtotime($i->month.'-01')) }}" data-reason-help="This instalment moves to the end of the schedule.">Skip</button>@endif</td></tr>
            @endforeach
        </tbody></table></div></div><div class="card-footer text-muted fs-12">Payroll takes what is scheduled up to its month and not yet recovered, never more than the balance.</div></div></div>
    </div>
    @if($may && $open)
    <form method="POST" action="{{ route('employee-loans.repay', $loan) }}" class="card" data-once>
        @csrf
        <div class="card-header"><h5 class="card-title">Pay back early or write off</h5></div>
        <div class="card-body"><div class="row">
            <x-ts.field name="kind" label="What" type="select" :options="['repayment' => 'The employee pays back', 'write_off' => 'Write off: it will not be paid']" required data-native col="col-md-4 col-lg-3" />
            <x-ts.field name="repay_date" label="Date" type="date" :value="$today" :max="$today" required col="col-6 col-md-4 col-lg-2" />
            <x-ts.field name="amount" label="Amount" type="money" :value="$balance" required col="col-6 col-md-4 col-lg-2" />
            <x-ts.field name="account_id" label="Received in" type="select" :options="$accounts" empty="— Choose —" col="col-md-5" help="Not needed for a write-off." />
            <x-ts.field name="reason" label="Reason" maxlength="500" col="col-md-7 col-lg-12" help="Needed for a write-off." />
        </div></div>
        <div class="card-footer">@include('partials.save-buttons', ['type' => 'vouchers', 'class' => '', 'draftLabel' => 'Make draft voucher', 'cancel' => null])</div>
    </form>
    @endif
    @if($loan->repayments->isNotEmpty())
    <div class="card"><div class="card-header"><h5 class="card-title">Repayments and write-offs</h5></div><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0"><tbody>
        @foreach($loan->repayments as $r)<tr><td>{{ $r->repay_date->format('d M Y') }}</td><td>@can('vouchers.index')<a href="{{ route('vouchers.show', $r->voucher) }}">{{ $r->voucher->number }}</a>@else{{ $r->voucher->number }}@endcan</td><td>{{ $r->kind === 'write_off' ? 'Written off' : 'Paid back' }}{{ $r->reason ? ': '.$r->reason : '' }}</td><td><x-status-chip :status="$r->voucher->doc_status" /></td><td class="text-end">@money($r->amount)</td></tr>@endforeach
    </tbody></table></div></div></div>
    @endif
</x-ts.page>
@endsection
