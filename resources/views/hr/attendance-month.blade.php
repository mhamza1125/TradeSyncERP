@extends('index')
@section('title', 'Monthly attendance - TradeSyncERP')
@section('content')
<x-ts.page title="Monthly attendance" :crumbs="['HR', 'Attendance' => route('attendance.day'), 'Monthly summary']">
    <x-slot:actions>@if($mayEdit)<a href="{{ route('attendance.import') }}" class="btn btn-light-brand"><i class="feather-upload me-2"></i>Import from machine</a> @endif <a href="{{ route('attendance.day') }}" class="btn btn-light-brand">Daily attendance</a></x-slot:actions>
    <form method="GET" class="card"><div class="card-body"><div class="row">
        <x-ts.field name="month" label="Month" type="month" :value="$month" :max="$current" col="col-6 col-md-3 col-lg-2" />
        <x-ts.field name="department_id" label="Department" type="select" :options="$departments" empty="All departments" :value="request('department_id')" col="col-6 col-md-4 col-lg-3" />
        <div class="col-md-2 mb-3 d-flex align-items-end"><button class="btn btn-light-brand w-100">Open</button></div>
    </div></div></form>
    <form method="POST" action="{{ route('attendance.month.save') }}" class="card" data-once>
        @csrf
        <input type="hidden" name="month" value="{{ $month }}"><input type="hidden" name="department_id" value="{{ request('department_id') }}"><input type="hidden" name="page" value="{{ request('page') }}">
        <div class="card-header"><h5 class="card-title">{{ date('F Y', strtotime($month.'-01')) }}</h5><span class="text-muted fs-12">Leave comes from approved leave requests.</span></div>
        <div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Employee</th><th>Present days</th><th>Absent days</th><th class="text-end">Leave</th><th>Late minutes</th><th>Times late</th><th>Overtime minutes</th></tr></thead>
            <tbody>
            @forelse($employees as $e)
                @php $d = $data[$e->id]; $daily = $d['entered'] === 'daily'; $leave = (float) bcadd($d['paid_leave'], $d['unpaid_leave'], 1); @endphp
                <tr>
                    <td>{{ $e->employee_name }}<div class="text-muted fs-12">{{ isset($locked[$e->id]) ? "In payroll {$locked[$e->id]}" : ($daily ? 'From daily attendance' : $e->department) }}</div></td>
                    @foreach(['present' => ['present_days', '0.5', 31, 'Present days'], 'absent' => ['absent_days', '0.5', 31, 'Absent days'], 'leave' => null, 'late_minutes' => ['late_minutes', '1', 44640, 'Late minutes'], 'late_count' => ['late_count', '1', 31, 'Times late'], 'overtime_minutes' => ['overtime_minutes', '1', 44640, 'Overtime minutes']] as $k => $field)
                        @if($field === null)<td class="text-end">{{ $leave ?: '—' }}</td>
                        @elseif($daily || ! $mayEdit || isset($locked[$e->id]))<td>{{ (float) $d[$k] }}</td>
                        @else<td><input type="number" step="{{ $field[1] }}" min="0" max="{{ $field[2] }}" name="rows[{{ $e->id }}][{{ $field[0] }}]" value="{{ old("rows.{$e->id}.{$field[0]}", $d['entered'] ? (float) $d[$k] : '') }}" class="form-control" style="min-width:90px" aria-label="{{ $field[3] }} of {{ $e->employee_name }}">@error("rows.{$e->id}.{$field[0]}")<div class="text-danger fs-12">{{ $message }}</div>@enderror</td>@endif
                    @endforeach
                </tr>
            @empty <x-ts.empty :cols="7" text="Nobody was employed in this month." />
            @endforelse
            </tbody>
        </table></div></div>
        <div class="card-footer d-flex justify-content-between align-items-center flex-wrap gap-2">
            @if($mayEdit && $employees->contains(fn ($e) => ! isset($locked[$e->id])))<button class="btn btn-primary">Save attendance</button>@endif
            <span class="text-muted fs-12">Leave a row empty if nothing is known. Clearing a row removes its summary.</span>{{ $employees->links() }}
        </div>
    </form>
</x-ts.page>
@endsection
