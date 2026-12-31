@extends('index')
@section('title', 'Deductions - TradeSyncERP')
@section('content')
@php $mayEdit = auth()->user()->can('employee-deductions.edit'); $maySeePay = auth()->user()->can('salary-figures.view') && auth()->user()->can('payroll.index'); @endphp
<x-ts.page title="Deductions for broken rules" :crumbs="['HR', 'Deductions']">
    @can('hr-settings.edit')<x-slot:actions><a href="{{ route('hr-lists.index', 'deduction-types') }}" class="btn btn-light-brand">Rules and amounts</a></x-slot:actions> @endcan
    <x-slot:filters>
    <form method="GET" class="card"><div class="card-body"><div class="row">
        <x-ts.field name="employee_id" id="f_emp" type="select" :options="$employees" empty="All employees" :value="request('employee_id')" aria-label="Employee" />
        <x-ts.field name="state" type="select" :options="['waiting' => 'Waiting for payroll', 'taken' => 'In a payroll', 'cancelled' => 'Cancelled']" empty="All" :value="request('state')" col="col-md-3" aria-label="Status" />
        <div class="col-md-2 mb-3"><button class="btn btn-light-brand w-100">Filter</button></div>
    </div></div></form>
    </x-slot:filters>
    @if($mayEdit && $types->isEmpty())
    <div class="alert alert-warning">There are no rules yet. @can('hr-settings.edit')<a href="{{ route('hr-lists.index', 'deduction-types') }}">Enter the rules from your SOP, with their amounts</a>, first. @else Ask someone who may change the HR setup to enter them. @endcan</div>
    @elseif($mayEdit)
    <form method="POST" action="{{ route('employee-deductions.store') }}" class="card" data-once>
        @csrf
        <div class="card-header"><h5 class="card-title">Record a deduction</h5><span class="text-muted fs-12">Absence and lateness are deducted from attendance: don't record them here again.</span></div>
        <div class="card-body"><div class="row">
            <x-ts.field name="employee_id" id="new_employee" label="Employee" type="select" :options="$employees" empty="— Choose —" required col="col-md-4 col-lg-3" />
            <x-ts.field name="deduction_type_id" label="Rule" type="select" :options="$types->mapWithKeys(fn ($t) => [$t->id => $t->name.' ('.($t->basis === 'days' ? (float) $t->default_value.' days' : 'PKR '.\App\Services\Accounting\Money::format($t->default_value)).')'])" empty="— Choose —" required col="col-md-4 col-lg-3" />
            <x-ts.field name="incident_date" label="Date it happened" type="date" :value="$today" :max="$today" required col="col-6 col-md-4 col-lg-2" />
            <x-ts.field name="value" label="Other amount or days" type="money" col="col-6 col-md-4 col-lg-2" help="Leave empty to use the rule's own amount." />
            <x-ts.field name="note" label="What happened" col="col-md-6 col-lg-10" maxlength="500" />
            <div class="col-md-2 mb-3 d-flex align-items-end"><button class="btn btn-primary w-100">Save</button></div>
        </div></div>
    </form>
    @endif
    <div class="card"><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Date</th><th>Employee</th><th>Rule</th><th>Deduction</th><th>What happened</th><th>Status</th>@if($mayEdit)<th class="text-end">Actions</th>@endif</tr></thead>
        <tbody>
        @forelse($deductions as $d)
            @php $run = $d->components->first()?->line->run; @endphp
            <tr>
                <td class="text-nowrap">{{ $d->incident_date->format('d M Y') }}</td><td>{{ $d->employee->employee_name }}</td><td>{{ $d->type->name }}</td><td class="text-nowrap">{{ $d->amountText() }}</td>
                <td class="text-wrap">{{ $d->note ?? '—' }}<div class="text-muted fs-12">{{ $d->creator?->name }}</div></td>
                <td>@if($d->status === 'Cancelled')<x-status-chip status="Cancelled" /><div class="text-muted fs-12">{{ $d->cancel_reason }}</div>
                    @elseif($run)In payroll @if($maySeePay)<a href="{{ route('payroll.show', $run) }}">{{ $run->number }}</a>@else{{ $run->number }}@endif
                    @else<span class="text-muted">Waiting for payroll</span>@endif</td>
                @if($mayEdit)<td class="text-end">@if($d->status === 'Active' && ! in_array($run?->doc_status, ['Approved', 'Posted'], true))<button type="button" class="btn btn-sm btn-outline-danger" data-reason-action="{{ route('employee-deductions.cancel', $d) }}" data-reason-title="Cancel this deduction" data-reason-help="It is kept in the list, marked Cancelled.">Cancel</button>@endif</td>@endif
            </tr>
        @empty <x-ts.empty :cols="$mayEdit ? 7 : 6" text="No deductions recorded." />
        @endforelse
        </tbody>
    </table></div></div>@if($deductions->hasPages())<div class="card-footer">{{ $deductions->links() }}</div>@endif</div>
</x-ts.page>
@endsection
