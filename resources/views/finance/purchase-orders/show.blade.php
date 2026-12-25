@extends('index')
@section('title', $purchaseOrder->po_number.' - TradeSyncERP')
@section('content')
@php $po = $purchaseOrder; @endphp
<x-ts.page :title="$po->po_number" :crumbs="['Purchase orders' => route('purchase-orders.index'), $po->po_number]">
    <x-slot:actions>
        <a href="{{ route('purchase-orders.export-pdf', $po) }}" class="btn btn-light-brand" target="_blank"><i class="feather-download me-2"></i>PDF</a>
        @can('purchase-orders.edit')<a href="{{ route('purchase-orders.edit', $po) }}" class="btn btn-light-brand">Edit</a>@endcan
        @if($left > 0 && $po->supplier_id && auth()->user()->can('supplier-bills.create'))<a href="{{ route('supplier-bills.create', ['purchase_order_id' => $po->id]) }}" class="btn btn-primary">Enter supplier bill</a>@endif
    </x-slot:actions>
    <div class="card"><div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-6 col-md-3"><span class="text-muted d-block">Supplier</span>{{ $po->supplier?->name ?? 'Not set. Edit the order to choose one.' }}</div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Date</span>{{ $po->po_date->format('d M Y') }}</div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Status</span><x-status-chip :status="$status" /></div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Billed</span>@money($billed), @money($left) left</div>
            @if($po->remarks)<div class="col-12"><span class="text-muted d-block">Remarks</span>{{ $po->remarks }}</div>@endif
        </div>
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>#</th><th>Description</th><th class="text-end">Quantity</th><th class="text-end">Unit price</th><th class="text-end">Total</th></tr></thead>
            <tbody>@foreach($po->items as $i => $item)<tr><td>{{ $i + 1 }}</td><td>{{ $item->description }}</td><td class="text-end">@money($item->quantity)</td><td class="text-end">@money($item->unit_price)</td><td class="text-end">@money($item->total_amount)</td></tr>@endforeach</tbody>
            <tfoot><tr class="fw-bold"><td colspan="4" class="text-end">Total</td><td class="text-end">@money($po->total_amount)</td></tr></tfoot>
        </table></div>
    </div></div>
    @if($po->bills->isNotEmpty() || $po->expenses->isNotEmpty())
    <div class="card"><div class="card-header"><h5 class="card-title">Bills</h5></div><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Date</th><th>Document</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
        <tbody>
        @foreach($po->bills as $b)<tr><td>{{ $b->bill_date->format('d M Y') }}</td><td>@can('supplier-bills.index')<a href="{{ route('supplier-bills.show', $b) }}">{{ $b->number }}</a>@else{{ $b->number }}@endcan</td><td><x-status-chip :status="$b->status" /></td><td class="text-end">@money($b->total_amount)</td></tr>@endforeach
        @foreach($po->expenses as $e)<tr><td>{{ $e->expense_date->format('d M Y') }}</td><td>Old payment from {{ $e->account?->account_name ?? '—' }}</td><td><x-status-chip :status="$e->voided_at ? 'Voided' : 'Paid'" /></td><td class="text-end">@money($e->amount)</td></tr>@endforeach
        </tbody>
    </table></div></div></div>
    @endif
    @include('partials.attachment-panel', ['attachEntity' => $po, 'attachEntityType' => 'purchase-orders', 'attachCardClass' => 'mb-4'])
</x-ts.page>
@endsection
