<!DOCTYPE html>
<html lang="en">
<head>
<title>Customer Order — {{ $order->order_code }}</title>
@include('exports.partials._pdf-head')
</head>
<body>

@include('exports.partials._pdf-company-header')
@include('exports.partials._pdf-company-footer')

{{-- Banner: what it is, whose, its number and date. Then the facts once, in one grid. --}}
<div class="doc-banner">
    <table>
        <tr>
            <td>
                <div class="db-title">Customer Order</div>
                <div class="db-sub">{{ $order->customer?->display_name ?? '—' }} · {{ $order->status }}</div>
            </td>
            <td class="db-right">
                <div class="db-code">{{ $order->order_code }}</div>
                <div class="db-date">{{ $order->order_date->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
</div>

@include('exports.partials._pdf-facts', ['wide' => ['Remarks'], 'items' => [
    'Order number' => $order->order_number,
    'Brand' => $order->customer?->display_name,
    'Contact person' => $order->customer?->contact_person,
    'Supplier' => $order->supplier?->name,
    'Order date' => $order->order_date->format('d M Y'),
    'ETD' => $order->required_by?->format('d M Y'),
    'Status' => $order->status,
    'Items' => $order->items->count().' lines · '.number_format($order->items->sum('quantity')).' pcs',
    'Remarks' => $order->remarks,
]])

<div class="section-heading">Order items</div>
<table class="data-table data-table-fixed">
    <thead>
        <tr>
            <th style="width:6%">#</th>
            <th style="width:30%">Product category</th>
            <th class="text-right" style="width:14%">Quantity</th>
            <th style="width:50%">Description</th>
        </tr>
    </thead>
    <tbody>
        @forelse($order->items as $i => $item)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $item->productCategory->category_name ?? '—' }}</td>
            <td class="text-right">{{ number_format($item->quantity ?? 0) }}</td>
            <td class="text-muted">{{ $item->description ?: '—' }}</td>
        </tr>
        @empty
        <tr><td colspan="4" class="no-data">No items on this order.</td></tr>
        @endforelse
    </tbody>
    @if($order->items->isNotEmpty())
    <tfoot><tr><td colspan="2">Total</td><td class="text-right">{{ number_format($order->items->sum('quantity')) }}</td><td></td></tr></tfoot>
    @endif
</table>

</body>
</html>
