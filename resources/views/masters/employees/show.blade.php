@extends('index')

@section('title', 'Employee Record: ' . $employee->employee_name . ' - TradeSyncERP')

@section('content')
<x-ts.page :title="$employee->employee_name" :status="$employee->status ? 'Active' : 'Inactive'" :crumbs="['Employee Record' => route('masters.employees.index'), $employee->employee_name]">
    <x-slot:actions>
        @can('employees.edit')
        <a href="{{ route('masters.employees.edit', $employee) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
        @endcan
        <div class="dropdown">
            <button class="btn btn-light-brand dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">More</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('masters.employees.export-single-pdf', $employee) }}" target="_blank"><i class="feather-download me-2"></i>Export PDF</a></li>
                @can('employees.delete')
                <li><hr class="dropdown-divider"></li>
                <li><form action="{{ route('masters.employees.destroy', $employee) }}" method="POST" onsubmit="return confirm('Delete this employee?')">
                    @csrf @method('DELETE')
                    <button class="dropdown-item text-danger" type="submit"><i class="feather-trash-2 me-2"></i>Delete employee</button>
                </form></li>
                @endcan
            </ul>
        </div>
    </x-slot:actions>

    @php
        $facts = [
            'Department' => $employee->department,
            'Designation' => $employee->designation,
            'Employee type' => $employee->employee_type ? ucfirst(strtolower($employee->employee_type)) : null,
            'Phone' => $employee->phone ? new \Illuminate\Support\HtmlString('<a href="tel:'.e($employee->phone).'">'.e($employee->phone).'</a>') : null,
            'Joining date' => $employee->joining_date?->format('d M Y'),
            'Leaving date' => $employee->leaving_date?->format('d M Y'),
        ];
        if ($employee->visibleBasic() !== null) {
            $facts['Basic salary'] = number_format($employee->visibleBasic(), 2);
        }
    @endphp
    <div class="card"><div class="card-body">
        <x-ts.facts :items="$facts" />
    </div></div>

    @includeWhen($mayView, 'masters.employees._salary')

    <div class="row">
        <div class="col-xl-8">
            <div class="card">
                <div class="card-header"><h5 class="card-title">Leave this year</h5></div>
                <div class="card-body p-0"><div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead><tr><th>Type</th><th class="text-end">Entitled</th><th class="text-end">Used</th><th class="text-end">Left</th></tr></thead>
                        <tbody>
                        @forelse($balances as $b)
                            <tr><td>{{ $b['type']->name }}</td><td class="text-end">{{ (float) bcadd($b['entitled'], $b['adjusted'], 1) }}</td><td class="text-end">{{ (float) $b['used'] }}</td><td class="text-end fw-semibold">{{ (float) $b['left'] }}</td></tr>
                        @empty
                            <x-ts.empty :cols="4" text="No leave types are set up." />
                        @endforelse
                        </tbody>
                    </table>
                </div></div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="card">
                <div class="card-header"><h5 class="card-title">Activity</h5></div>
                <div class="card-body">
                    @php $activities = $employee->activities ?? collect(); @endphp
                    @forelse($activities as $activity)
                        <div @class(['mb-3' => ! $loop->last])>
                            <div class="fw-semibold">{{ $activity->description }}</div>
                            <small class="text-muted">by {{ optional($activity->causer)->name ?? 'System' }} — {{ $activity->created_at->diffForHumans() }}</small>
                        </div>
                    @empty
                        <p class="text-muted mb-0">No activity recorded yet.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    @include('partials.attachment-panel', [
        'attachEntity'     => $employee,
        'attachEntityType' => 'employees',
        'attachLabel'      => 'Employee Documents',
    ])
</x-ts.page>
@endsection
