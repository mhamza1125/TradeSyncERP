{{-- Journal lines. Variables: $lines (with ledgerAccount), $names (PartyNames::forLines) --}}
@php use App\Services\Accounting\Money; $foreign = $lines->contains(fn ($l) => $l->currency !== 'PKR'); @endphp
<div class="table-responsive"><table class="table table-sm mb-0">
    <thead><tr><th>Account</th><th>Party</th><th>Description</th>@if($foreign)<th class="text-end">Foreign amount</th><th class="text-end">Rate</th>@endif<th class="text-end">Debit (PKR)</th><th class="text-end">Credit (PKR)</th></tr></thead>
    <tbody>
    @foreach($lines as $line)
        <tr>
            <td>{{ $line->ledgerAccount->label }}</td>
            <td>{{ $line->party_type ? ($names["{$line->party_type}:{$line->party_id}"] ?? '—') : '—' }}</td>
            <td>{{ $line->description ?? '—' }}</td>
            @if($foreign)
            <td class="text-end">{{ $line->currency === 'PKR' ? '' : $line->currency.' '.Money::format(Money::add($line->fc_debit, $line->fc_credit)) }}</td>
            <td class="text-end">{{ $line->currency === 'PKR' ? '' : rtrim(rtrim($line->exchange_rate, '0'), '.') }}</td>
            @endif
            <td class="text-end">{{ Money::isZero($line->debit) ? '' : Money::format($line->debit) }}</td>
            <td class="text-end">{{ Money::isZero($line->credit) ? '' : Money::format($line->credit) }}</td>
        </tr>
    @endforeach
    </tbody>
    <tfoot><tr class="fw-bold"><td colspan="{{ $foreign ? 5 : 3 }}">Total</td><td class="text-end">@money(Money::sum($lines->pluck('debit')))</td><td class="text-end">@money(Money::sum($lines->pluck('credit')))</td></tr></tfoot>
</table></div>
