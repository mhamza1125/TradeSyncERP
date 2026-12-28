<!DOCTYPE html>
<html lang="en">
<head>
<title>Movement #{{ $movement->id }}</title>
@include('exports.partials._pdf-head')
</head>
<body>

@include('exports.partials._pdf-company-header')

@include('exports.partials._pdf-company-footer')

@php
    $totalSamples = $movement->items->pluck('sample_id')->unique()->count();
    $totalQty     = $movement->items->sum('quantity');
    $returnedCount = $movement->items->filter(fn ($i) => $i->effectiveStatus() === 'Returned')->count();
    $overdueCount  = $movement->items->filter(fn ($i) => $i->effectiveStatus() === 'Overdue')->count();
    $issuedCount   = $movement->items->count() - $returnedCount - $overdueCount;
@endphp

{{-- Document banner --}}
<div class="doc-banner">
    <table>
        <tr>
            <td>
                <div class="db-title">Sample Movement</div>
                <div class="db-sub">{{ $totalSamples }} sample{{ $totalSamples !== 1 ? 's' : '' }} &middot; {{ $movement->employees->pluck('employee_name')->implode(', ') ?: 'No assignees' }}</div>
            </td>
            <td class="db-right">
                <div class="db-code">MVT-{{ $movement->id }}</div>
                <div class="db-date">{{ \Carbon\Carbon::parse($movement->issue_date)->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
</div>

@include('exports.partials._pdf-facts', ['wide' => ['Remarks'], 'items' => [
    'Status' => $movement->status,
    'Total quantity' => number_format($totalQty),
    'Item breakdown' => $issuedCount.' Issued · '.$returnedCount.' Returned'.($overdueCount ? ' · '.$overdueCount.' Overdue' : ''),
    'Issue date' => \Carbon\Carbon::parse($movement->issue_date)->format('d M Y'),
    'Expected return' => $movement->expected_return_date ? \Carbon\Carbon::parse($movement->expected_return_date)->format('d M Y') : null,
    'Actual return' => $movement->actual_return_date ? \Carbon\Carbon::parse($movement->actual_return_date)->format('d M Y') : null,
    'Alert days' => $movement->alert_days ? $movement->alert_days.' days' : null,
    'Order number' => $movement->order_number,
    'Inspection type' => $movement->inspectionType?->name,
    'Recipient' => ($movement->recipient_type && $movement->recipient_name) ? $movement->recipient_name.' ('.$movement->recipient_type.')' : 'Not specified',
    'Linked inspection run' => $movement->inspectionRun
        ? ($movement->inspectionRun?->inspection?->report_number ?? 'Run #'.$movement->inspection_run_id).' · Run #'.($movement->inspectionRun->run_number ?? $movement->inspectionRun->id)
        : 'Not linked',
    'Remarks' => $movement->remarks,
]])

{{-- Items --}}
<div class="section-heading">Sample items</div>
    <table class="data-table data-table-fixed">
        <thead>
            <tr>
                <th style="width:4%">#</th>
                <th style="width:12%">Sample Code</th>
                <th style="width:22%">Product Name</th>
                <th style="width:16%">Customer</th>
                <th style="width:13%">Variation</th>
                <th class="text-right" style="width:6%">Qty</th>
                <th style="width:13%">Status</th>
                <th style="width:14%">Return Date</th>
            </tr>
        </thead>
        <tbody>
            @forelse($movement->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td class="fw-bold">{{ $item->sample?->sample_code ?? 'Removed' }}</td>
                <td>{{ Illuminate\Support\Str::limit($item->sample?->product_name ?? '—', 22) }}</td>
                <td class="text-muted">{{ Illuminate\Support\Str::limit($item->sample?->customer?->display_name ?? '—', 18) }}</td>
                <td class="text-muted">
                    {{ collect([$item->variation?->color?->name, $item->variation?->size?->name])->filter()->implode(' / ') ?: '—' }}
                </td>
                <td class="text-right">{{ $item->quantity }}</td>
                <td class="text-center">
                    @php $is = $item->effectiveStatus(); $isc = match($is) { 'Returned'=>'success','Overdue'=>'danger', default=>'primary' }; @endphp
                    <span class="badge badge-{{ $isc }}">{{ $is }}</span>
                </td>
                <td>{{ $item->actual_return_date ? \Carbon\Carbon::parse($item->actual_return_date)->format('d M Y') : '—' }}</td>
            </tr>
            @empty
            <tr><td colspan="8" class="no-data">No items recorded.</td></tr>
            @endforelse
        </tbody>
    </table>

</body>
</html>
