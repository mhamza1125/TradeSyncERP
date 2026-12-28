@extends('index')

@section('title', 'AQL Calculation - TradeSyncERP')

@section('content')
<x-ts.page :title="$aqlCalculation->title" :status="$aqlCalculation->verdict" :crumbs="['AQL Calculator' => route('tools.aql-calculator.index'), $aqlCalculation->title]">
    <x-slot:actions>
        @can('aql-calculator.edit')
        <a href="{{ route('tools.aql-calculator.edit', $aqlCalculation) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
        @endcan
        <div class="dropdown">
            <button class="btn btn-light-brand dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">More</button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('tools.aql-calculator.export-pdf', $aqlCalculation) }}" target="_blank"><i class="feather-download me-2"></i>Export PDF</a></li>
                @can('aql-calculator.delete')
                <li><hr class="dropdown-divider"></li>
                <li><form action="{{ route('tools.aql-calculator.destroy', $aqlCalculation) }}" method="POST" onsubmit="return confirm('Delete this AQL calculation? This cannot be undone.')">
                    @csrf @method('DELETE')
                    <button class="dropdown-item text-danger" type="submit"><i class="feather-trash-2 me-2"></i>Delete calculation</button>
                </form></li>
                @endcan
            </ul>
        </div>
    </x-slot:actions>

    <div class="card"><div class="card-body">
        <x-ts.facts :wide="['Notes']" :items="[
            'Lot size' => number_format($aqlCalculation->lot_size).' units',
            'Inspection level' => $aqlCalculation->inspection_level,
            'Code letter' => $aqlCalculation->code_letter,
            'Base sample (n)' => $aqlCalculation->sample_size,
            'Saved' => $aqlCalculation->created_at->format('d M Y, h:i A'),
            'Notes' => $aqlCalculation->notes,
        ]" />
    </div></div>

    <div class="card">
        <div class="card-header"><h5 class="card-title">Sampling plan</h5></div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Defect type</th><th class="text-end">AQL level</th><th class="text-end">Sample size</th><th class="text-end">Accept (Ac)</th><th class="text-end">Reject (Re)</th><th class="text-end">Found</th><th>Status</th></tr></thead>
                <tbody>
                @foreach([
                    ['label' => 'Critical', 'aql' => $aqlCalculation->aql_critical, 'ac' => $aqlCalculation->ac_critical, 're' => $aqlCalculation->re_critical, 'found' => $aqlCalculation->found_critical],
                    ['label' => 'Major', 'aql' => $aqlCalculation->aql_major, 'ac' => $aqlCalculation->ac_major, 're' => $aqlCalculation->re_major, 'found' => $aqlCalculation->found_major],
                    ['label' => 'Minor', 'aql' => $aqlCalculation->aql_minor, 'ac' => $aqlCalculation->ac_minor, 're' => $aqlCalculation->re_minor, 'found' => $aqlCalculation->found_minor],
                ] as $row)
                    @php
                        $status = 'Pending';
                        if ($row['found'] > 0 && $row['ac'] !== null) {
                            $status = $row['found'] > $row['ac'] ? 'Fail' : 'Pass';
                        }
                    @endphp
                    <tr>
                        <td><x-status-chip :status="$row['label']" kind="severity" /></td>
                        <td class="text-end">{{ $row['aql'] === 'not_allowed' ? 'Not Allowed' : ($row['aql'] ?? '—') }}</td>
                        <td class="text-end fw-semibold">{{ $aqlCalculation->sample_size ?? '—' }}</td>
                        <td class="text-end">{{ $row['ac'] ?? '—' }}</td>
                        <td class="text-end">{{ $row['re'] ?? '—' }}</td>
                        <td class="text-end">{{ $row['found'] }}</td>
                        <td><x-status-chip :status="$status" /></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div></div>
    </div>

    @if($aqlCalculation->variations)
    @php
        $variationTotalQty = collect($aqlCalculation->variations)->sum('qty');
        $variationTotalInspect = collect($aqlCalculation->variations)->sum('inspect_qty');
    @endphp
    <div class="card">
        <div class="card-header">
            <h5 class="card-title">Variations</h5>
            <span class="text-muted fs-12">Distributed across base n = {{ $aqlCalculation->sample_size ?? '—' }}</span>
        </div>
        <div class="card-body p-0"><div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead><tr><th>Color</th><th>Size</th><th class="text-end">Ordered qty</th><th class="text-end">Share %</th><th class="text-end">Inspect qty</th></tr></thead>
                <tbody>
                @foreach($aqlCalculation->variations as $row)
                    <tr>
                        <td>{{ $row['color'] ?: '—' }}</td>
                        <td>{{ $row['size'] ?: '—' }}</td>
                        <td class="text-end">{{ number_format($row['qty'] ?? 0) }}</td>
                        <td class="text-end text-muted">{{ $variationTotalQty > 0 ? number_format((($row['qty'] ?? 0) / $variationTotalQty) * 100, 1).'%' : '—' }}</td>
                        <td class="text-end fw-semibold">{{ $row['inspect_qty'] ?? 0 }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot>
                    <tr class="fw-semibold">
                        <td colspan="2" class="text-end text-muted">Total</td>
                        <td class="text-end">{{ number_format($variationTotalQty) }}</td>
                        <td class="text-end">100%</td>
                        <td class="text-end">{{ number_format($variationTotalInspect) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div></div>
    </div>
    @endif
</x-ts.page>
@endsection
