@php use App\Services\Accounting\Money; $foreign = $voucher->currency !== 'PKR'; $journal = in_array($voucher->type, ['JV', 'OB'], true); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<title>{{ $voucher->number }}</title>
@include('exports.partials._pdf-head')
</head>
<body>
@include('exports.partials._pdf-company-header')
@include('exports.partials._pdf-company-footer')
<div class="doc-banner"><table><tr>
    <td><div class="db-title">{{ \App\Models\Voucher::TYPES[$voucher->type] }}</div><div class="db-sub">{{ $voucher->doc_status === 'Posted' ? '' : strtoupper($voucher->doc_status).' — not a valid payment document' }}</div></td>
    <td class="db-right"><div class="db-code">{{ $voucher->number }}</div><div class="db-date">{{ $voucher->voucher_date->format('d M Y') }}</div></td>
</tr></table></div>
<table class="info-grid" style="margin-bottom:10px">
    @if($voucher->account)<tr><td class="info-label">{{ $voucher->type === 'CONTRA' ? 'From account' : ($voucher->isReceipt() ? 'Received in' : 'Paid from') }}</td><td class="info-value">{{ $voucher->account->account_name }}</td></tr>@endif
    @if($voucher->toAccount)<tr><td class="info-label">To account</td><td class="info-value">{{ $voucher->toAccount->account_name }} ({{ $voucher->toAccount->currency }} @money($voucher->to_amount))</td></tr>@endif
    @if($voucher->paid_to)<tr><td class="info-label">{{ $voucher->isReceipt() ? 'Received from' : 'Paid to' }}</td><td class="info-value">{{ $voucher->paid_to }}</td></tr>@endif
    @if($voucher->cheque_no)<tr><td class="info-label">Cheque / reference</td><td class="info-value">{{ $voucher->cheque_no }}{{ $voucher->cheque_date ? ', dated '.$voucher->cheque_date->format('d M Y') : '' }}</td></tr>@endif
    @if($voucher->narration)<tr><td class="info-label">Description</td><td class="info-value">{{ $voucher->narration }}</td></tr>@endif
</table>
@if($voucher->lines->isNotEmpty())
<table class="data-table">
    <thead><tr><th>Account</th><th>Details</th><th class="text-right">Debit ({{ $journal ? 'PKR' : $voucher->currency }})</th><th class="text-right">Credit ({{ $journal ? 'PKR' : $voucher->currency }})</th></tr></thead>
    <tbody>
    @foreach($voucher->lines as $line)
        @php $own = ! $journal && $line->currency === $voucher->currency; @endphp
        <tr><td>{{ $line->ledgerAccount->label }}</td>
            <td>{{ implode(' — ', array_filter([$line->party_type ? ($names["{$line->party_type}:{$line->party_id}"] ?? null) : null, $line->description])) }}@if(! $own && $line->currency !== 'PKR') ({{ $line->currency }} @money(Money::add($line->debit, $line->credit)))@endif</td>
            @foreach(['debit', 'credit'] as $side) @php $v = $own ? $line->$side : $line->{"base_$side"}; @endphp
            <td class="text-right">{{ Money::isZero($v) ? '' : Money::format($v) }}</td> @endforeach
        </tr>
    @endforeach
    </tbody>
</table>
@endif
<p style="margin-top:12px; font-size:11pt"><strong>{{ $voucher->currency }} @money($voucher->total)</strong><br>{{ \App\Support\AmountInWords::of($voucher->total, $voucher->currency) }}
@if($foreign)<br><span style="font-size:8pt">Rate {{ rtrim(rtrim($voucher->exchange_rate, '0'), '.') }}, PKR @money($voucher->base_total)</span>@endif</p>
<table style="width:100%; margin-top:60px; font-size:9pt; text-align:center"><tr>
    @foreach(['Prepared by' => $voucher->creator?->name, 'Approved by' => $voucher->approvedBy?->name, 'Received by' => null] as $label => $name)
    <td style="width:33%; padding:0 12px"><div style="height:14px">{{ $name }}</div><div style="border-top:1px solid #444; padding-top:4px">{{ $label }}</div></td>
    @endforeach
</tr></table>
</body>
</html>
