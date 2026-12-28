@extends('index')

@section('title', $inspectionType->name . ' — TradeSyncERP')

@section('content')
<x-ts.page :title="$inspectionType->name" :status="$inspectionType->status ? 'Active' : 'Inactive'" :crumbs="['Inspection Types' => route('masters.inspection-types.index'), $inspectionType->name]">
    @can('inspection-types.edit')
    <x-slot:actions>
        <a href="{{ route('masters.inspection-types.edit', $inspectionType) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
        <div class="dropdown">
            <button class="btn btn-light-brand dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">More</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('masters.inspection-types.sections', $inspectionType) }}"><i class="feather-layers me-2"></i>Manage sections</a></li>
            </ul>
        </div>
    </x-slot:actions>
    @endcan

    @php
        $defaults         = $inspectionType->sectionDefaults;
        $globalSections   = $defaults->whereNull('category_id')->sortBy('sort_order');
        $specificSections = $defaults->whereNotNull('category_id')->groupBy('category_id');
    @endphp

    <div class="card"><div class="card-body">
        <x-ts.facts :wide="['Description']" :items="[
            'Name' => $inspectionType->name,
            'Total inspections' => $inspectionType->inspections->count(),
            'Total sections' => $defaults->count(),
            'Global sections' => $globalSections->count(),
            'Category-specific' => $defaults->whereNotNull('category_id')->count(),
            'Description' => $inspectionType->description,
        ]" />
    </div></div>

    <div class="card">
        <div class="card-header">
            <h5 class="card-title">Assigned sections</h5>
            @can('inspection-types.edit')
            <a href="{{ route('masters.inspection-types.sections', $inspectionType) }}" class="btn btn-sm btn-light-brand"><i class="feather-edit-3 me-1"></i>Manage</a>
            @endcan
        </div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Applies to</th><th style="width:60px">#</th><th>Section</th><th>Type</th><th>Required</th></tr></thead>
                <tbody>
                @forelse($globalSections as $def)
                    <tr>
                        <td class="text-muted">Global — all categories</td>
                        <td class="text-muted">{{ $def->sort_order }}</td>
                        <td class="fw-semibold"><i class="{{ $def->section?->icon ?? 'feather-layers' }} me-2 text-muted"></i>{{ $def->section?->name ?? '—' }}</td>
                        <td>{{ $def->section?->section_type ?? '—' }}</td>
                        <td>{{ $def->is_required ? 'Required' : '—' }}</td>
                    </tr>
                @empty
                    @if($specificSections->isEmpty())
                    <tr><td colspan="5" class="text-center py-5 text-muted">
                        No sections configured for this inspection type.
                        @can('inspection-types.edit')
                        <div class="mt-2"><a href="{{ route('masters.inspection-types.sections', $inspectionType) }}" class="btn btn-sm btn-primary"><i class="feather-plus me-1"></i>Configure sections</a></div>
                        @endcan
                    </td></tr>
                    @endif
                @endforelse
                @foreach($specificSections as $catId => $defs)
                    @php $catName = $defs->first()->category?->category_name ?? 'Unknown Category'; @endphp
                    @foreach($defs->sortBy('sort_order') as $def)
                    <tr>
                        <td>{{ $catName }}</td>
                        <td class="text-muted">{{ $def->sort_order }}</td>
                        <td class="fw-semibold"><i class="{{ $def->section?->icon ?? 'feather-layers' }} me-2 text-muted"></i>{{ $def->section?->name ?? '—' }}</td>
                        <td>{{ $def->section?->section_type ?? '—' }}</td>
                        <td>{{ $def->is_required ? 'Required' : '—' }}</td>
                    </tr>
                    @endforeach
                @endforeach
                </tbody>
            </table>
        </div></div>
        @can('inspection-types.edit')
        <div class="card-footer text-muted fs-12">These sections are auto-applied when a run is created for this type.</div>
        @endcan
    </div>
</x-ts.page>
@endsection
