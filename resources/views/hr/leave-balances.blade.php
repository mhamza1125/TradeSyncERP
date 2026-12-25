@extends('index')
@section('title', 'Leave balances - TradeSyncERP')
@section('content')
<x-ts.page title="Leave balances" :crumbs="['HR', 'Leave requests' => route('leaves.index'), 'Balances']">
    <div class="card"><div class="card-header"><h5 class="card-title">Days left</h5><span class="text-muted fs-12">{{ date('d M Y', strtotime($year[0])) }} – {{ date('d M Y', strtotime($year[1])) }}</span></div>
    <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Employee</th>@foreach($types as $type)<th class="text-end">{{ $type }}</th>@endforeach</tr></thead>
        <tbody>
        @forelse($employees as $employee)
            <tr><td>{{ $employee->employee_name }}</td>
            @foreach($balances[$employee->id] as $b)<td class="text-end" title="Entitled {{ (float) $b['entitled'] }}, adjusted {{ (float) $b['adjusted'] }}, used {{ (float) $b['used'] }}"><strong>{{ (float) $b['left'] }}</strong> <span class="text-muted">of {{ (float) bcadd($b['entitled'], $b['adjusted'], 1) }}</span></td>@endforeach</tr>
        @empty <x-ts.empty :cols="count($types) + 1" text="No employees." />
        @endforelse
        </tbody>
    </table></div></div>@if($employees->hasPages())<div class="card-footer">{{ $employees->links() }}</div>@endif</div>
    @can('leaves.approve')
    <form method="POST" action="{{ route('leaves.adjust') }}" class="card" data-once>
        @csrf
        <div class="card-header"><h5 class="card-title">Adjust an entitlement for this year</h5></div>
        <div class="card-body pb-0"><div class="row">
            <x-ts.field name="employee_id" label="Employee" type="select" :options="$all" empty="— Choose —" required />
            <x-ts.field name="leave_type_id" label="Leave type" type="select" :options="$types" empty="— Choose —" required col="col-md-3" />
            <x-ts.field name="days" label="Days (+ or −)" type="number" step="0.5" required col="col-md-2" />
            <x-ts.field name="reason" label="Reason" required col="col-md-3" placeholder="e.g. Brought forward from last year" />
        </div></div>
        <div class="card-footer"><button class="btn btn-primary">Save</button></div>
    </form>
    @endcan
</x-ts.page>
@endsection
