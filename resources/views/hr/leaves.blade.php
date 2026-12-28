@extends('index')
@section('title', 'Leave requests - TradeSyncERP')
@section('content')
<x-ts.page title="Leave requests" :crumbs="['HR', 'Leave requests']">
    <x-slot:actions><a href="{{ route('leaves.balances') }}" class="btn btn-light-brand">Leave balances</a></x-slot:actions>
    <x-slot:filters>
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="employee_id" id="f_emp" type="select" :options="$employees" empty="All employees" :value="request('employee_id')" aria-label="Employee" />
        <x-ts.field name="status" type="select" :options="['Pending' => 'Pending', 'Approved' => 'Approved', 'Rejected' => 'Rejected', 'Cancelled' => 'Cancelled']" empty="All statuses" :value="request('status')" col="col-md-3" aria-label="Status" />
        <div class="col-md-2 mb-3"><button class="btn btn-light-brand w-100">Filter</button></div>
    </div></div></form>
    </x-slot:filters>
    @can('leaves.create')
    <form method="POST" action="{{ route('leaves.store') }}" class="card" data-once>
        @csrf
        <div class="card-header"><h5 class="card-title">New request</h5></div>
        <div class="card-body pb-0"><div class="row">
            <x-ts.field name="employee_id" id="new_employee" label="Employee" type="select" :options="$employees" empty="— Choose —" required />
            <x-ts.field name="leave_type_id" label="Leave type" type="select" :options="$types" empty="— Choose —" required col="col-md-3" />
            <x-ts.field name="from_date" label="From" type="date" required col="col-6 col-md-2" />
            <x-ts.field name="to_date" label="To" type="date" required col="col-6 col-md-2" />
            <x-ts.field name="half_day" label="Half day" type="check" col="col-md-1" />
            <x-ts.field name="reason" label="Reason" col="col-md-10" maxlength="500" />
            <div class="col-md-2 mb-3 d-flex align-items-end"><button class="btn btn-primary w-100">Save</button></div>
        </div></div>
    </form>
    @endcan
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Employee</th><th>Leave</th><th>Dates</th><th class="text-end">Days</th><th>Status</th><th>Reason</th><th class="text-end">Actions</th></tr></thead>
        <tbody>
        @forelse($leaves as $leave)
            <tr>
                <td>{{ $leave->employee->employee_name }}</td>
                <td>{{ $leave->type->name }}</td>
                <td class="text-nowrap">{{ $leave->from_date->format('d M Y') }}@if(! $leave->from_date->equalTo($leave->to_date)) – {{ $leave->to_date->format('d M Y') }}@endif</td>
                <td class="text-end">{{ (float) $leave->days }}</td>
                <td><x-status-chip :status="$leave->status" />@if($leave->decider)<div class="text-muted fs-12">{{ $leave->decider->name }}</div>@endif</td>
                <td class="text-wrap">{{ $leave->reason ?? '—' }}@if($leave->decision_note)<div class="text-muted fs-12">{{ $leave->decision_note }}</div>@endif</td>
                <td class="text-end text-nowrap">
                    @can('leaves.approve')
                    @if($leave->status === 'Pending')
                    <form method="POST" action="{{ route('leaves.decide', $leave) }}" class="d-inline" data-once>@csrf<input type="hidden" name="action" value="approve"><button class="btn btn-sm btn-outline-primary">Approve</button></form>
                    <button type="button" class="btn btn-sm btn-outline-danger" data-reason-action="{{ route('leaves.decide', ['leave' => $leave, 'action' => 'reject']) }}" data-reason-title="Reject this request">Reject</button>
                    @elseif($leave->status === 'Approved')
                    <button type="button" class="btn btn-sm btn-outline-danger" data-reason-action="{{ route('leaves.decide', ['leave' => $leave, 'action' => 'cancel']) }}" data-reason-title="Cancel this leave" data-reason-help="The days go back to the balance.">Cancel leave</button>
                    @endif
                    @endcan
                </td>
            </tr>
        @empty <x-ts.empty :cols="7" text="No leave requests yet." />
        @endforelse
        </tbody>
    </table></div></div>@if($leaves->hasPages())<div class="card-footer">{{ $leaves->links() }}</div>@endif</div>
</x-ts.page>
@endsection
