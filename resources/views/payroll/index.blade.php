@extends('index')
@section('title', 'Payroll - TradeSyncERP')
@section('content')
<x-ts.page title="Payroll" :crumbs="['HR & payroll', 'Payroll']">
    <x-slot:actions>
        @can('payroll.create')<a class="btn btn-primary" href="{{ route('payroll.create') }}"><i class="feather-plus me-2"></i>New payroll</a>@endcan
        @can('salary.index')<a class="btn btn-light-brand" href="{{ route('salary.index') }}">Old salary sheets</a>@endcan
    </x-slot:actions>
    <x-slot:filters>
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="month" type="month" :value="request('month')" col="col-md-3" aria-label="Month" />
        <x-ts.field name="status" type="select" :options="array_combine($s = ['Draft', 'Approved', 'Posted', 'Cancelled', 'Reversed'], $s)" empty="All statuses" :value="request('status')" col="col-md-3" aria-label="Status" />
        <div class="col-md-2 mb-3"><button class="btn btn-light-brand w-100">Filter</button></div>
    </div></div></form>
    </x-slot:filters>
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Month</th><th>Payroll</th><th class="text-end">Employees</th><th>Status</th><th class="text-end">Earnings</th><th class="text-end">Deductions</th><th class="text-end">Net pay</th><th class="text-end">Still to pay</th></tr></thead>
        <tbody>
        @forelse($runs as $run)
            <tr><td class="text-nowrap">{{ $run->monthName() }}</td><td class="text-nowrap"><a href="{{ route('payroll.show', $run) }}">{{ $run->number }}</a>@if($run->note)<div class="text-muted fs-12">{{ $run->note }}</div>@endif</td><td class="text-end">{{ $run->lines_count }}</td>
                <td><x-status-chip :status="$run->doc_status" /></td><td class="text-end">@money($run->earnings)</td><td class="text-end">@money($run->deductions)</td><td class="text-end">@money($run->net)</td>
                <td class="text-end">@if(isset($left[$run->id])) @money(\App\Services\Accounting\Money::sub($run->net, ...$left[$run->id]->pluck('paid')->all())) @else — @endif</td></tr>
        @empty <x-ts.empty :cols="8" text="No payroll yet. Start with New payroll." />
        @endforelse
        </tbody>
    </table></div></div>@if($runs->hasPages())<div class="card-footer">{{ $runs->links() }}</div>@endif</div>
</x-ts.page>
@endsection
