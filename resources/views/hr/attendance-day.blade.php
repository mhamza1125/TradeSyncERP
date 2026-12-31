@extends('index')
@section('title', 'Daily attendance - TradeSyncERP')
@section('content')
<x-ts.page title="Daily attendance" :crumbs="['HR', 'Attendance']">
    <x-slot:actions>@if($mayEdit)<a href="{{ route('attendance.import') }}" class="btn btn-light-brand"><i class="feather-upload me-2"></i>Import from machine</a> @endif <a href="{{ route('attendance.month', ['month' => substr($date, 0, 7)]) }}" class="btn btn-light-brand">Monthly summary</a></x-slot:actions>
    <form method="GET" class="card"><div class="card-body"><div class="row">
        <x-ts.field name="date" label="Date" type="date" :value="$date" :max="$today" col="col-6 col-md-3 col-lg-2" />
        <x-ts.field name="department_id" label="Department" type="select" :options="$departments" empty="All departments" :value="request('department_id')" col="col-6 col-md-4 col-lg-3" />
        <div class="col-md-2 mb-3 d-flex align-items-end"><button class="btn btn-light-brand w-100">Open</button></div>
    </div></div></form>
    <form method="POST" action="{{ route('attendance.day.save') }}" class="card" data-once>
        @csrf
        <input type="hidden" name="date" value="{{ $date }}"><input type="hidden" name="department_id" value="{{ request('department_id') }}"><input type="hidden" name="page" value="{{ request('page') }}">
        <div class="card-header"><h5 class="card-title">{{ date('l, d F Y', strtotime($date)) }}@if($holiday) <span class="text-muted">– {{ $holiday }}</span>@endif</h5></div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Employee</th><th style="min-width:130px">Status</th><th>In</th><th>Out</th><th class="text-end">Late</th><th style="min-width:160px">Note</th></tr></thead>
            <tbody>
            @forelse($employees as $e)
                @php
                    $r = $records[$e->id] ?? null; $l = $leave[$e->id][$date] ?? null; $sum = isset($summarised[$e->id]); $f = "rows[{$e->id}]";
                    $full = $l && $l['days'] === '1.0'; // a full day of leave needs no attendance
                    $status = old("rows.{$e->id}.status", $r?->status ?? $dayOff[$e->id] ?? ($l ? 'Half day' : 'Present'));
                @endphp
                <tr>
                    <td>{{ $e->employee_name }}<div class="text-muted fs-12">{{ $e->department }}</div></td>
                    @if($sum) <td colspan="5" class="text-muted">Entered as a monthly summary.</td>
                    @elseif(isset($locked[$e->id]))
                    <td>{{ $r?->status ?? ($l ? 'On leave' : '—') }}</td><td>{{ $r?->time_in ? substr($r->time_in, 0, 5) : '—' }}</td><td>{{ $r?->time_out ? substr($r->time_out, 0, 5) : '—' }}</td>
                    <td class="text-end text-nowrap">{{ ($late[$e->id] ?? 0) ? $late[$e->id].' min' : '—' }}</td><td class="text-muted">{{ $r?->note }} In payroll {{ $locked[$e->id] }}.</td>
                    @elseif($full && ! $r) <td colspan="5" class="text-muted">On leave: {{ $l['type'] }}</td>
                    @else
                    <td><select name="{{ $f }}[status]" class="form-select" data-native aria-label="Status of {{ $e->employee_name }}" @disabled(! $mayEdit)>
                        <option value="">— Not entered —</option>
                        @foreach(['Present', 'Half day', 'Absent', 'Off', 'Holiday'] as $s)<option @selected($status === $s)>{{ $s }}</option>@endforeach
                    </select>@if($l)<div class="text-muted fs-12">{{ $full ? 'On leave' : 'Half day of leave' }}: {{ $l['type'] }}</div>@endif @error("rows.{$e->id}.status")<div class="text-danger fs-12">{{ $message }}</div>@enderror</td>
                    @foreach(['time_in' => 'Time in', 'time_out' => 'Time out'] as $k => $text)
                    <td><input type="time" name="{{ $f }}[{{ $k }}]" value="{{ old("rows.{$e->id}.{$k}", $r?->$k ? substr($r->$k, 0, 5) : '') }}" class="form-control" style="min-width:110px" aria-label="{{ $text }} of {{ $e->employee_name }}" @disabled(! $mayEdit)>@error("rows.{$e->id}.{$k}")<div class="text-danger fs-12">{{ $message }}</div>@enderror</td>
                    @endforeach
                    <td class="text-end text-nowrap">{{ ($late[$e->id] ?? 0) ? $late[$e->id].' min' : '—' }}</td>
                    <td><input name="{{ $f }}[note]" value="{{ old("rows.{$e->id}.note", $r?->note) }}" class="form-control" maxlength="500" aria-label="Note for {{ $e->employee_name }}" @disabled(! $mayEdit)></td>
                    @endif
                </tr>
            @empty <x-ts.empty :cols="6" text="Nobody was employed on this day." />
            @endforelse
            </tbody>
        </table></div></div>
        <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
            @if($mayEdit && $employees->contains(fn ($e) => ! isset($locked[$e->id])))<button class="btn btn-primary">Save attendance</button>@endif
            <span class="text-muted fs-12">{{ $records->isEmpty() ? 'Nothing is saved for this day yet.' : $records->count().' saved.' }}</span>{{ $employees->links() }}
        </div>
    </form>
</x-ts.page>
@endsection
