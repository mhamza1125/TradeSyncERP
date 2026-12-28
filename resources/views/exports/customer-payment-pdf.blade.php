<!DOCTYPE html>
<html lang="en">
<head>
<title>Payment Receipt #{{ $payment->id }}</title>
@include('exports.partials._pdf-head')
<style>
    .pdf-header { padding-bottom: 10px; }
    .receipt-box {
        border: 1px solid #c8d6f0;
        border-radius: 4px;
        padding: 14px 16px;
        background: #F3F4F6;
        margin-bottom: 14px;
    }
    .amount-highlight {
        font-size: 18pt;
        font-weight: bold;
        color: #004E73;
    }
    .gain { color: #155724; }
    .loss { color: #721c24; }
    .deduct { color: #721c24; }
    .final-row td { font-size: 11pt; font-weight: bold; color: #004E73; border-top: 2px solid #004E73 !important; background: #F3F4F6; }
</style>
</head>
<body>

@include('exports.partials._pdf-company-header')

@include('exports.partials._pdf-company-footer')

<div class="doc-banner">
    <table>
        <tr>
            <td>
                <div class="db-title">Payment Receipt</div>
                <div class="db-sub">{{ $payment->customer?->display_name ?? 'Deleted Customer' }}</div>
            </td>
            <td class="db-right">
                <div class="db-code">
                    @if($payment->invoice_reference)
                        Invoice Reference: {{ $payment->invoice_reference }}
                    @else
                        Payment #{{ $payment->id }}
                    @endif
                </div>
                <div class="db-date">{{ \Carbon\Carbon::parse($payment->payment_date)->format('d M Y') }}</div>
            </td>
        </tr>
    </table>
</div>

{{-- Received from (named in the banner) and the receipt's facts --}}
@include('exports.partials._pdf-facts', ['wide' => ['Remarks'], 'items' => [
    'Contact person' => $payment->customer?->contact_person,
    'Account' => $payment->account?->account_name ?? '—',
    'Currency' => $payment->foreign_currency,
    'Status' => 'Completed',
    'Remarks' => $payment->remarks,
]])

{{-- FC + PKR Details --}}
<table class="two-col">
    <tr>
        <td>
            <div class="receipt-box">
                <h3 style="font-size:8pt; font-weight:bold; text-transform:uppercase; color:#546e7a; letter-spacing:0.4px; margin-bottom:10px;">Foreign Currency Details</h3>
                <table class="info-grid">
                    <tr>
                        <td class="info-label">Currency</td>
                        <td class="info-value">{{ $payment->foreign_currency }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Invoiced Amount</td>
                        <td class="info-value">{{ number_format($payment->invoiced_amount_fc, 2) }} {{ $payment->foreign_currency }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Received (FC)</td>
                        <td class="info-value">{{ number_format($payment->received_fc, 2) }} {{ $payment->foreign_currency }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Deduction (FC)</td>
                        <td class="info-value {{ $payment->deduction_fc > 0 ? 'loss' : '' }}">
                            {{ number_format($payment->deduction_fc, 2) }}
                        </td>
                    </tr>
                    <tr>
                        <td class="info-label">W/H Tax Deduction ({{ number_format($payment->wh_tax_percent, 2) }}%)</td>
                        <td class="info-value deduct">- {{ number_format($payment->wh_tax_amount_fc, 2) }}</td>
                    </tr>
                    @php $netFc = $payment->received_fc - $payment->wh_tax_amount_fc; @endphp
                    <tr>
                        <td class="info-label">Net FC After W/H Tax</td>
                        <td class="info-value">{{ number_format($netFc, 2) }} {{ $payment->foreign_currency }}</td>
                    </tr>
                    @if($payment->received_fc > 0)
                    @php
                        $fcWords = \App\Helpers\NumberToWords::convert(
                            (float) $payment->received_fc,
                            \App\Helpers\NumberToWords::currencyName($payment->foreign_currency ?? 'USD'),
                            \App\Helpers\NumberToWords::subunitName($payment->foreign_currency ?? 'USD')
                        );
                    @endphp
                    <tr>
                        <td colspan="2" class="fs-italic text-muted" style="font-size:7.5pt; padding-top:6px;">{{ $fcWords }}</td>
                    </tr>
                    @endif
                </table>
            </div>
        </td>
        <td>
            <div class="receipt-box">
                <h3 style="font-size:8pt; font-weight:bold; text-transform:uppercase; color:#546e7a; letter-spacing:0.4px; margin-bottom:10px;">PKR Details</h3>
                <table class="info-grid">
                    <tr>
                        <td class="info-label">Exchange Rate</td>
                        <td class="info-value">{{ number_format($payment->exchange_rate, 4) }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Expected PKR (after W/H Tax)</td>
                        <td class="info-value">{{ number_format($payment->expected_pkr, 2) }}</td>
                    </tr>
                    <tr>
                        <td class="info-label">Remittance Charges</td>
                        <td class="info-value deduct">- {{ number_format($payment->remittance_charges, 2) }}</td>
                    </tr>
                    <tr class="final-row">
                        <td class="info-label">Final PKR Received</td>
                        <td class="info-value" style="font-size:11pt;">{{ number_format($payment->actual_pkr_received, 2) }}</td>
                    </tr>
                    @if($payment->actual_pkr_received > 0)
                    @php
                        $pkrWords = \App\Helpers\NumberToWords::convert(
                            (float) $payment->actual_pkr_received,
                            \App\Helpers\NumberToWords::currencyName('PKR'),
                            \App\Helpers\NumberToWords::subunitName('PKR')
                        );
                    @endphp
                    <tr>
                        <td colspan="2" class="fs-italic text-muted" style="font-size:7.5pt; padding-top:6px;">{{ $pkrWords }}</td>
                    </tr>
                    @endif
                </table>
            </div>
        </td>
    </tr>
</table>

</body>
</html>
