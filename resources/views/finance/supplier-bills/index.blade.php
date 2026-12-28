@extends('index')
@section('title', 'Supplier bills - TradeSyncERP')
@section('content')
<x-ts.page title="Supplier bills" :crumbs="['Purchases', 'Supplier bills']">
    <x-slot:actions>@can('supplier-bills.create')<a class="btn btn-primary" href="{{ route('supplier-bills.create') }}"><i class="feather-plus me-2"></i>New bill</a>@endcan</x-slot:actions>
    <x-slot:filters>
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="search" :value="request('search')" placeholder="Our number or the supplier's" col="col-md-3" aria-label="Search" />
        <x-ts.field name="supplier_id" type="select" :options="$suppliers" empty="All suppliers" :value="request('supplier_id')" col="col-md-3" aria-label="Supplier" />
        <x-ts.field name="status" type="select" :options="array_combine($s = ['Draft', 'Unpaid', 'Partial', 'Paid', 'Cancelled'], $s)" empty="All statuses" :value="request('status')" col="col-md-2" aria-label="Status" />
        <x-ts.field name="from_date" type="date" :value="request('from_date')" col="col-6 col-md-2" aria-label="From" />
        <x-ts.field name="to_date" type="date" :value="request('to_date')" col="col-6 col-md-2" aria-label="To" />
        <div class="col-md-2 mb-3"><button class="btn btn-primary w-100">Filter</button></div>
    </div></div></form>
    </x-slot:filters>
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Date</th><th>Number</th><th>Supplier</th><th>Supplier's number</th><th>Due</th><th>Status</th><th class="text-end">Total</th><th class="text-end">Still owed</th></tr></thead>
        <tbody>
        @forelse($bills as $b)<tr><td class="text-nowrap">{{ $b->bill_date->format('d M Y') }}</td><td class="text-nowrap"><a href="{{ route('supplier-bills.show', $b) }}">{{ $b->number }}</a></td><td>{{ $b->supplier?->name }}</td><td>{{ $b->supplier_reference ?? '—' }}</td><td class="text-nowrap">{{ $b->due_date?->format('d M Y') ?? '—' }}</td><td><x-status-chip :status="$b->status" /></td><td class="text-end text-nowrap">{{ $b->currency_code }} @money($b->total_amount)</td><td class="text-end">@money($b->amount_due)</td></tr>
        @empty <x-ts.empty :cols="8" text="No bills found." />
        @endforelse
        </tbody>
    </table></div></div>@if($bills->hasPages())<div class="card-footer">{{ $bills->links() }}</div>@endif</div>
</x-ts.page>
@endsection
