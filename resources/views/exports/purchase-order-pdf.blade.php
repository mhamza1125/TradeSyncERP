<!DOCTYPE html>
<html lang="en">
<head>
<title>Purchase Order — {{ $purchaseOrder->po_number }}</title>
@include('exports.partials._pdf-head')
<style>
    .totals-box { width: 55%; margin-left: auto; border-collapse: collapse; margin-top: 12px; }
    .totals-box td { padding: 4px 8px; font-size: 9pt; border-bottom: 1px solid #e9ecef; }
    .totals-box td:last-child { text-align: right; font-weight: bold; }
    .totals-box .grand-row td { font-size: 11pt; font-weight: bold; color: #004E73; border-top: 2px solid #004E73; border-bottom: none; background: #F3F4F6; }
    .paid-row td { color: #155724; }
    .due-row td  { color: #721c24; }
</style>
</head>
<body>

@include('exports.partials._pdf-company-header')

@include('exports.partials._pdf-company-footer')

<div class="doc-banner">
    <table>
        <tr>
            <td>
                <div class="db-title">Purchase Order</div>
                <div class="db-sub">{{ $purchaseOrder->items->count() }} item{{ $purchaseOrder->items->count() !== 1 ? 's' : '' }}</div>
            </td>
            <td class="db-right">
                <div class="db-code">{{ $purchaseOrder->po_number }}</div>
                <div class="db-date">{{ $purchaseOrder->po_date->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
</div>

@include('exports.partials._pdf-facts', ['cols' => 3, 'wide' => ['Remarks'], 'items' => [
    'Supplier' => $purchaseOrder->supplier?->name ?? '—',
    'PO date' => $purchaseOrder->po_date->format('d M Y'),
    'Items' => $purchaseOrder->items->count().' line'.($purchaseOrder->items->count() !== 1 ? 's' : ''),
    'Remarks' => $purchaseOrder->remarks,
]])

{{-- Line Items --}}
<div class="section-heading">Items</div>
    <table class="data-table data-table-fixed">
        <thead>
            <tr>
                <th style="width:6%">#</th>
                <th style="width:50%">Description</th>
                <th class="text-right" style="width:14%">Qty</th>
                <th class="text-right" style="width:15%">Unit Price</th>
                <th class="text-right" style="width:15%">Total</th>
            </tr>
        </thead>
        <tbody>
            @forelse($purchaseOrder->items as $i => $item)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ Illuminate\Support\Str::limit($item->description, 70) }}</td>
                <td class="text-right">{{ number_format($item->quantity, 2) }}</td>
                <td class="text-right">{{ number_format($item->unit_price, 2) }}</td>
                <td class="text-right fw-bold">{{ number_format($item->total_amount, 2) }}</td>
            </tr>
            @empty
            <tr><td colspan="5" class="no-data">No items on this order.</td></tr>
            @endforelse
        </tbody>
    </table>

{{-- Totals --}}
<table class="totals-box">
    <tr class="grand-row">
        <td>Grand Total</td>
        <td>{{ number_format($purchaseOrder->total_amount, 2) }}</td>
    </tr>
</table>

</body>
</html>
