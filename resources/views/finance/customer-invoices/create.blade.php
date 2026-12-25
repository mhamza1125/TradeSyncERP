@extends('index')
@section('title', 'New invoice - TradeSyncERP')
@section('content')
<x-ts.page title="New invoice" :crumbs="['Customer invoices' => route('customer-invoices.index'), 'New']">
    <form method="POST" action="{{ route('customer-invoices.store') }}" data-once>
        @csrf
        @include('finance.customer-invoices._form', ['customerInvoice' => null])
    </form>
</x-ts.page>
@endsection
