@extends('index')
@section('title', 'Edit '.$customerInvoice->invoice_number.' - TradeSyncERP')
@section('content')
<x-ts.page :title="'Edit '.$customerInvoice->invoice_number" :crumbs="['Customer invoices' => route('customer-invoices.index'), 'Edit']">
    <form method="POST" action="{{ route('customer-invoices.update', $customerInvoice) }}" data-once>
        @csrf @method('PUT')
        @include('finance.customer-invoices._form')
    </form>
    @include('partials.attachment-panel', ['attachEntity' => $customerInvoice, 'attachEntityType' => 'customer-invoices', 'attachCardClass' => 'mb-4'])
</x-ts.page>
@endsection
