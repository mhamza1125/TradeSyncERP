@extends('index')
@section('title', 'Vouchers - TradeSyncERP')
@section('content')
@php use App\Models\Voucher; @endphp
<x-ts.page title="Vouchers" :crumbs="['Accounting', 'Vouchers']">
    <x-slot:actions>
        @can('vouchers.create')
        @php
            // Short name, what it is for. "Expense" is a shortcut that saves a cash or bank payment voucher.
            $newVoucher = [
                'EXPENSE' => ['Expense (CPV / BPV)', 'Pay an expense from cash or bank'],
                'CPV' => ['Cash payment (CPV)', 'Money paid out of a cash account'],
                'BPV' => ['Bank payment (BPV)', 'Money paid from a bank account'],
                'CRV' => ['Cash receipt (CRV)', 'Money received in cash'],
                'BRV' => ['Bank receipt (BRV)', 'Money received into a bank account'],
                'CONTRA' => ['Contra', 'Move money between your own cash and bank accounts'],
                'JV' => ['Journal (JV)', 'Adjustments that move no cash or bank money'],
                'OB' => ['Opening balances (OB)', 'Balances brought in when starting the books'],
            ];
        @endphp
        <div class="dropdown">
            <button class="btn btn-primary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false"><i class="feather-plus me-2"></i>New voucher</button>
            <ul class="dropdown-menu dropdown-menu-end py-1" style="width:290px">
                @foreach($newVoucher as $t => [$label, $hint])
                <li><a class="dropdown-item d-block py-2 text-wrap" href="{{ route('vouchers.create', ['type' => $t]) }}"><span class="d-block fw-semibold">{{ $label }}</span><span class="d-block fs-12 text-muted">{{ $hint }}</span></a></li>
                @endforeach
            </ul>
        </div>
        @endcan
    </x-slot:actions>
    <x-slot:filters>
    <form method="GET" class="card"><div class="card-body"><div class="row">
        <x-ts.field name="search" :value="request('search')" placeholder="Number, payee, cheque or text" col="col-md-4" aria-label="Search" />
        <x-ts.field name="type" type="select" :options="Voucher::TYPES" empty="All types" :value="request('type')" col="col-md-4" aria-label="Type" />
        <x-ts.field name="status" type="select" :options="array_combine($s = ['Draft', 'Approved', 'Posted', 'Cancelled', 'Reversed'], $s)" empty="All statuses" :value="request('status')" col="col-md-4" aria-label="Status" />
        <x-ts.field name="account_id" type="select" :options="$accounts" empty="All cash and bank accounts" :value="request('account_id')" col="col-md-4" aria-label="Account" />
        <x-ts.field name="from_date" type="date" :value="request('from_date')" col="col-6 col-md-3" aria-label="From" />
        <x-ts.field name="to_date" type="date" :value="request('to_date')" col="col-6 col-md-3" aria-label="To" />
        <div class="col-md-2 mb-3"><button class="btn btn-primary w-100">Filter</button></div>
    </div></div></form>
    </x-slot:filters>
    @php $mayPost = auth()->user()->can('vouchers.post') && $vouchers->contains(fn ($v) => in_array($v->doc_status, ['Draft', 'Approved'], true) && $v->visibleTo(auth()->user())); @endphp
    @if($cleanupUntil)
    <div class="alert alert-danger py-2">Testing mode: administrators can delete vouchers until {{ date('d M Y', strtotime($cleanupUntil)) }}. Switch it off in Accounting Settings before real work starts.</div>
    @endif
    @php $tick = fn ($v) => $v->visibleTo(auth()->user()) && ($mayDelete || ($mayPost && in_array($v->doc_status, ['Draft', 'Approved'], true))); $ticks = $mayPost || $mayDelete; @endphp
    @if($ticks)
    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
    @if($mayPost)
    <form id="postSelected" data-collect="[data-voucher]:checked" method="POST" action="{{ route('vouchers.post-selected') }}" data-once data-confirm="Post the ticked vouchers? Posted vouchers can only be corrected by a reversal.">@csrf
        <button class="btn btn-light-brand"><i class="feather-check-square me-2"></i>Post ticked vouchers</button></form>
    @endif
    @if($mayDelete)
    <form id="deleteSelected" data-collect="[data-voucher]:checked" method="POST" action="{{ route('vouchers.delete-selected') }}" data-once data-confirm="Delete the ticked vouchers and their ledger entries for good? This can't be undone.">@csrf @method('DELETE')
        <button class="btn btn-outline-danger"><i class="feather-trash-2 me-2"></i>Delete ticked vouchers</button></form>
    @endif
    <span class="text-muted fs-12">Drafts are not in the ledger or reports until they are posted.</span>
    </div>
    @endif
    <div class="card"><div class="card-body p-0"><div class="table-responsive">
        <table class="table table-hover mb-0">
            <thead><tr>@if($ticks)<th style="width:1%"><input type="checkbox" class="form-check-input" data-check-all="[data-voucher]" aria-label="Tick all"></th>@endif<th>Date</th><th>Number</th><th>Account</th><th>Paid to / received from</th><th>Description</th><th>Status</th><th class="text-end">Amount</th></tr></thead>
            <tbody>
            @forelse($vouchers as $v)
                @php $visible = $v->visibleTo(auth()->user()); @endphp
                <tr>
                    @if($ticks)<td>@if($tick($v))<input type="checkbox" class="form-check-input" data-voucher name="ids[]" value="{{ $v->id }}" aria-label="Tick {{ $v->number }}">@endif</td>@endif
                    <td class="text-nowrap">{{ $v->voucher_date->format('d M Y') }}</td>
                    <td class="text-nowrap">@if($visible)<a href="{{ route('vouchers.show', $v) }}">{{ $v->number }}</a>@else{{ $v->number }}@endif</td>
                    <td>{{ $v->account?->account_name ?? '—' }}{{ $v->toAccount ? ' → '.$v->toAccount->account_name : '' }}</td>
                    <td>{{ $visible ? ($v->paid_to ?? '—') : 'Employee' }}</td>
                    <td class="text-wrap" style="min-width:200px">{{ $visible ? Str::limit($v->describe(), 70) : 'Salary, loan or advance' }}</td>
                    <td><x-status-chip :status="$v->doc_status" /></td>
                    <td class="text-end text-nowrap">{{ $visible ? $v->currency.' '.\App\Services\Accounting\Money::format($v->total) : 'Hidden' }}</td>
                </tr>
            @empty <x-ts.empty :cols="$ticks ? 8 : 7" text="No vouchers found." />
            @endforelse
            </tbody>
        </table>
    </div></div>@if($vouchers->hasPages())<div class="card-footer">{{ $vouchers->links() }}</div>@endif</div>
</x-ts.page>
@endsection
