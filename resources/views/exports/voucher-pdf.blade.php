@php use App\Services\Accounting\Money; $foreign = $voucher->currency !== 'PKR'; $journal = in_array($voucher->type, ['JV', 'OB'], true); @endphp
<!DOCTYPE html>
<html lang="en">
<head>
<title>{{ $voucher->number }}</title>
@include('exports.partials._pdf-head')
</head>
<body>
@include('exports.partials._pdf-watermark', ['status' => $voucher->doc_status])
@include('exports.partials._pdf-company-header')
@include('exports.partials._pdf-company-footer')
<div class="doc-banner"><table><tr>
    <td><div class="db-title">{{ \App\Models\Voucher::TYPES[$voucher->type] }}</div><div class="db-sub">{{ $voucher->doc_status === 'Posted' ? '' : strtoupper($voucher->doc_status).' — not a valid payment document' }}</div></td>
    <td class="db-right"><div class="db-code">{{ $voucher->number }}</div><div class="db-date">{{ $voucher->voucher_date->format('d M Y') }}</div></td>
</tr></table></div>
@include('exports.partials._pdf-facts', ['wide' => ['Description', 'Reversed', 'Cancelled'], 'items' => [
    ($voucher->type === 'CONTRA' ? 'From account' : ($voucher->isReceipt() ? 'Received in' : 'Paid from')) => $voucher->account?->account_name,
    'To account' => $voucher->toAccount ? $voucher->toAccount->account_name.' ('.$voucher->toAccount->currency.' '.\App\Services\Accounting\Money::format($voucher->to_amount).')' : null,
    ($voucher->isReceipt() ? 'Received from' : 'Paid to') => $voucher->paid_to,
    'Cheque / reference' => $voucher->cheque_no ? $voucher->cheque_no.($voucher->cheque_date ? ', dated '.$voucher->cheque_date->format('d M Y') : '') : null,
    'Description' => $voucher->narration,
    $voucher->doc_status => in_array($voucher->doc_status, ['Reversed', 'Cancelled'], true)
        ? ($voucher->reversed_on?->format('d M Y') ?? $voucher->cancelled_at?->format('d M Y')).($voucher->status_reason ? ' — '.$voucher->status_reason : '')
        : null,
]])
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
    @foreach(['Prepared by' => $voucher->creator?->name, 'Approved by' => $voucher->approvedBy?->name, ($journal || $voucher->type === 'CONTRA' ? 'Checked by' : ($voucher->isReceipt() ? 'Paid by' : 'Received by')) => null] as $label => $name)
    <td style="width:33%; padding:0 12px"><div style="height:14px">{{ $name }}</div><div style="border-top:1px solid #444; padding-top:4px">{{ $label }}</div></td>
    @endforeach
</tr></table>
</body>
</html>
