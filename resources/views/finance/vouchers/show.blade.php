@extends('index')
@section('title', $voucher->number.' - TradeSyncERP')
@section('content')
@php use App\Services\Accounting\Money; $journal = in_array($voucher->type, ['JV', 'OB'], true); @endphp
<x-ts.page :title="$voucher->number" :crumbs="['Vouchers' => route('vouchers.index'), \App\Models\Voucher::TYPES[$voucher->type]]">
    <x-slot:actions>
        @if($voucher->purpose === 'general' && auth()->user()->can('vouchers.create'))<a class="btn btn-light-brand" href="{{ route('vouchers.create', ['type' => $voucher->type]) }}"><i class="feather-plus me-2"></i>New {{ $voucher->type === 'CONTRA' ? 'contra' : $voucher->type }}</a>@endif
        @if($sourceUrl)<a class="btn btn-light-brand" href="{{ $sourceUrl }}">Open related document</a>@endif
        <a class="btn btn-light-brand" href="{{ route('vouchers.print', $voucher) }}" target="_blank"><i class="feather-printer me-2"></i>Print</a>
        @if($voucher->isEditable() && auth()->user()->can('vouchers.edit'))<a class="btn btn-light-brand" href="{{ route('vouchers.edit', $voucher) }}">Edit</a>@endif
        @include('partials.document-actions', ['doc' => $voucher, 'type' => 'vouchers'])
        @if($mayDelete)<form method="POST" action="{{ route('vouchers.delete-selected') }}" data-once data-confirm="Delete {{ $voucher->number }} and its ledger entries for good? This can't be undone.">@csrf @method('DELETE')
            <input type="hidden" name="ids[]" value="{{ $voucher->id }}"><input type="hidden" name="one" value="1"><button class="btn btn-danger"><i class="feather-trash-2 me-2"></i>Delete</button></form>@endif
    </x-slot:actions>
    @include('partials.document-status', ['doc' => $voucher])
    <div class="card"><div class="card-body">
        <div class="row g-3 mb-3">
            <div class="col-6 col-md-3"><span class="text-muted d-block">Date</span>{{ $voucher->voucher_date->format('d M Y') }}</div>
            @if($voucher->account)<div class="col-6 col-md-3"><span class="text-muted d-block">{{ $voucher->type === 'CONTRA' ? 'From' : ($voucher->isReceipt() ? 'Received in' : 'Paid from') }}</span>{{ $voucher->account->account_name }}</div>@endif
            @if($voucher->toAccount)<div class="col-6 col-md-3"><span class="text-muted d-block">To</span>{{ $voucher->toAccount->account_name }}</div>@endif
            <div class="col-6 col-md-3"><span class="text-muted d-block">Amount</span><strong>{{ $voucher->currency }} @money($voucher->total)</strong>
                @if($voucher->currency !== 'PKR')<span class="text-muted">at {{ rtrim(rtrim($voucher->exchange_rate, '0'), '.') }}</span>@endif</div>
            @if($voucher->toAccount && $voucher->toAccount->currency !== $voucher->currency)<div class="col-6 col-md-3"><span class="text-muted d-block">Amount received</span>{{ $voucher->toAccount->currency }} @money($voucher->to_amount)</div>@endif
            @if($voucher->paid_to)<div class="col-6 col-md-3"><span class="text-muted d-block">{{ $voucher->isReceipt() ? 'Received from' : 'Paid to' }}</span>{{ $voucher->paid_to }}</div>@endif
            @if($voucher->cheque_no)<div class="col-6 col-md-3"><span class="text-muted d-block">Cheque / reference</span>{{ $voucher->cheque_no }}{{ $voucher->cheque_date ? ', '.$voucher->cheque_date->format('d M Y') : '' }}</div>@endif
            @if($voucher->narration)<div class="col-12"><span class="text-muted d-block">Description</span>{{ $voucher->narration }}</div>@endif
        </div>
        @if($voucher->lines->isNotEmpty())
        <div class="table-responsive"><table class="table table-sm mb-0">
            <thead><tr><th>Account</th><th>Related party</th><th>Description</th><th class="text-end">Debit</th><th class="text-end">Credit</th></tr></thead>
            <tbody>
            @foreach($voucher->lines as $line)
                <tr><td>{{ $line->ledgerAccount->label }}</td><td>{{ $line->party_type ? ($names["{$line->party_type}:{$line->party_id}"] ?? '—') : '—' }}</td><td>{{ $line->description ?? '—' }}</td>
                    @foreach(['debit', 'credit'] as $side)
                    <td class="text-end">@if(! Money::isZero($line->$side) || ! Money::isZero($line->{"base_$side"})){{ $line->currency }} @money($line->$side)
                        @if($line->currency !== 'PKR')<small class="text-muted d-block">PKR @money($line->{"base_$side"})</small>@endif @endif</td>
                    @endforeach
                </tr>
            @endforeach
            </tbody>
        </table></div>
        @endif
    </div></div>
    @include('partials.attachment-panel', ['attachEntity' => $voucher, 'attachEntityType' => 'vouchers', 'attachCardClass' => 'mb-4'])
</x-ts.page>
@endsection
