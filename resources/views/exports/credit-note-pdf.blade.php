<!DOCTYPE html>
<html lang="en">
<head><title>{{ $note->number }}</title>@include('exports.partials._pdf-head')</head>
<body>
@include('exports.partials._pdf-company-header')
@include('exports.partials._pdf-company-footer')
<div class="doc-banner"><table><tr>
    <td><div class="db-title">Credit note</div><div class="db-sub">{{ $note->doc_status === 'Posted' ? '' : strtoupper($note->doc_status) }}</div></td>
    <td class="db-right"><div class="db-code">{{ $note->number }}</div><div class="db-date">{{ $note->credit_date->format('d M Y') }}</div></td>
</tr></table></div>
<table class="info-grid">
    <tr><td class="info-label">Customer</td><td class="info-value">{{ $note->invoice->customer?->display_name }}</td></tr>
    <tr><td class="info-label">For invoice</td><td class="info-value">{{ $note->invoice->invoice_number }}, {{ $note->invoice->invoice_date->format('d M Y') }}</td></tr>
    <tr><td class="info-label">Reason</td><td class="info-value">{{ $note->reason }}</td></tr>
</table>
<p style="margin-top:14px; font-size:12pt"><strong>{{ $note->invoice->currency }} @money($note->amount)</strong><br><span style="font-size:9pt">{{ \App\Support\AmountInWords::of($note->amount, $note->invoice->currency) }}</span></p>
</body>
</html>
