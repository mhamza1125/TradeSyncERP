<!DOCTYPE html>
<html lang="en">
<head>
<title>Customer Profile — {{ $customer->display_name }}</title>
@include('exports.partials._pdf-head')
</head>
<body>

@include('exports.partials._pdf-company-header')

@include('exports.partials._pdf-company-footer')

<div class="doc-banner">
    <table>
        <tr>
            <td>
                <div class="db-title">Customer Profile</div>
                <div class="db-sub">{{ $customer->display_name }}</div>
            </td>
            <td class="db-right">
                @if($customer->status)
                    <span style="background:#d4edda; color:#155724; padding:3px 8px; border-radius:3px; font-size:8pt; font-weight:bold;">Active</span>
                @else
                    <span style="background:#f8d7da; color:#721c24; padding:3px 8px; border-radius:3px; font-size:8pt; font-weight:bold;">Inactive</span>
                @endif
                <div class="db-date" style="margin-top:6px;">Customer since {{ $customer->created_at->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
</div>

@include('exports.partials._pdf-facts', ['wide' => ['Address'], 'items' => [
    'Brand / trading name' => $customer->brand,
    'Legal customer name' => $customer->customer_name,
    'Contact person' => $customer->contact_person,
    'Currency' => $customer->currency?->currency_code ?? 'PKR',
    'Account status' => $customer->status ? 'Active' : 'Inactive',
    'Customer since' => $customer->created_at->format('d M Y'),
    'Payments recorded' => $customer->payments->count(),
    'Total PKR received' => number_format($customer->payments->sum('actual_pkr_received'), 2),
    'Address' => $customer->address,
]])

@if($customer->payments->count())
<div class="section-heading">Recent Payments</div>
        <table class="data-table data-table-fixed">
            <thead>
                <tr>
                    <th style="width:13%">Date</th>
                    <th style="width:20%">Invoice Ref</th>
                    <th style="width:11%">Currency</th>
                    <th class="text-right" style="width:16%">Received (FC)</th>
                    <th class="text-right" style="width:18%">PKR Received</th>
                    <th class="text-right" style="width:22%">Exchange Rate</th>
                </tr>
            </thead>
            <tbody>
                @foreach($customer->payments as $payment)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($payment->payment_date)->format('d M Y') }}</td>
                    <td>{{ Illuminate\Support\Str::limit($payment->invoice_reference ?? '—', 20) }}</td>
                    <td>{{ $payment->foreign_currency }}</td>
                    <td class="text-right">{{ number_format($payment->received_fc, 2) }}</td>
                    <td class="text-right fw-bold">{{ number_format($payment->actual_pkr_received, 2) }}</td>
                    <td class="text-right text-muted">{{ number_format($payment->exchange_rate, 4) }}</td>
                </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="text-right">Total PKR Received</td>
                    <td class="text-right">{{ number_format($customer->payments->sum('actual_pkr_received'), 2) }}</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
@endif

</body>
</html>
