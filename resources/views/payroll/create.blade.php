@extends('index')
@section('title', 'New payroll - TradeSyncERP')
@section('content')
<x-ts.page title="New payroll" :crumbs="['Payroll' => route('payroll.index'), 'New']">
    <form method="GET" class="card"><div class="card-body pb-0"><div class="row">
        <x-ts.field name="month" id="choose_month" label="Month" type="month" :value="$month" :max="substr($today, 0, 7)" col="col-md-3" />
        <div class="col-md-2 mb-3 d-flex align-items-end"><button class="btn btn-light-brand w-100">Open</button></div>
    </div></div></form>
    @php [$ready, $not] = collect($candidates)->partition(fn ($c) => $c['problem'] === null); @endphp
    <form method="POST" action="{{ route('payroll.store') }}" class="card" data-once>
        @csrf<input type="hidden" name="month" value="{{ $month }}">
        <div class="card-header"><h5 class="card-title">{{ date('F Y', strtotime($month.'-01')) }}</h5><span class="text-muted fs-12">{{ $ready->count() }} can be paid</span></div>
        <div class="card-body pb-0"><div class="row">
            <x-ts.field name="run_date" label="Payroll date" type="date" :value="$date" :max="$today" required col="col-6 col-md-3 col-lg-2" help="The day the salaries are booked." />
            <x-ts.field name="note" label="Note" maxlength="500" col="col-md-5" placeholder="e.g. Employee missed in the first payroll" />
        </div></div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
            <thead><tr><th style="width:40px"><input type="checkbox" class="form-check-input" checked aria-label="Choose all" onclick="this.closest('table').querySelectorAll('tbody input').forEach(i => i.checked = this.checked)"></th><th>Employee</th><th>Department</th></tr></thead>
            <tbody>
            @forelse($ready as $c)
                <tr><td><input type="checkbox" class="form-check-input" name="employee_ids[]" value="{{ $c['employee']->id }}" id="e{{ $c['employee']->id }}" @checked(! old() || in_array($c['employee']->id, old('employee_ids', [])))></td><td><label for="e{{ $c['employee']->id }}">{{ $c['employee']->employee_name }}</label></td><td>{{ $c['employee']->department ?: '—' }}</td></tr>
            @empty <x-ts.empty :cols="3" text="Nobody is left to pay for this month." />
            @endforelse
            </tbody>
        </table></div></div>
        @if($ready->isNotEmpty())<div class="card-footer"><button class="btn btn-primary">Calculate</button></div>@endif
    </form>
    @include('payroll._left-out', ['not' => $not])
</x-ts.page>
@endsection
