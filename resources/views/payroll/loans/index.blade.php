@extends('index')
@section('title', 'Loans and advances - TradeSyncERP')
@section('content')
<x-ts.page title="Loans and advances" :crumbs="['HR & payroll', 'Loans and advances']">
    <x-slot:actions>@can('employee-loans.create')<a class="btn btn-primary" href="{{ route('employee-loans.create') }}"><i class="feather-plus me-2"></i>New loan</a><a class="btn btn-light-brand" href="{{ route('employee-loans.create', ['kind' => 'advance']) }}">New salary advance</a>@endcan</x-slot:actions>
    <x-slot:filters>
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="employee_id" type="select" :options="$employees" empty="All employees" :value="request('employee_id')" aria-label="Employee" />
        <x-ts.field name="kind" type="select" :options="['loan' => 'Loans', 'advance' => 'Salary advances']" empty="Loans and advances" :value="request('kind')" col="col-md-3" aria-label="Kind" />
        <x-ts.field name="open" type="check" label="Only with a balance" :value="request('open')" col="col-md-2" />
        <div class="col-md-2 mb-3"><button class="btn btn-light-brand w-100">Filter</button></div>
    </div></div></form>
    </x-slot:filters>
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table table-hover mb-0">
        <thead><tr><th>Date</th><th>Number</th><th>Employee</th><th>Kind</th><th>Voucher</th><th class="text-end">Amount</th><th class="text-end">Per month</th><th class="text-end">Balance</th></tr></thead>
        <tbody>
        @forelse($loans as $loan)
            <tr><td class="text-nowrap">{{ $loan->loan_date->format('d M Y') }}</td><td class="text-nowrap"><a href="{{ route('employee-loans.show', $loan) }}">{{ $loan->number }}</a></td><td>{{ $loan->employee->employee_name }}</td><td>{{ $loan->kind === 'loan' ? 'Loan' : 'Advance' }}</td>
                <td><x-status-chip :status="$loan->voucher->doc_status" /></td><td class="text-end">@money($loan->amount)</td><td class="text-end">@money($loan->installment)</td><td class="text-end fw-semibold">@money($balances[$loan->id] ?? '0')</td></tr>
        @empty <x-ts.empty :cols="8" text="No loans or advances yet." />
        @endforelse
        </tbody>
    </table></div></div>@if($loans->hasPages())<div class="card-footer">{{ $loans->links() }}</div>@endif</div>
</x-ts.page>
@endsection
