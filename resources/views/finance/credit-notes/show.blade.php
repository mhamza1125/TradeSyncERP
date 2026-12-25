@extends('index')
@section('title', $note->number.' - TradeSyncERP')
@section('content')
<x-ts.page :title="$note->number" :crumbs="['Credit notes' => route('credit-notes.index'), $note->number]">
    <x-slot:actions>
        <a class="btn btn-light-brand" href="{{ route('credit-notes.print', $note) }}" target="_blank"><i class="feather-printer me-2"></i>Print</a>
        @include('partials.document-actions', ['doc' => $note, 'type' => 'credit-notes'])
    </x-slot:actions>
    @include('partials.document-status', ['doc' => $note])
    <div class="card"><div class="card-body"><div class="row g-3">
        <div class="col-6 col-md-3"><span class="text-muted d-block">Invoice</span><a href="{{ route('customer-invoices.show', $note->invoice) }}">{{ $note->invoice->invoice_number }}</a></div>
        <div class="col-6 col-md-3"><span class="text-muted d-block">Customer</span>{{ $note->invoice->customer?->display_name }}</div>
        <div class="col-6 col-md-3"><span class="text-muted d-block">Date</span>{{ $note->credit_date->format('d M Y') }}</div>
        <div class="col-6 col-md-3"><span class="text-muted d-block">Amount</span>{{ $note->invoice->currency }} @money($note->amount)@if($note->tax_amount > 0) (tax @money($note->tax_amount))@endif</div>
        <div class="col-6 col-md-3"><span class="text-muted d-block">Reduces</span>{{ $note->ledgerAccount->label }}</div>
        <div class="col-md-9"><span class="text-muted d-block">Reason</span>{{ $note->reason }}</div>
    </div></div></div>
</x-ts.page>
@endsection
