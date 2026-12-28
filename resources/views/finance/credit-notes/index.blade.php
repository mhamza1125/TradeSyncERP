@extends('index')
@section('title', 'Credit notes - TradeSyncERP')
@section('content')
<x-ts.page title="Credit notes" :crumbs="['Sales', 'Credit notes']">
    <x-slot:filters>
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="search" :value="request('search')" placeholder="Credit note or invoice number" col="col-md-6" aria-label="Search" />
        <x-ts.field name="status" type="select" :options="array_combine($s = ['Draft', 'Approved', 'Posted', 'Cancelled', 'Reversed'], $s)" empty="All statuses" :value="request('status')" col="col-md-4" aria-label="Status" />
        <div class="col-md-2 mb-3"><button class="btn btn-primary w-100">Filter</button></div>
    </div></div></form>
    </x-slot:filters>
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Date</th><th>Number</th><th>Invoice</th><th>Customer</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
        @forelse($notes as $n)<tr><td>{{ $n->credit_date->format('d M Y') }}</td><td><a href="{{ route('credit-notes.show', $n) }}">{{ $n->number }}</a></td><td>{{ $n->invoice->invoice_number }}</td><td>{{ $n->invoice->customer?->display_name }}</td><td><x-status-chip :status="$n->doc_status" /></td><td class="text-end">{{ $n->invoice->currency }} @money($n->amount)</td></tr>
        @empty <x-ts.empty :cols="6" text="No credit notes. Open an issued invoice to make one." />
        @endforelse
        </tbody>
    </table></div></div>@if($notes->hasPages())<div class="card-footer">{{ $notes->links() }}</div>@endif</div>
</x-ts.page>
@endsection
