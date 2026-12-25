@extends('index')
@section('title', $customerInvoice->invoice_number.' - TradeSyncERP')
@section('content')
@php $inv = $customerInvoice; $open = $inv->isPosted() && $inv->amount_due > 0; @endphp
<x-ts.page :title="$inv->invoice_number" :crumbs="['Customer invoices' => route('customer-invoices.index'), 'Invoice']">
    <x-slot:actions>
        <a href="{{ route('customer-invoices.export-pdf', $inv) }}" class="btn btn-light-brand" target="_blank"><i class="feather-download me-2"></i>PDF</a>
        @if($open)
            @can('customer-payments.create')<a href="{{ route('receipts.create', ['party_id' => $inv->customer_id, 'currency' => $inv->currency, 'document_id' => $inv->id]) }}" class="btn btn-primary">Receive payment</a>@endcan
            @can('credit-notes.create')<a href="{{ route('credit-notes.create', $inv) }}" class="btn btn-light-brand">Credit note</a>@endcan
        @endif
        @if($inv->isDraft() && auth()->user()->can('customer-invoices.edit'))<a href="{{ route('customer-invoices.edit', $inv) }}" class="btn btn-light-brand">Edit</a>@endif
        @if(! $inv->isLegacy()) @include('partials.document-actions', ['doc' => $inv, 'type' => 'customer-invoices']) @endif
    </x-slot:actions>
    @if($inv->isLegacy())
        <div class="alert alert-info">This invoice was made before double-entry and has not been converted yet, so it can only be read.</div>
    @else
        @include('partials.document-status', ['doc' => $inv])
    @endif
    <div class="card"><div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-6 col-md-3"><span class="text-muted d-block">Customer</span>{{ $inv->customer?->display_name ?? 'Deleted customer' }}</div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Payment status</span><x-status-chip :status="$inv->display_status" /></div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Invoice date</span>{{ $inv->invoice_date->format('d M Y') }}{{ $inv->is_opening ? ' (opening)' : '' }}</div>
            <div class="col-6 col-md-3"><span class="text-muted d-block">Due date</span>{{ $inv->due_date?->format('d M Y') ?? '—' }}</div>
            @if($inv->currency !== 'PKR' && $inv->exchange_rate)<div class="col-6 col-md-3"><span class="text-muted d-block">Exchange rate</span>{{ rtrim(rtrim($inv->exchange_rate, '0'), '.') }} (PKR @money($inv->base_total))</div>@endif
            @if($inv->bank)<div class="col-6 col-md-3"><span class="text-muted d-block">Bank on the invoice</span>{{ $inv->bank->bank_name }}</div>@endif
        </div>
        <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>#</th><th>Factory</th><th>Inspection type</th><th>PO / invoice no.</th><th>Date</th><th class="text-end">Amount ({{ $inv->currency }})</th></tr></thead>
            <tbody>
            @foreach($inv->items as $i => $item)
                <tr><td>{{ $i + 1 }}</td><td>{{ $item->is_fixed_charge ? 'Fixed charge' : ($item->supplier?->name ?? '—') }}</td><td>{{ $item->inspectionType?->name ?? '—' }}</td>
                    <td>{{ $item->po_invoice_no ?? '—' }}</td><td>{{ $item->item_date?->format('d M Y') ?? '—' }}</td><td class="text-end">@money($item->amount)</td></tr>
            @endforeach
            </tbody>
            <tfoot>
                @foreach(array_filter(['Subtotal' => $inv->subtotal, 'Tax' => $inv->tax_amount, 'Less discount' => $inv->discount_amount], fn ($v, $k) => $k === 'Subtotal' || $v > 0, ARRAY_FILTER_USE_BOTH) as $label => $value)
                <tr><td colspan="5" class="text-end">{{ $label }}</td><td class="text-end">@money($value)</td></tr>
                @endforeach
                <tr class="fw-bold"><td colspan="5" class="text-end">Total</td><td class="text-end">@money($inv->total_amount)</td></tr>
                <tr><td colspan="5" class="text-end">Settled by receipts</td><td class="text-end">@money($inv->amount_paid)</td></tr>
                @if($inv->amount_credited > 0)<tr><td colspan="5" class="text-end">Credit notes</td><td class="text-end">@money($inv->amount_credited)</td></tr>@endif
                <tr class="fw-bold"><td colspan="5" class="text-end">Still owed</td><td class="text-end">@money($inv->amount_due)</td></tr>
            </tfoot>
        </table></div>
        @if($inv->remarks)<p class="mt-3 mb-0"><span class="text-muted">Remarks:</span> {{ $inv->remarks }}</p>@endif
    </div></div>
    @if($settlements->isNotEmpty() || $inv->creditNotes->isNotEmpty())
    <div class="card"><div class="card-header"><h5 class="card-title">Receipts and credit notes</h5></div><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Date</th><th>Document</th><th>Status</th><th class="text-end">Amount ({{ $inv->currency }})</th></tr></thead>
        <tbody>
        @foreach($settlements as $a)
            <tr><td>{{ $a->settlement->settle_date->format('d M Y') }}</td><td><a href="{{ route('settlements.show', $a->settlement) }}">{{ $a->settlement->title() }} {{ $a->settlement->voucher->number }}</a></td><td><x-status-chip :status="$a->settlement->voucher->doc_status" /></td><td class="text-end">@money($a->amount)</td></tr>
        @endforeach
        @foreach($inv->creditNotes as $note)
            <tr><td>{{ $note->credit_date->format('d M Y') }}</td><td><a href="{{ route('credit-notes.show', $note) }}">Credit note {{ $note->number }}</a></td><td><x-status-chip :status="$note->doc_status" /></td><td class="text-end">@money($note->amount)</td></tr>
        @endforeach
        </tbody>
    </table></div></div></div>
    @endif
    @include('partials.attachment-panel', ['attachEntity' => $inv, 'attachEntityType' => 'customer-invoices', 'attachCardClass' => 'mb-4'])
</x-ts.page>
@endsection
