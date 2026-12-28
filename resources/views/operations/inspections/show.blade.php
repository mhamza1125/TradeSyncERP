@extends('index')

@section('title', $inspection->report_number . ' — TradeSyncERP')

@section('content')
@php
    $runs = $inspection->runs;
    $verdictCounts = collect(['Pass', 'Fail', 'Conditional', 'Re-Inspection', 'Pending'])
        ->mapWithKeys(fn ($v) => [$v => $runs->where('verdict', $v)->count()])
        ->filter();
    $runSummary = $runs->count()
        ? $runs->count().' · '.$verdictCounts->map(fn ($n, $v) => $n.' '.$v)->implode(', ')
        : 'No runs yet';
    $inspectors = $inspection->inspectors
        ->map(fn ($e) => $e->employee_name.($e->designation ? ' ('.$e->designation.')' : ''))
        ->implode(', ');
    $orders = $inspection->customerOrders->isNotEmpty()
        ? new \Illuminate\Support\HtmlString($inspection->customerOrders->map(fn ($o) =>
            '<a href="'.e(route('customer-orders.show', $o)).'" class="fw-semibold">'.e($o->order_code).'</a>'
            .($o->customer ? ' <span class="text-muted">('.e($o->customer->display_name).')</span>' : '')
          )->implode(', '))
        : null;
@endphp
<x-ts.page :title="$inspection->report_number" :status="$inspection->overall_status" :crumbs="['Inspections' => route('inspections.index'), $inspection->report_number]">
    <x-slot:actions>
        @can('inspections.edit')
        <a href="{{ route('inspections.edit', $inspection) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
        @endcan
        @if($runs->count() || auth()->user()->can('inspections.edit') || auth()->user()->can('inspections.delete'))
        <div class="dropdown">
            <button class="btn btn-light-brand dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">More</button>
            <ul class="dropdown-menu dropdown-menu-end">
                @can('inspections.edit')
                <li><a class="dropdown-item" href="{{ route('inspections.runs.create', $inspection) }}"><i class="feather-plus me-2"></i>Add run</a></li>
                @endcan
                @if($runs->count())
                <li><a class="dropdown-item" href="{{ route('inspections.bulk-export-pdf', $inspection) }}" target="_blank" title="Export all runs as one PDF"><i class="feather-download me-2"></i>Export all runs (PDF)</a></li>
                @endif
                @can('inspections.delete')
                <li><hr class="dropdown-divider"></li>
                <li><form action="{{ route('inspections.destroy', $inspection) }}" method="POST" onsubmit="return confirm('Delete this inspection?')">
                    @csrf @method('DELETE')
                    <button class="dropdown-item text-danger" type="submit"><i class="feather-trash-2 me-2"></i>Delete inspection</button>
                </form></li>
                @endcan
            </ul>
        </div>
        @endif
    </x-slot:actions>

    <div class="card"><div class="card-body">
        <x-ts.facts :wide="['Remarks', 'Customer orders']" :items="[
            'Date' => $inspection->inspection_date->format('d M Y'),
            'Inspection type' => $inspection->inspectionType?->name,
            'Inspectors' => $inspectors ?: 'No inspectors assigned',
            'Runs' => $runSummary,
            'Customer orders' => $orders,
            'Remarks' => $inspection->remarks,
        ]" />
    </div></div>

    <div class="card">
        <div class="card-header">
            <h5 class="card-title">Runs ({{ $runs->count() }})</h5>
            @can('inspections.edit')
            <a href="{{ route('inspections.runs.create', $inspection) }}" class="btn btn-sm btn-light-brand"><i class="feather-plus me-1"></i>Add run</a>
            @endcan
        </div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th style="width:70px">Run</th><th>Sample</th><th>Verdict</th><th style="min-width:240px">Sections</th><th class="text-end">Movements</th><th class="text-end" style="width:150px"></th></tr></thead>
                <tbody>
                @forelse($runs as $run)
                    @php
                        $sectionStats = [
                            'complete' => $run->runSections->where('status', 'complete')->count(),
                            'pending'  => $run->runSections->where('status', 'pending')->count(),
                            'na'       => $run->runSections->where('status', 'na')->count(),
                            'total'    => $run->runSections->count(),
                        ];
                        $pct = $sectionStats['total'] > 0 ? round(($sectionStats['complete'] / $sectionStats['total']) * 100) : 0;
                        $secListId = 'run-sections-' . $run->id;
                    @endphp
                    <tr>
                        <td class="fw-semibold">#{{ $run->run_number }}</td>
                        <td>
                            @if($run->sample)
                                <div class="d-flex align-items-center gap-2">
                                    @if($run->sample->main_image)
                                        <img src="{{ Storage::url($run->sample->main_image) }}" class="rounded border" style="width:36px;height:36px;object-fit:cover;" alt="">
                                    @endif
                                    <div>
                                        <a href="{{ route('samples.show', $run->sample) }}" class="fw-semibold">{{ $run->sample->sample_code }}</a>
                                        <div class="text-muted fs-12">{{ $run->sample->product_name }}{{ $run->sample->customer ? ' · '.$run->sample->customer->display_name : '' }}{{ $run->sample->category ? ' · '.$run->sample->category->category_name : '' }}</div>
                                    </div>
                                </div>
                            @else
                                <span class="text-muted">Not linked</span>
                            @endif
                        </td>
                        <td><x-status-chip :status="$run->verdict" /></td>
                        <td>
                            @if($sectionStats['total'])
                                <div class="d-flex justify-content-between fs-12 mb-1">
                                    <span>{{ $sectionStats['complete'] }}/{{ $sectionStats['total'] }} complete</span>
                                    <span class="text-muted">{{ $sectionStats['pending'] }} pending @if($sectionStats['na'])· {{ $sectionStats['na'] }} N/A @endif</span>
                                </div>
                                <div class="progress" style="height:4px"><div class="progress-bar bg-success" style="width:{{ $pct }}%"></div></div>
                                <button type="button" class="btn btn-link btn-sm p-0 mt-1 fs-12 section-list-toggle" data-bs-toggle="collapse" data-bs-target="#{{ $secListId }}" aria-expanded="false" aria-controls="{{ $secListId }}">
                                    <span class="toggle-label">View Inspection Sections</span> <i class="feather-chevron-down toggle-icon"></i>
                                </button>
                                <div class="collapse" id="{{ $secListId }}">
                                    <ul class="list-unstyled mb-0 mt-1 fs-12">
                                        @foreach($run->runSections as $rs)
                                        <li class="d-flex justify-content-between gap-2 py-1 border-top">
                                            <span><i class="{{ $rs->section->icon ?? 'feather-layers' }} text-muted me-1"></i>{{ $rs->section->name }}</span>
                                            @if($rs->status === 'complete')<x-status-chip status="Done" />
                                            @elseif($rs->status === 'na')<span class="text-muted">Skipped</span>
                                            @else<x-status-chip status="Pending" />@endif
                                        </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="text-end">{{ $run->movements->count() ?: '—' }}</td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('inspections.runs.export-pdf', [$inspection, $run]) }}" class="btn btn-sm btn-light-brand" target="_blank" title="Export Run PDF"><i class="feather-download"></i></a>
                            @can('inspections.edit')
                            <a href="{{ route('inspections.runs.edit', [$inspection, $run]) }}" class="btn btn-sm btn-primary"><i class="feather-edit-2 me-1"></i>Edit run</a>
                            @endcan
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center py-5 text-muted">
                        No inspection runs recorded.
                        @can('inspections.edit')
                        <a href="{{ route('inspections.runs.create', $inspection) }}" class="d-block mt-2">Add first run</a>
                        @endcan
                    </td></tr>
                @endforelse
                </tbody>
            </table>
        </div></div>
    </div>
</x-ts.page>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.section-list-toggle').forEach(function (btn) {
        var targetId = btn.getAttribute('data-bs-target');
        var target = document.querySelector(targetId);
        if (!target) return;
        var icon = btn.querySelector('.toggle-icon');
        var label = btn.querySelector('.toggle-label');
        target.addEventListener('shown.bs.collapse', function () {
            btn.setAttribute('aria-expanded', 'true');
            label.textContent = 'Hide Inspection Sections';
            icon.classList.remove('feather-chevron-down');
            icon.classList.add('feather-chevron-up');
        });
        target.addEventListener('hidden.bs.collapse', function () {
            btn.setAttribute('aria-expanded', 'false');
            label.textContent = 'View Inspection Sections';
            icon.classList.remove('feather-chevron-up');
            icon.classList.add('feather-chevron-down');
        });
    });
});
</script>
@endpush
@endsection
