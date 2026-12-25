@extends('index')
@section('title', $bill->number.' - TradeSyncERP')
@section('content')
<x-ts.page :title="$bill->number" :crumbs="['Supplier bills' => route('supplier-bills.index'), $bill->number]">
    <x-slot:actions>
        @if($bill->isPosted() && $bill->amount_due > 0 && auth()->user()->can('supplier-payments.create'))<a class="btn btn-primary" href="{{ route('supplier-payments.create', ['party_id' => $bill->supplier_id, 'currency' => $bill->currency_code, 'document_id' => $bill->id]) }}">Pay</a>@endif
        @if($bill->isDraft() && auth()->user()->can('supplier-bills.edit'))<a class="btn btn-light-brand" href="{{ route('supplier-bills.edit', $bill) }}">Edit</a>@endif
        @include('partials.document-actions', ['doc' => $bill, 'type' => 'supplier-bills'])
    </x-slot:actions>
    @include('partials.document-status', ['doc' => $bill])
    <div class="card"><div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-6 col-md-3"><span class="text-muted d-block">Supplier</span>{{ $bill->supplier?->name }}</div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Payment status</span><x-status-chip :status="$bill->status" /></div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Bill date</span>{{ $bill->bill_date->format('d M Y') }}{{ $bill->is_opening ? ' (opening)' : '' }}</div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Due date</span>{{ $bill->due_date?->format('d M Y') ?? '—' }}</div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Supplier's number</span>{{ $bill->supplier_reference ?? '—' }}</div>
            @if($bill->purchaseOrder)<div class="col-6 col-md-3"><span class="text-muted d-block">Purchase order</span><a href="{{ route('purchase-orders.show', $bill->purchaseOrder) }}">{{ $bill->purchaseOrder->po_number }}</a></div>@endif
            @if($bill->currency_code !== 'PKR')<div class="col-6 col-md-3"><span class="text-muted d-block">Exchange rate</span>{{ rtrim(rtrim($bill->exchange_rate, '0'), '.') }} (PKR @money($bill->base_total))</div>@endif
        </div>
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Account</th><th>Description</th><th class="text-end">Amount ({{ $bill->currency_code }})</th></tr></thead>
            <tbody>@foreach($bill->lines as $l)<tr><td>{{ $l->ledgerAccount->label }}</td><td>{{ $l->description ?? '—' }}</td><td class="text-end">@money($l->amount)</td></tr>@endforeach</tbody>
            <tfoot>
                <tr class="fw-bold"><td colspan="2" class="text-end">Total</td><td class="text-end">@money($bill->total_amount)</td></tr>
                <tr><td colspan="2" class="text-end">Paid</td><td class="text-end">@money($bill->amount_paid)</td></tr>
                <tr class="fw-bold"><td colspan="2" class="text-end">Still owed</td><td class="text-end">@money($bill->amount_due)</td></tr>
            </tfoot>
        </table></div>
        @if($bill->remarks)<p class="mt-3 mb-0"><span class="text-muted">Remarks:</span> {{ $bill->remarks }}</p>@endif
    </div></div>
    @if($settlements->isNotEmpty())
    <div class="card"><div class="card-header"><h5 class="card-title">Payments</h5></div><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Date</th><th>Voucher</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
        <tbody>@foreach($settlements as $a)<tr><td>{{ $a->settlement->settle_date->format('d M Y') }}</td><td><a href="{{ route('settlements.show', $a->settlement) }}">{{ $a->settlement->voucher->number }}</a></td><td><x-status-chip :status="$a->settlement->voucher->doc_status" /></td><td class="text-end">@money($a->amount)</td></tr>@endforeach</tbody>
    </table></div></div></div>
    @endif
    @include('partials.attachment-panel', ['attachEntity' => $bill, 'attachEntityType' => 'supplier-bills', 'attachCardClass' => 'mb-4'])
</x-ts.page>
@endsection
