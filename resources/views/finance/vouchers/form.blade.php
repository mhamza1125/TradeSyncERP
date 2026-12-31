@extends('index')
@section('title', 'Voucher - TradeSyncERP')
@section('content')
@php
    $title = $type === 'EXPENSE' ? 'Expense' : \App\Models\Voucher::TYPES[$type];
    $journal = in_array($type, ['JV', 'OB'], true);
    $receipt = in_array($type, ['CRV', 'BRV'], true);
    $cheque = ! $journal && ! in_array($type, ['CPV', 'CRV'], true);
    $lines = old('lines', $voucher->lines->map(fn ($l) => ['ledger_account_id' => $l->ledger_account_id, 'party' => $l->party_type ? "{$l->party_type}:{$l->party_id}" : '',
        'description' => $l->description, 'amount' => \App\Services\Accounting\Money::add($l->debit, $l->credit), 'exchange_rate' => $l->exchange_rate,
        'debit' => \App\Services\Accounting\Money::isZero($l->debit) ? '' : $l->debit, 'credit' => \App\Services\Accounting\Money::isZero($l->credit) ? '' : $l->credit])->all());
    // Reloaded after an error, the request sends the party in two fields.
    // An exchange rate is asked for only when a chosen account is not in the base currency (finance.js, data-show-if).
    $anyForeign = $accounts->contains(fn ($a) => $a->currency !== $base);
    $lines = array_map(fn ($l) => $l + ['party' => empty($l['party_type']) ? '' : "{$l['party_type']}:{$l['party_id']}"], $lines ?: [[]]);
@endphp
<x-ts.page :title="$voucher->exists ? 'Edit '.$voucher->number : $title" :crumbs="['Vouchers' => route('vouchers.index'), $title]">
    <form data-base="{{ $base }}" method="POST" action="{{ $voucher->exists ? route('vouchers.update', $voucher) : route('vouchers.store') }}" data-once>
        @csrf @if($voucher->exists) @method('PUT') @endif
        <input type="hidden" name="type" value="{{ $type }}">
        <div class="card"><div class="card-body"><div class="row">
            <x-ts.field name="voucher_date" type="date" label="Date" :value="$voucher->voucher_date" required col="col-6 col-md-4 col-lg-2" />
            @if(! $journal)
            <x-ts.field name="account_id" type="select" :label="$type === 'CONTRA' ? 'From account' : ($receipt ? 'Received in' : 'Paid from')" :value="$voucher->account_id" required empty="— Choose —" :col="$cheque ? 'col-md-8 col-lg-3' : 'col-md-8 col-lg-4'"
                :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->account_name.' ('.$a->currency.')'])" :data-currencies="$accounts->pluck('currency', 'id')->toJson()" />
            @endif
            @if($type === 'CONTRA')
            <x-ts.field name="to_account_id" type="select" label="To account" :value="$voucher->to_account_id" required empty="— Choose —" col="col-md-6 col-lg-3"
                :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->account_name.' ('.$a->currency.')'])" :data-currencies="$accounts->pluck('currency', 'id')->toJson()" />
            <x-ts.field name="amount" type="money" label="Amount sent" :value="$voucher->exists ? $voucher->total : null" required col="col-6 col-md-3 col-lg-2" help="In the from account's currency." />
            @if($anyForeign)
            <x-ts.field name="to_amount" type="money" label="Amount received" :value="$voucher->to_amount" col="col-6 col-md-3 col-lg-2" help="In the receiving account's currency." data-show-if="differ" />
            <x-ts.field name="exchange_rate" type="number" step="0.000001" min="0" label="Exchange rate" :value="$voucher->currency !== $base ? $voucher->exchange_rate : null" col="col-6 col-md-4 col-lg-2" :help="$base.' for one unit of the from account.'" data-show-if="both-foreign" />
            @endif
            @elseif(! $journal)
            @if($anyForeign)
            <x-ts.field name="exchange_rate" type="number" step="0.000001" min="0" label="Exchange rate" :value="$voucher->currency !== $base ? $voucher->exchange_rate : null" col="col-6 col-md-4 col-lg-2" :help="$base.' for one unit of the account.'" data-show-if="foreign" />
            @endif
            <x-ts.field name="paid_to" :label="$receipt ? 'Received from' : 'Paid to'" :value="$voucher->paid_to" :col="$cheque ? 'col-md-8 col-lg-3' : 'col-md-8 col-lg-4'" data-paid-to
                help="Printed on the voucher. Filled in from the first line's party." />
            @endif
            @if($cheque)
            <x-ts.field name="cheque_no" label="Cheque or transfer ref." :value="$voucher->cheque_no" :required="$type === 'BPV'" col="col-6 col-md-4 col-lg-2"
                :help="match ($type) { 'EXPENSE' => 'Required from a bank. Once per bank.', 'BPV' => 'Used once per bank account.', default => 'Cheque, IBFT or RAAST ref.' }" />
            <x-ts.field name="cheque_date" type="date" label="Cheque date" :value="$voucher->cheque_date" col="col-6 col-md-4 col-lg-2" />
            @endif
            <x-ts.field name="narration" type="textarea" rows="1" label="Description" :value="$voucher->narration" :col="match (true) { $journal => 'col-lg-10', $type === 'CONTRA' => 'col-lg-6', $cheque => 'col-lg-10', default => 'col-12' }"
                placeholder="Optional. For example: Office rent for December 2026" help="Shown in the ledger and reports. Left empty, they show the line descriptions, or the account names, and the payee." />
        </div></div></div>

        @if($type !== 'CONTRA')
        <div class="card"><div class="card-header"><h5 class="card-title">Lines</h5>
            <button type="button" class="btn btn-sm btn-light-brand" data-add-row="#voucherLines"><i class="feather-plus me-1"></i>Add line</button></div>
        <div class="card-body p-0">
            <p class="text-muted small px-3 py-2 mb-0 border-bottom">Split the money over several accounts, one per line.
                <strong>Related party is a label only</strong>; to change someone's balance use
                @can('supplier-payments.create')<a href="{{ route('supplier-payments.create') }}">Supplier Payments</a>, @endcan
                @can('customer-payments.create')<a href="{{ route('receipts.create') }}">Customer Receipts</a>, @endcan
                @can('employee-loans.create')<a href="{{ route('employee-loans.create') }}">Loans &amp; Advances</a> @endcan
                or Payroll.</p>
            @error('lines')<div class="alert alert-danger m-3 mb-0">{{ $message }}</div>@enderror
            <div class="table-responsive"><table class="table mb-0" id="voucherLines" data-lines data-next="{{ count($lines) }}">
                <thead><tr><th style="min-width:220px">Account</th><th style="min-width:180px">Related party <small class="text-muted fw-normal">(reference only)</small></th><th style="min-width:160px">Description</th>
                    @if($journal)@if($type === 'OB' && $anyForeign)<th style="min-width:110px">Rate</th>@endif<th style="min-width:130px" class="text-end">Debit</th><th style="min-width:130px" class="text-end">Credit</th>
                    @else<th style="min-width:140px" class="text-end">Amount</th>@endif<th></th></tr></thead>
                <tbody>
                    @foreach($lines as $i => $line) @include('finance.vouchers._line', ['i' => $i, 'line' => $line]) @endforeach
                </tbody>
                <tfoot>
                    @if($journal)
                    <tr class="fw-bold"><td colspan="{{ $type === 'OB' && $anyForeign ? 4 : 3 }}">Total</td><td class="text-end" data-sum="[data-debit]">0.00</td><td class="text-end" data-sum="[data-credit]">0.00</td><td></td></tr>
                    <tr><td colspan="{{ $type === 'OB' && $anyForeign ? 4 : 3 }}" class="text-muted">{{ $type === 'OB' ? 'Difference, posted to opening balance equity (foreign accounts are converted when saved)' : 'Difference (goes to the opposite account below)' }}</td>
                        <td colspan="2" class="text-end" data-sum="[data-debit]" data-sum-minus="[data-credit]" @if($type === 'JV') data-sum-zero @endif>0.00</td><td></td></tr>
                    @else
                    <tr class="fw-bold"><td colspan="3">Total</td><td class="text-end" data-sum="[data-amount]">0.00</td><td></td></tr>
                    @endif
                </tfoot>
                <template data-row>@include('finance.vouchers._line', ['i' => '__i__', 'line' => []])</template>
            </table></div>
            @if($type === 'JV')
            <div class="border-top px-3 pt-3 pb-2"><div class="row">
                <x-ts.field name="balance_account_id" type="select" label="Opposite account" :options="$ledgers" empty="— I enter both sides myself —" col="col-md-6 col-lg-5" help="Enter one line above and choose the account for the other side here. The matching debit or credit is added when you save." />
            </div></div>
            @endif
        </div></div>
        @endif
        @include('partials.save-buttons', ['type' => 'vouchers', 'cancel' => $voucher->exists ? route('vouchers.show', $voucher) : route('vouchers.index')])
    </form>
</x-ts.page>
@endsection
