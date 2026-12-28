<!DOCTYPE html>
<html lang="en">
<head>
<title>Sample — {{ $sample->sample_code }}</title>
@include('exports.partials._pdf-head')
</head>
<body>

@include('exports.partials._pdf-company-header')

@include('exports.partials._pdf-company-footer')

<div class="doc-banner">
    <table>
        <tr>
            <td>
                <div class="db-title">Sample Report</div>
                <div class="db-sub">{{ $sample->product_name ?? $sample->sample_code }}</div>
            </td>
            <td class="db-right">
                <div class="db-code">{{ $sample->sample_code }}</div>
                <div class="db-date">Received: {{ $sample->receive_date->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
</div>

@include('exports.partials._pdf-facts', ['wide' => ['Remarks'], 'items' => [
    'Article' => $sample->article,
    'Reference' => $sample->sample_reference,
    'Category' => $sample->category?->category_name,
    'Status' => $sample->computedStatus(),
    'Receive date' => $sample->receive_date->format('d M Y'),
    'Alert days' => $sample->alert_days ? $sample->alert_days.' days' : null,
    'Customer' => $sample->customer?->display_name,
    'Supplier' => $sample->supplier?->name,
    'Source' => $sample->source,
    'Location' => $sample->physical_location,
    'Rack' => $sample->rack,
    'Position' => $sample->position,
    'Remarks' => $sample->remarks,
]])

@if($sample->variations->count())
<div class="section-heading">Variations</div>
    <table class="data-table data-table-fixed">
        <thead>
            <tr>
                <th style="width:8%">#</th>
                <th style="width:36%">Color</th>
                <th style="width:32%">Size</th>
                <th class="text-right" style="width:24%">Quantity</th>
            </tr>
        </thead>
        <tbody>
            @foreach($sample->variations as $i => $v)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $v->color->name ?? $v->color_id ?? '—' }}</td>
                <td>{{ $v->size->name ?? $v->size_id ?? '—' }}</td>
                <td class="text-right">{{ number_format($v->quantity) }}</td>
            </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="text-right">Total Quantity</td>
                <td class="text-right">{{ number_format($sample->variations->sum('quantity')) }}</td>
            </tr>
        </tfoot>
    </table>
@endif

</body>
</html>
