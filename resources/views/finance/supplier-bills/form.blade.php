@extends('index')
@php
    $title = $bill->exists ? 'Edit '.$bill->number : 'New supplier bill';
    $lines = old('lines', $bill->lines->map->only(['ledger_account_id', 'description', 'amount'])->all()
        ?: ($order && ! $bill->exists ? $order->items->map(fn ($i) => ['description' => $i->description, 'amount' => $i->total_amount])->all() : [[]]));
@endphp
@section('title', $title.' - TradeSyncERP')
@section('content')
<x-ts.page :title="$title" :crumbs="['Supplier bills' => route('supplier-bills.index'), $title]">
    <form method="POST" action="{{ $bill->exists ? route('supplier-bills.update', $bill) : route('supplier-bills.store') }}" data-once>
        @csrf @if($bill->exists) @method('PUT') @endif
        <div class="card"><div class="card-body"><div class="row">
            @if($order)<input type="hidden" name="purchase_order_id" value="{{ $order->id }}"><p class="text-muted">From purchase order <a href="{{ route('purchase-orders.show', $order) }}">{{ $order->po_number }}</a>.</p>@endif
            <x-ts.field name="supplier_id" type="select" label="Supplier" :options="$suppliers" empty="— Choose —" :value="$bill->supplier_id" required col="col-md-5 col-lg-4" help="Only suppliers we buy from (set on the supplier)." />
            <x-ts.field name="supplier_reference" label="Supplier's bill number" :value="$bill->supplier_reference" col="col-md-3 col-lg-2" />
            <x-ts.field name="currency_code" type="select" label="Currency" :options="$currencies" :value="$bill->currency_code" required col="col-6 col-md-2" />
            <x-ts.field name="exchange_rate" type="number" step="0.000001" min="0" label="Exchange rate" :value="$bill->currency_code !== $base ? $bill->exchange_rate : null" col="col-6 col-md-2" :help="'Not needed for '.$base.'.'" />
            <x-ts.field name="bill_date" type="date" label="Bill date" :value="$bill->bill_date" required col="col-6 col-md-3 col-lg-2" />
            <x-ts.field name="due_date" type="date" label="Due date" :value="$bill->due_date" col="col-6 col-md-3 col-lg-2" />
            <x-ts.field name="remarks" label="Remarks" :value="$bill->remarks" col="col-md-6" />
            <x-ts.field name="is_opening" type="check" label="Opening bill from before the start date" :value="$bill->is_opening" col="col-md-6 col-lg-4" />
        </div></div></div>
        <div class="card"><div class="card-header"><h5 class="card-title">Lines</h5><button type="button" class="btn btn-sm btn-light-brand" data-add-row="#billLines"><i class="feather-plus me-1"></i>Add line</button></div>
        <div class="card-body p-0">
            @error('lines')<div class="alert alert-danger m-3 mb-0">{{ $message }}</div>@enderror
            <div class="table-responsive"><table class="table mb-0" id="billLines" data-lines data-next="{{ count($lines) }}">
                <thead><tr><th style="min-width:240px">Expense account</th><th style="min-width:220px">Description</th><th style="min-width:140px" class="text-end">Amount</th><th></th></tr></thead>
                <tbody>@foreach(array_values($lines) as $i => $line) @include('finance.supplier-bills._line', ['i' => $i, 'line' => $line]) @endforeach</tbody>
                <tfoot><tr class="fw-bold"><td colspan="2">Total</td><td class="text-end" data-sum="[data-amount]">0.00</td><td></td></tr></tfoot>
                <template data-row>@include('finance.supplier-bills._line', ['i' => '__i__', 'line' => []])</template>
            </table></div>
        </div></div>
        <div class="d-flex gap-2 mb-4"><button class="btn btn-primary">Save as draft</button><a class="btn btn-light-brand" href="{{ $bill->exists ? route('supplier-bills.show', $bill) : route('supplier-bills.index') }}">Cancel</a></div>
    </form>
</x-ts.page>
@endsection
