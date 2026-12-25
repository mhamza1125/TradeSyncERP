@extends('index')
@section('title', 'Vouchers - TradeSyncERP')
@section('content')
@php use App\Models\Voucher; @endphp
<x-ts.page title="Vouchers" :crumbs="['Accounting', 'Vouchers']">
    <x-slot:actions>
        @can('vouchers.create')
        <a href="{{ route('vouchers.create', ['type' => 'EXPENSE']) }}" class="btn btn-primary"><i class="feather-plus me-2"></i>Record expense</a>
        <div class="dropdown">
            <button class="btn btn-light-brand dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">New voucher</button>
            <ul class="dropdown-menu dropdown-menu-end">
                @foreach(Voucher::TYPES as $t => $label)<li><a class="dropdown-item" href="{{ route('vouchers.create', ['type' => $t]) }}">{{ $label }}</a></li>@endforeach
            </ul>
        </div>
        @endcan
    </x-slot:actions>
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="search" :value="request('search')" placeholder="Number, payee, cheque or text" col="col-md-4" aria-label="Search" />
        <x-ts.field name="type" type="select" :options="Voucher::TYPES" empty="All types" :value="request('type')" col="col-md-4" aria-label="Type" />
        <x-ts.field name="status" type="select" :options="array_combine($s = ['Draft', 'Approved', 'Posted', 'Cancelled', 'Reversed'], $s)" empty="All statuses" :value="request('status')" col="col-md-4" aria-label="Status" />
        <x-ts.field name="account_id" type="select" :options="$accounts" empty="All cash and bank accounts" :value="request('account_id')" col="col-md-4" aria-label="Account" />
        <x-ts.field name="from_date" type="date" :value="request('from_date')" col="col-6 col-md-3" aria-label="From" />
        <x-ts.field name="to_date" type="date" :value="request('to_date')" col="col-6 col-md-3" aria-label="To" />
        <div class="col-md-2 mb-3"><button class="btn btn-primary w-100">Filter</button></div>
    </div></div></form>
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr><th>Date</th><th>Number</th><th>Account</th><th>Paid to / received from</th><th>Description</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
            @forelse($vouchers as $v)
                @php $visible = $v->visibleTo(auth()->user()); @endphp
                <tr>
                    <td class="text-nowrap">{{ $v->voucher_date->format('d M Y') }}</td>
                    <td class="text-nowrap">@if($visible)<a href="{{ route('vouchers.show', $v) }}">{{ $v->number }}</a>@else{{ $v->number }}@endif</td>
                    <td>{{ $v->account?->account_name ?? '—' }}{{ $v->toAccount ? ' → '.$v->toAccount->account_name : '' }}</td>
                    <td>{{ $visible ? ($v->paid_to ?? '—') : 'Employee' }}</td>
                    <td>{{ $visible ? Str::limit($v->narration, 70) : 'Salary, loan or advance' }}</td>
                    <td><x-status-chip :status="$v->doc_status" /></td>
                    <td class="text-end text-nowrap">{{ $visible ? $v->currency.' '.\App\Services\Accounting\Money::format($v->total) : 'Hidden' }}</td>
                </tr>
            @empty <x-ts.empty :cols="7" text="No vouchers found." />
            @endforelse
            </tbody>
        </table>
    </div></div>@if($vouchers->hasPages())<div class="card-footer">{{ $vouchers->links() }}</div>@endif</div>
    @can('expenses.index')<p class="text-muted fs-12">Expenses recorded before double-entry: <a href="{{ route('expenses.index') }}">old expenses</a>.</p>@endcan
</x-ts.page>
@endsection
