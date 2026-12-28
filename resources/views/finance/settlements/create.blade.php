@extends('index')
@php
    use App\Services\Accounting\Money;
    $customer = $side === 'customer'; $prefix = $customer ? 'receipts' : 'supplier-payments';
    $title = ['money' => $customer ? 'Receive money' : 'Pay supplier', 'apply_advance' => 'Use an advance', 'refund' => $customer ? 'Refund an advance' : 'Receive an advance back'][$kind];
    $foreign = $currency !== $base; $cash = $kind !== 'apply_advance';
@endphp
@section('title', $title.' - TradeSyncERP')
@section('content')
<x-ts.page :title="$title" :crumbs="[($customer ? 'Customer receipts' : 'Supplier payments') => route($prefix.'.index'), $title]">
    <form method="GET" class="card" id="partyForm"><div class="card-body pb-0"><div class="row align-items-end">
        <input type="hidden" name="kind" value="{{ $kind }}">
        <x-ts.field name="party_id" type="select" :label="$customer ? 'Customer' : 'Supplier'" :options="$parties" empty="— Choose —" :value="$party?->id" required col="col-md-5" />
        <x-ts.field name="currency" type="select" label="Currency" :options="$currencies" :value="$currency" col="col-6 col-md-3" />
        <div class="col-6 col-md-2 mb-3"><button class="btn btn-light-brand w-100">Show</button></div>
        @if($party)<div class="col-md-2 mb-3 text-muted">Unused advance<strong class="d-block text-dark">{{ $currency }} @money($advance)</strong></div>@endif
    </div></div></form>
    @if($party)
    <form method="POST" action="{{ route($prefix.'.store') }}" data-once>
        @csrf
        <input type="hidden" name="kind" value="{{ $kind }}"><input type="hidden" name="party_id" value="{{ $party->id }}"><input type="hidden" name="currency" value="{{ $currency }}">
        <div class="card"><div class="card-body"><div class="row">
            <x-ts.field name="settle_date" type="date" label="Date" :value="$today" required col="col-6 col-md-3 col-lg-2" />
            @if($cash)
            <x-ts.field name="account_id" type="select" :label="($kind === 'money') === $customer ? 'Received in' : 'Paid from'" :options="$accounts->mapWithKeys(fn ($a) => [$a->id => $a->account_name.' ('.$a->currency.')'])" empty="— Choose —" required col="col-md-5 col-lg-4" />
            <x-ts.field name="amount" type="money" :label="($kind === 'money' && $customer ? 'Amount the customer sent' : 'Amount').' ('.$currency.')'" required col="col-6 col-md-4 col-lg-3" data-in />
            @if($foreign)<x-ts.field name="exchange_rate" type="number" step="0.000001" min="0" label="Exchange rate" required col="col-6 col-md-3" :help="$base.' for one '.$currency.', before bank charges.'" />@endif
            @if($kind === 'money' && $customer)
            <x-ts.field name="withholding_tax" type="money" :label="'Tax withheld by the customer ('.$currency.')'" col="col-6 col-md-4 col-lg-3" data-in help="On top of the amount sent; we claim it back." />
            <x-ts.field name="deduction" type="money" :label="'Other deduction by the customer ('.$currency.')'" col="col-6 col-md-4 col-lg-3" data-in help="Only what the customer will never pay, not a rest still owed." />
            <x-ts.field name="deduction_account_id" type="select" label="Deduction goes to" :options="$deductionAccounts" :value="$defaultDeduction" col="col-md-4 col-lg-3" />
            @endif
            <x-ts.field name="bank_charges" type="money" label="Bank charges" col="col-6 col-md-4 col-lg-3" help="In the currency of the bank account." />
            @if($foreign)<x-ts.field name="bank_amount" type="money" :label="$base.' on the bank statement'" col="col-6 col-md-4 col-lg-3" help="Optional check against amount × rate and charges." />@endif
            <x-ts.field name="cheque_no" label="Cheque or reference no." col="col-6 col-md-4 col-lg-3" />
            <x-ts.field name="cheque_date" type="date" label="Cheque or reference date" col="col-6 col-md-4 col-lg-3" />
            @endif
            <x-ts.field name="remarks" label="Description" col="col-12" maxlength="1000" />
        </div></div></div>
        @if($kind !== 'refund')
        <div class="card"><div class="card-header"><h5 class="card-title">{{ $customer ? 'Unpaid invoices' : 'Unpaid bills' }} in {{ $currency }}</h5>
            @if($open->isNotEmpty())<button type="button" class="btn btn-sm btn-light-brand" data-fill-oldest>Fill oldest first</button>@endif</div>
        <div class="card-body p-0">
            @error('allocations')<div class="alert alert-danger m-3 mb-0">{{ $message }}</div>@enderror
            <div class="table-responsive"><table class="table mb-0">
            <thead><tr><th>Number</th><th>Date</th><th>Due date</th><th class="text-end">Total</th><th class="text-end">Still owed</th><th class="text-end" style="min-width:140px">Settle now</th></tr></thead>
            <tbody>
            @forelse($open as $d)
                <tr><td>{{ $d->number }}</td><td>{{ date('d M Y', strtotime($d->date)) }}</td><td>{{ $d->due_date ? date('d M Y', strtotime($d->due_date)) : '—' }}</td><td class="text-end">@money($d->total)</td><td class="text-end">@money($d->due)</td>
                    <td><input type="number" step="0.01" min="0" max="{{ $d->due }}" name="allocations[{{ $d->id }}]" class="form-control text-end @error('allocations.'.$d->id) is-invalid @enderror" data-alloc data-due="{{ $d->due }}"
                        value="{{ old('allocations.'.$d->id, $selected === $d->id ? $d->due : '') }}" aria-label="Settle {{ $d->number }}">@error('allocations.'.$d->id)<div class="invalid-feedback d-block">{{ $message }}</div>@enderror</td></tr>
            @empty <x-ts.empty :cols="6" :text="$kind === 'money' ? 'Nothing is owed. The whole amount will be kept as an advance.' : 'Nothing is owed.'" />
            @endforelse
            </tbody>
            <tfoot>
                <tr class="fw-bold"><td colspan="5" class="text-end">Matched</td><td class="text-end" data-sum="[data-alloc]">0.00</td></tr>
                @if($kind === 'money')<tr><td colspan="5" class="text-end">Not matched (kept as an advance)</td><td class="text-end" data-sum="[data-in]" data-sum-minus="[data-alloc]">0.00</td></tr>@endif
            </tfoot>
        </table></div></div></div>
        @endif
        <div class="d-flex gap-2 mb-4"><button class="btn btn-primary" type="submit">Save as draft</button><a class="btn btn-light-brand" href="{{ route($prefix.'.index') }}">Cancel</a></div>
    </form>
    @endif
</x-ts.page>
@endsection
@push('scripts')
<script>
(function () {
    document.querySelectorAll('#partyForm select').forEach(function (s) { s.addEventListener('change', function () { if (document.querySelector('#partyForm [name=party_id]').value) document.getElementById('partyForm').submit(); }); });
    var fill = document.querySelector('[data-fill-oldest]');
    if (fill) fill.addEventListener('click', function () {
        var P = window.tsFinance, left = 0n, limited = false;
        document.querySelectorAll('[data-in]').forEach(function (i) { left += P.paisa(i.value); limited = true; });
        if (!limited) left = P.paisa(@json((string) $advance));
        document.querySelectorAll('[data-alloc]').forEach(function (i) {
            var due = P.paisa(i.dataset.due), take = left < due ? left : due; left -= take;
            i.value = take > 0n ? (take / 100n) + '.' + String(take % 100n).padStart(2, '0') : '';
        });
        P.updateSums();
    });
})();
</script>
@endpush
