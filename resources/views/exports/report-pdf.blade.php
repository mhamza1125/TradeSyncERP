<!DOCTYPE html>
<html lang="en">
<head><title>{{ $report->title }}</title>@include('exports.partials._pdf-head')
@if(count($report->columns) > 6)<style>@@page { size: A4 landscape; }</style>@endif
<style>.data-table td, .data-table th { font-size: {{ count($report->columns) > 12 ? 6.5 : 7.5 }}pt !important; padding: 3px 5px !important; }</style></head>
<body>
@include('exports.partials._pdf-company-header')
@include('exports.partials._pdf-company-footer')
<div class="doc-banner"><table><tr><td><div class="db-title">{{ $report->title }}</div><div class="db-sub">{{ $report->subtitle }}</div></td></tr></table></div>
<table class="data-table">
    <thead><tr>@foreach($report->columns as $k => $c)<th class="{{ $report->isMoney($k) ? 'text-right' : '' }}">{{ $c[0] }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach($report->rows as $row)
        <tr>@foreach($report->columns as $k => $c)<td class="{{ $report->isMoney($k) ? 'text-right' : '' }}" style="{{ $row['style'] ? 'font-weight:bold;' : '' }}{{ $row['style'] === 'total' ? 'border-top:1px solid #333;' : '' }}{{ $loop->first && $row['level'] ? 'padding-left:'.(5 + $row['level'] * 10).'px !important;' : '' }}">{{ $report->text($row, $k) }}</td>@endforeach</tr>
    @endforeach
    </tbody>
</table>
@foreach($report->notes as $note)<p style="margin-top:8px; font-size:8pt">{{ $note }}</p>@endforeach
</body>
</html>
