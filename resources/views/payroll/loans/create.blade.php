@extends('index')
@php $loan = old('kind', $kind) === 'loan'; $title = $loan ? 'New employee loan' : 'New salary advance'; @endphp
@section('title', $title.' - TradeSyncERP')
@section('content')
<x-ts.page :title="$title" :crumbs="['Loans and advances' => route('employee-loans.index'), 'New']">
    <form method="POST" action="{{ route('employee-loans.store') }}" class="card" data-once>
        @csrf<input type="hidden" name="kind" value="{{ $loan ? 'loan' : 'advance' }}">
        <div class="card-body"><div class="row">
            <x-ts.field name="employee_id" label="Employee" type="select" :options="$employees" empty="— Choose —" required col="col-md-4 col-lg-3" />
            <x-ts.field name="loan_date" label="Date paid" type="date" :value="$today" :max="$today" required col="col-6 col-md-3 col-lg-2" />
            <x-ts.field name="account_id" label="Pay from" type="select" :options="$accounts" empty="— Choose —" col="col-md-5 col-lg-3" />
            <x-ts.field name="amount" label="Amount (PKR)" type="money" required col="col-6 col-md-4 col-lg-2" />
            <x-ts.field name="installment" label="Take from salary each month" type="money" required col="col-6 col-md-4 col-lg-2" :help="$loan ? null : 'Enter the full amount to take it all from the next salary.'" />
            <x-ts.field name="first_month" label="First month" type="month" :value="substr($today, 0, 7)" required col="col-6 col-md-4 col-lg-2" />
            <x-ts.field name="cheque_no" label="Cheque or reference" maxlength="100" col="col-6 col-md-4 col-lg-2" />
            <x-ts.field name="cheque_date" label="Cheque date" type="date" col="col-6 col-md-4 col-lg-2" />
            <x-ts.field name="reason" label="Reason" maxlength="500" col="col-md-4 col-lg-6" />
            <x-ts.field name="is_opening" type="check" label="Already owed before these books began: no money is paid out now" col="col-12" />
        </div></div>
        <div class="card-footer">@include('partials.save-buttons', ['type' => 'vouchers', 'class' => '', 'cancel' => route('employee-loans.index')])</div>
    </form>
</x-ts.page>
@endsection
