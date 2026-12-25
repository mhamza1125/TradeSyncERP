@extends('index')
@php $customer = $side === 'customer'; $prefix = $customer ? 'receipts' : 'supplier-payments'; $title = $customer ? 'Customer receipts' : 'Supplier payments'; @endphp
@section('title', $title.' - TradeSyncERP')
@section('content')
<x-ts.page :title="$title" :crumbs="[$customer ? 'Sales' : 'Purchases', $title]">
    <x-slot:actions>
        @can($customer ? 'customer-payments.create' : 'supplier-payments.create')
        <a class="btn btn-primary" href="{{ route("$prefix.create") }}"><i class="feather-plus me-2"></i>{{ $customer ? 'Receive money' : 'Pay supplier' }}</a>
        <a class="btn btn-light-brand" href="{{ route("$prefix.create", ['kind' => 'apply_advance']) }}">Use an advance</a>
        <a class="btn btn-light-brand" href="{{ route("$prefix.create", ['kind' => 'refund']) }}">Refund an advance</a>
        @endcan
    </x-slot:actions>
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="party_id" type="select" :options="$parties" :empty="$customer ? 'All customers' : 'All suppliers'" :value="request('party_id')" col="col-md-4" aria-label="Name" />
        <x-ts.field name="status" type="select" :options="array_combine($s = ['Draft', 'Approved', 'Posted', 'Cancelled', 'Reversed'], $s)" empty="All statuses" :value="request('status')" col="col-md-2" aria-label="Status" />
        <x-ts.field name="from_date" type="date" :value="request('from_date')" col="col-6 col-md-2" aria-label="From" />
        <x-ts.field name="to_date" type="date" :value="request('to_date')" col="col-6 col-md-2" aria-label="To" />
        <div class="col-md-2 mb-3"><button class="btn btn-primary w-100">Filter</button></div>
    </div></div></form>
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Date</th><th>Voucher</th><th>{{ $customer ? 'Customer' : 'Supplier' }}</th><th>What</th><th>Account</th><th>Status</th><th class="text-end">Amount</th><th class="text-end">Advance</th></tr></thead>
        <tbody>
        @forelse($settlements as $s)
            <tr><td class="text-nowrap">{{ $s->settle_date->format('d M Y') }}</td><td class="text-nowrap"><a href="{{ route('settlements.show', $s) }}">{{ $s->voucher->number }}</a></td><td>{{ $s->partyName() }}</td><td>{{ $s->title() }}</td>
                <td>{{ $s->account?->account_name ?? '—' }}</td><td><x-status-chip :status="$s->voucher->doc_status" /></td><td class="text-end text-nowrap">{{ $s->currency }} @money($s->amount)</td><td class="text-end">@money($s->advance)</td></tr>
        @empty <x-ts.empty :cols="8" text="Nothing recorded yet." />
        @endforelse
        </tbody>
    </table></div></div>@if($settlements->hasPages())<div class="card-footer">{{ $settlements->links() }}</div>@endif</div>
    @if($customer)<p class="text-muted fs-12">Payments recorded before double-entry: <a href="{{ route('customer-payments.index') }}">old payments</a>.</p>@endif
</x-ts.page>
@endsection
