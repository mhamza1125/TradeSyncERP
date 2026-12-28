<!DOCTYPE html>
<html lang="en">
<head>
<title>AQL Calculation — {{ $aqlCalculation->title }}</title>
@include('exports.partials._pdf-head')
</head>
<body>

@include('exports.partials._pdf-company-header')

@include('exports.partials._pdf-company-footer')

<div class="doc-banner">
    <table>
        <tr>
            <td>
                <div class="db-title">AQL Sampling Plan</div>
                <div class="db-sub">{{ $aqlCalculation->title }}</div>
            </td>
            <td class="db-right">
                <div class="db-code">#{{ $aqlCalculation->id }}</div>
                <div class="db-date">{{ $aqlCalculation->created_at->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
</div>

@include('exports.partials._pdf-facts', ['wide' => ['Notes'], 'items' => [
    'Lot size' => number_format($aqlCalculation->lot_size).' units',
    'Inspection level' => $aqlCalculation->inspection_level,
    'Code letter' => $aqlCalculation->code_letter ?? '—',
    'Base sample (n)' => $aqlCalculation->sample_size ?? '—',
    'Overall verdict' => $aqlCalculation->verdict,
    'Saved on' => $aqlCalculation->created_at->format('d M Y, h:i A'),
    'Notes' => $aqlCalculation->notes,
]])

<div class="section-heading">Sampling plan</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Defect Type</th>
                <th class="text-center">AQL Level</th>
                <th class="text-center">Sample Size</th>
                <th class="text-center">Accept (Ac)</th>
                <th class="text-center">Reject (Re)</th>
                <th class="text-center">Found</th>
                <th class="text-center">Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach([
                ['label' => 'Critical', 'badge' => 'danger', 'aql' => $aqlCalculation->aql_critical, 'ac' => $aqlCalculation->ac_critical, 're' => $aqlCalculation->re_critical, 'found' => $aqlCalculation->found_critical],
                ['label' => 'Major', 'badge' => 'warning', 'aql' => $aqlCalculation->aql_major, 'ac' => $aqlCalculation->ac_major, 're' => $aqlCalculation->re_major, 'found' => $aqlCalculation->found_major],
                ['label' => 'Minor', 'badge' => 'info', 'aql' => $aqlCalculation->aql_minor, 'ac' => $aqlCalculation->ac_minor, 're' => $aqlCalculation->re_minor, 'found' => $aqlCalculation->found_minor],
            ] as $row)
            <tr>
                <td><span class="badge badge-{{ $row['badge'] }}">{{ $row['label'] }}</span></td>
                <td class="text-center">{{ $row['aql'] === 'not_allowed' ? 'Not Allowed' : ($row['aql'] ?? '—') }}</td>
                <td class="text-center fw-bold">{{ $aqlCalculation->sample_size ?? '—' }}</td>
                <td class="text-center">{{ $row['ac'] ?? '—' }}</td>
                <td class="text-center">{{ $row['re'] ?? '—' }}</td>
                <td class="text-center">{{ $row['found'] }}</td>
                <td class="text-center">
                    @php
                        $status = 'Pending'; $badgeCls = 'badge-secondary';
                        if ($row['found'] > 0 && $row['ac'] !== null) {
                            if ($row['found'] > $row['ac']) { $status = 'Fail'; $badgeCls = 'badge-danger'; }
                            else { $status = 'Pass'; $badgeCls = 'badge-success'; }
                        }
                    @endphp
                    <span class="badge {{ $badgeCls }}">{{ $status }}</span>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>

@if($aqlCalculation->variations)
@php
    $variationTotalQty = collect($aqlCalculation->variations)->sum('qty');
    $variationTotalInspect = collect($aqlCalculation->variations)->sum('inspect_qty');
@endphp
<div class="section-heading">Variations — distributed across base n = {{ $aqlCalculation->sample_size ?? '—' }}</div>
    <table class="data-table">
        <thead>
            <tr>
                <th>Color</th>
                <th>Size</th>
                <th class="text-center">Ordered Qty</th>
                <th class="text-center">Share %</th>
                <th class="text-center">Inspect Qty</th>
            </tr>
        </thead>
        <tbody>
            @foreach($aqlCalculation->variations as $row)
            <tr>
                <td>{{ $row['color'] ?: '—' }}</td>
                <td>{{ $row['size'] ?: '—' }}</td>
                <td class="text-center">{{ number_format($row['qty'] ?? 0) }}</td>
                <td class="text-center text-muted">{{ $variationTotalQty > 0 ? number_format((($row['qty'] ?? 0) / $variationTotalQty) * 100, 1).'%' : '—' }}</td>
                <td class="text-center fw-bold">{{ $row['inspect_qty'] ?? 0 }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" class="text-right" style="text-align:right; color:#888; font-size:7.5pt;">Total</td>
                <td class="text-center">{{ number_format($variationTotalQty) }}</td>
                <td class="text-center">100%</td>
                <td class="text-center">{{ number_format($variationTotalInspect) }}</td>
            </tr>
        </tfoot>
    </table>
@endif

</body>
</html>
