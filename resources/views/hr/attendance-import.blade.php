@extends('index')
@section('title', 'Import attendance - TradeSyncERP')
@section('content')
<x-ts.page title="Import attendance" :crumbs="['HR', 'Attendance' => route('attendance.day'), 'Import']">
    @if(! $data)
    <form method="POST" action="{{ route('attendance.import.store') }}" enctype="multipart/form-data" class="card" data-once>
        @csrf
        <div class="card-body">
            <p class="text-muted">Choose the attendance file from the machine: the <strong>attlog.dat</strong> of a ZKTeco device, or a CSV with one line per punch (employee number, date and time). Nothing is saved until you have checked it on the next page.</p>
            <div class="row align-items-end">
                <x-ts.field name="file" type="file" label="File" required accept=".dat,.txt,.csv" col="col-md-6" />
                <div class="col-md-2 mb-3"><button class="btn btn-primary w-100">Read file</button></div>
            </div>
        </div>
    </form>
    @else
    <form method="POST" action="{{ route('attendance.import.save') }}" class="card" data-once>
        @csrf
        <div class="card-header"><h5 class="card-title">Check, then save</h5><a href="{{ route('attendance.import') }}" class="btn btn-sm btn-light-brand">Choose another file</a></div>
        <div class="card-body">
            <p class="text-muted">The first punch of a day is the time in, the last is the time out. Days entered by hand, monthly summaries, approved leave and approved payrolls are not changed.
                @if($data['unread']) <span class="text-danger">{{ $data['unread'] }} lines could not be read and are left out.</span> @endif</p>
            <div class="row">
                <x-ts.field name="from" label="From" type="date" :value="$data['from']" required col="col-6 col-md-3" />
                <x-ts.field name="to" label="To" type="date" :value="$data['to']" required col="col-6 col-md-3" />
                <x-ts.field name="mark_absent" label="Mark working days without a punch as absent" type="check" :value="false" col="col-md-6" help="Weekly off days, holidays, leave and today are never marked. Absences reduce the salary." />
            </div>
        </div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Number on the machine</th><th style="min-width:240px">Employee</th><th class="text-end">Punches</th><th>First</th><th>Last</th></tr></thead>
            <tbody>
            @foreach($data['punches'] as $code => $punches)
                @php $i = $loop->index; $at = fn ($t) => date('d M Y, H:i', strtotime($t)); @endphp
                <tr><td>{{ $code }}<input type="hidden" name="people[{{ $i }}][code]" value="{{ $code }}"></td>
                    <td><select name="people[{{ $i }}][employee_id]" class="form-select" aria-label="Employee of number {{ $code }}"><option value="">— Leave out —</option>
                        @foreach($employees as $id => $name)<option value="{{ $id }}" @selected((string) old("people.{$i}.employee_id", $known[$code] ?? '') === (string) $id)>{{ $name }}</option>@endforeach</select></td>
                    <td class="text-end">{{ count($punches) }}</td><td class="text-nowrap">{{ $at(min($punches)) }}</td><td class="text-nowrap">{{ $at(max($punches)) }}</td></tr>
            @endforeach
            </tbody>
        </table></div></div>
        <div class="card-footer d-flex align-items-center flex-wrap gap-2"><button class="btn btn-primary">Save attendance</button><span class="text-muted fs-12">The numbers you match are remembered for next time.</span></div>
    </form>
    @endif
</x-ts.page>
@endsection
