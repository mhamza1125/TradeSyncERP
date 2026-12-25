@extends('index')
@section('title', 'Voucher - TradeSyncERP')
@section('content')
@php
    $title = $type === 'EXPENSE' ? 'Record expense' : \App\Models\Voucher::TYPES[$type];
    $journal = in_array($type, ['JV', 'OB'], true);
    $receipt = in_array($type, ['CRV', 'BRV'], true);
    $lines = old('lines', $voucher->lines->map(fn ($l) => ['ledger_account_id' => $l->ledger_account_id, 'party' => $l->party_type ? "{$l->party_type}:{$l->party_id}" : '',
        'description' => $l->description, 'amount' => \App\Services\Accounting\Money::add($l->debit, $l->credit), 'exchange_rate' => $l->exchange_rate,
        'debit' => \App\Services\Accounting\Money::isZero($l->debit) ? '' : $l->debit, 'credit' => \App\Services\Accounting\Money::isZero($l->credit) ? '' : $l->credit])->all());
    // Reloaded after an error, the request sends the party in two fields.
    $lines = array_map(fn ($l) => $l + ['party' => empty($l['party_type']) ? '' : "{$l['party_type']}:{$l['party_id']}"], $lines ?: array_fill(0, $journal ? 2 : 1, []));
@endphp
<x-ts.page :title="$voucher->exists ? 'Edit '.$voucher->number : $title" :crumbs="['Vouchers' => route('vouchers.index'), $title]">
    <form method="POST" action="{{ $voucher->exists ? route('vouchers.update', $voucher) : route('vouchers.store') }}" data-once>
        @csrf @if($voucher->exists) @method('PUT') @endif
        <input type="hidden" name="type" value="{{ $type }}">
        <div class="card"><div class="card-body"><div class="row">
            <x-ts.field name="voucher_date" type="date" label="Date" :value="$voucher->voucher_date" required col="col-md-3" />
            @if(! $journal)
            <x-ts.field name="account_id" type="select" :label="$type === 'CONTRA' ? 'From account' : ($receipt ? 'Received in' : 'Paid from')" :value="$voucher->account_id" required empty="— Choose —" col="col-md-5"
                :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->account_name.' ('.$a->currency.')'])" />
            @endif
            @if($type === 'CONTRA')
            <x-ts.field name="to_account_id" type="select" label="To account" :value="$voucher->to_account_id" required empty="— Choose —" col="col-md-4"
                :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->account_name.' ('.$a->currency.')'])" />
            <x-ts.field name="amount" type="money" label="Amount sent" :value="$voucher->exists ? $voucher->total : null" required col="col-md-3" help="In the currency of the from account." />
            <x-ts.field name="to_amount" type="money" label="Amount received" :value="$voucher->to_amount" col="col-md-3" help="Only when the currencies differ. The difference goes to exchange gain / loss." />
            <x-ts.field name="exchange_rate" type="number" step="0.000001" min="0" label="Exchange rate" :value="$voucher->currency !== $base ? $voucher->exchange_rate : null" col="col-md-3" :help="'Only when neither account is in '.$base.'.'" />
            @elseif(! $journal)
            <x-ts.field name="exchange_rate" type="number" step="0.000001" min="0" label="Exchange rate" :value="$voucher->currency !== $base ? $voucher->exchange_rate : null" col="col-md-4" :help="'Only for an account that is not in '.$base.'.'" />
            <x-ts.field name="paid_to" :label="$receipt ? 'Received from' : 'Paid to'" :value="$voucher->paid_to" col="col-md-4" />
            @endif
            @if(! $journal && $type !== 'CPV' && $type !== 'CRV')
            <x-ts.field name="cheque_no" label="Cheque or reference no." :value="$voucher->cheque_no" col="col-md-4" :help="$type === 'EXPENSE' ? 'For bank payments.' : null" />
            <x-ts.field name="cheque_date" type="date" label="Cheque or reference date" :value="$voucher->cheque_date" col="col-md-4" />
            @endif
            <x-ts.field name="narration" type="textarea" label="Description" :value="$voucher->narration" :required="$journal" col="col-12" />
        </div></div></div>

        @if($type !== 'CONTRA')
        <div class="card"><div class="card-header"><h5 class="card-title">Lines</h5>
            <button type="button" class="btn btn-sm btn-light-brand" data-add-row="#voucherLines"><i class="feather-plus me-1"></i>Add line</button></div>
        <div class="card-body p-0">
            @error('lines')<div class="alert alert-danger m-3 mb-0">{{ $message }}</div>@enderror
            <div class="table-responsive"><table class="table mb-0" id="voucherLines" data-lines data-next="{{ count($lines) }}">
                <thead><tr><th style="min-width:240px">Account</th><th style="min-width:200px">Customer, supplier or employee</th><th style="min-width:180px">Description</th>
                    @if($journal)@if($type === 'OB')<th style="min-width:110px">Rate</th>@endif<th style="min-width:130px" class="text-end">Debit</th><th style="min-width:130px" class="text-end">Credit</th>
                    @else<th style="min-width:140px" class="text-end">Amount</th>@endif<th></th></tr></thead>
                <tbody>
                    @foreach($lines as $i => $line) @include('finance.vouchers._line', ['i' => $i, 'line' => $line]) @endforeach
                </tbody>
                <tfoot>
                    @if($journal)
                    <tr class="fw-bold"><td colspan="{{ $type === 'OB' ? 4 : 3 }}">Total</td><td class="text-end" data-sum="[data-debit]">0.00</td><td class="text-end" data-sum="[data-credit]">0.00</td><td></td></tr>
                    <tr><td colspan="{{ $type === 'OB' ? 4 : 3 }}" class="text-muted">{{ $type === 'OB' ? 'Difference, posted to opening balance equity (foreign accounts are converted when saved)' : 'Difference (must be 0.00)' }}</td>
                        <td colspan="2" class="text-end" data-sum="[data-debit]" data-sum-minus="[data-credit]" @if($type === 'JV') data-sum-zero @endif>0.00</td><td></td></tr>
                    @else
                    <tr class="fw-bold"><td colspan="3">Total</td><td class="text-end" data-sum="[data-amount]">0.00</td><td></td></tr>
                    @endif
                </tfoot>
                <template data-row>@include('finance.vouchers._line', ['i' => '__i__', 'line' => []])</template>
            </table></div>
        </div></div>
        @endif
        <div class="d-flex gap-2 mb-4">
            <button class="btn btn-primary" type="submit">Save as draft</button>
            <a class="btn btn-light-brand" href="{{ $voucher->exists ? route('vouchers.show', $voucher) : route('vouchers.index') }}">Cancel</a>
        </div>
    </form>
</x-ts.page>
@endsection
