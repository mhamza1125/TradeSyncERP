@extends('index')
@section('title', 'Import attendance - TradeSyncERP')
@section('content')
<x-ts.page title="Import attendance" :crumbs="['HR', 'Attendance' => route('attendance.day'), 'Import']">
    @if(! $data)
    <form method="POST" action="{{ route('attendance.import.store') }}" enctype="multipart/form-data" class="card" data-once>
        @csrf
        <div class="card-body">
            <p class="text-muted">Choose the attendance file from the machine: <strong>att2000.mdb</strong> of the ZKTeco attendance software, <strong>attlog.dat</strong> from the device, or a CSV with one line per punch (employee number, date and time). Close the attendance software before you copy its file. Only numbers, names and punches are read. Nothing is saved until you have checked it on the next page.</p>
            <div class="row align-items-end">
                <x-ts.field name="file" type="file" label="File" required accept=".mdb,.dat,.txt,.csv" col="col-md-6" />
                <div class="col-md-2 mb-3"><button class="btn btn-primary w-100">Read file</button></div>
            </div>
        </div>
    </form>
    @else
    @php $day = fn ($d) => date('D d M Y', strtotime($d)); @endphp
    <form method="GET" class="card"><div class="card-body"><div class="row align-items-end">
        <x-ts.field name="from" label="From" type="date" :value="$from" :min="$data['from']" :max="$data['to']" required col="col-6 col-md-3" />
        <x-ts.field name="to" label="To" type="date" :value="$to" :min="$data['from']" :max="$data['to']" required col="col-6 col-md-3" />
        <div class="col-6 col-md-2 mb-3"><button class="btn btn-light-brand w-100">Show</button></div>
        <div class="col-6 col-md-4 mb-3 text-muted fs-12">The file has punches from {{ $day($data['from']) }} to {{ $day($data['to']) }}. Save one month at a time.</div>
    </div></div></form>
    @if($summary['closed'])
    <div class="alert alert-warning">Nobody punched on these working days: {{ implode(', ', array_map($day, $summary['closed'])) }}. No one is marked absent for them. If they were holidays, @can('hr-settings.edit')<a href="{{ route('hr-lists.index', 'holidays') }}">enter them as holidays</a>@else ask for them to be entered as holidays @endcan.</div>
    @endif
    <form method="POST" action="{{ route('attendance.import.save') }}" class="card" data-once>
        @csrf
        <input type="hidden" name="from" value="{{ $from }}"><input type="hidden" name="to" value="{{ $to }}">
        <div class="card-header"><h5 class="card-title">{{ $day($from) }} to {{ $day($to) }}</h5><a href="{{ route('attendance.import') }}" class="btn btn-sm btn-light-brand">Choose another file</a></div>
        <div class="card-body">
            <p class="text-muted">The first punch of a day is the time in, the last is the time out. Days entered by hand, monthly summaries, approved leave and approved payrolls are not changed.
                <strong>First enter holidays and approve leave requests:</strong> each absence takes a day's pay.
                @if($data['unread']) <span class="text-danger">{{ $data['unread'] }} lines could not be read and are left out.</span> @endif</p>
            <div class="row"><x-ts.field name="mark_absent" label="Mark the days in the column “No punch” as absent" type="check" :value="true" col="col-12" help="Weekly off days, holidays, approved leave, closed days and today are never marked. Absences reduce the salary, so approve leave requests first." /></div>
        </div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>No.</th><th>Name on the machine</th><th style="min-width:220px">Employee</th><th class="text-end">Days at work</th><th class="text-end">Only one punch</th><th class="text-end">No punch</th></tr></thead>
            <tbody>
            @foreach($summary['people'] as $code => $p)
                @php $i = $loop->index; @endphp
                <tr><td>{{ $code }}<input type="hidden" name="people[{{ $i }}][code]" value="{{ $code }}"></td><td>{{ $data['names'][$code] ?? '—' }}</td>
                    <td><select name="people[{{ $i }}][employee_id]" class="form-select" aria-label="Employee of number {{ $code }}"><option value="">— Leave out —</option>
                        @foreach($employees as $id => $name)<option value="{{ $id }}" @selected((string) old("people.{$i}.employee_id", $known[$code] ?? '') === (string) $id)>{{ $name }}</option>@endforeach</select></td>
                    <td class="text-end">{{ $p['days'] }}</td><td class="text-end">{{ $p['single'] ?: '—' }}</td><td class="text-end">{{ $p['missing'] ?: '—' }}</td></tr>
            @endforeach
            </tbody>
        </table></div></div>
        <div class="card-footer d-flex align-items-center flex-wrap gap-2"><button class="btn btn-primary">Save attendance</button><span class="text-muted fs-12">The numbers you match are remembered for next time.</span></div>
    </form>
    @endif
</x-ts.page>
@endsection
