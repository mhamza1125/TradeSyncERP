@extends('index')
@section('title', 'Credit note - TradeSyncERP')
@section('content')
<x-ts.page title="Credit note" :crumbs="[$invoice->invoice_number => route('customer-invoices.show', $invoice), 'Credit note']">
    <form method="POST" action="{{ route('credit-notes.store', $invoice) }}" data-once>
        @csrf
        <div class="card"><div class="card-body">
            <p class="text-muted">Invoice {{ $invoice->invoice_number }} for {{ $invoice->customer?->display_name }}. Still owed: <strong class="text-dark">{{ $invoice->currency }} @money($invoice->amount_due)</strong></p>
            <div class="row">
                <x-ts.field name="credit_date" type="date" label="Date" :value="$today" required col="col-6 col-md-3" />
                <x-ts.field name="amount" type="money" :label="'Amount, including tax ('.$invoice->currency.')'" required col="col-6 col-md-3" />
                @if($invoice->tax_amount > 0)<x-ts.field name="tax_amount" type="money" label="Of which tax" col="col-md-2" />@endif
                <x-ts.field name="ledger_account_id" type="select" label="Reduces" :options="$accounts" :value="$income" required col="col-md-4" help="Income for a price change; bad debts for money that will never come." />
                <x-ts.field name="reason" type="textarea" label="Reason" required col="col-12" maxlength="500" />
            </div>
        </div></div>
        <div class="d-flex gap-2"><button class="btn btn-primary">Save as draft</button><a class="btn btn-light-brand" href="{{ route('customer-invoices.show', $invoice) }}">Cancel</a></div>
    </form>
</x-ts.page>
@endsection
