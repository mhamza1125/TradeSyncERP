@php use App\Services\Accounting\Money; @endphp
<!DOCTYPE html>
<html lang="en">
<head><title>Payslips {{ $run->monthName() }}</title>@include('exports.partials._pdf-head')</head>
<body>
@include('exports.partials._pdf-watermark', ['status' => $run->doc_status])
@include('exports.partials._pdf-company-footer')
@foreach($lines as $line)
<div @if(! $loop->last) style="page-break-after:always" @endif>
@include('exports.partials._pdf-company-header')
<div class="doc-banner"><table><tr>
    <td><div class="db-title">Payslip {{ $run->monthName() }}</div><div class="db-sub">{{ $run->doc_status === 'Posted' ? '' : strtoupper($run->doc_status).' — not final' }}</div></td>
    <td class="db-right"><div class="db-code">{{ $line->employee->employee_name }}</div><div class="db-date">{{ $run->number }}</div></td>
</tr></table></div>
<table style="width:100%; margin-bottom:10px"><tr>
    @foreach([['Department' => $line->department ?: '—', 'Designation' => $line->designation ?: '—', 'Days employed' => "{$line->employed_days} of {$line->month_days}"],
        ['Absent / unpaid leave' => (float) $line->absent_days.' / '.(float) $line->unpaid_leave_days.' days', 'Paid leave' => (float) $line->paid_leave_days.' days', 'Late' => "{$line->late_minutes} minutes"]] as $half)
    <td style="width:50%; vertical-align:top"><table class="info-grid">@foreach($half as $k => $v)<tr><td class="info-label">{{ $k }}</td><td class="info-value">{{ $v }}</td></tr>@endforeach</table></td>
    @endforeach
</tr></table>
<table style="width:100%; border-collapse:collapse"><tr>
    @foreach([['Earnings', $line->components->filter->isEarning(), $line->earnings], ['Deductions', $line->components->reject->isEarning(), $line->deductions]] as [$title, $parts, $total])
    <td style="width:50%; vertical-align:top; padding:0 4px"><table class="data-table"><thead><tr><th>{{ $title }}</th><th class="text-right">PKR</th></tr></thead><tbody>
        @foreach($parts as $p) @if($p->kind === 'basic' || ! Money::isZero($p->amount))<tr><td>{{ $p->label }}</td><td class="text-right">@money($p->amount)</td></tr>@endif @endforeach
        <tr><td><strong>Total</strong></td><td class="text-right"><strong>@money($total)</strong></td></tr></tbody></table></td>
    @endforeach
</tr></table>
<p style="font-size:11pt; margin-top:12px"><strong>Net pay PKR @money($line->net)</strong><br>{{ \App\Support\AmountInWords::of($line->net, 'PKR') }}</p>
@if($run->isPosted())<p style="font-size:8pt">Paid so far: @money($unpaid[$line->id]['paid'])</p>@endif
@if(Money::isPositive($line->carried_forward))<p style="font-size:8pt">Deductions carried to the next month: @money($line->carried_forward)</p>@endif
@foreach($loans[$line->id] as $b)<p style="font-size:8pt; margin:2px 0">Still owed on {{ $b['label'] }}: @money($b['balance'])</p>@endforeach
<table style="width:100%; margin-top:60px; font-size:9pt; text-align:center"><tr>@foreach(['Prepared by', 'Approved by', 'Received by'] as $label)<td style="width:33%; padding:0 12px"><div style="border-top:1px solid #444; padding-top:4px">{{ $label }}</div></td>@endforeach</tr></table>
</div>
@endforeach
</body>
</html>
