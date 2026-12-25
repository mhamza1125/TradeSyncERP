@extends('index')
@php $s = $settlement; $customer = $s->isCustomer(); $prefix = $customer ? 'receipts' : 'supplier-payments'; @endphp
@section('title', $s->voucher->number.' - TradeSyncERP')
@section('content')
<x-ts.page :title="$s->title().' '.$s->voucher->number" :crumbs="[($customer ? 'Customer receipts' : 'Supplier payments') => route($prefix.'.index'), $s->voucher->number]">
    <x-slot:actions>
        @can('vouchers.index')<a class="btn btn-light-brand" href="{{ route('vouchers.show', $s->voucher) }}">Open voucher</a><a class="btn btn-light-brand" href="{{ route('vouchers.print', $s->voucher) }}" target="_blank"><i class="feather-printer me-2"></i>Print</a>@endcan
        @include('partials.document-actions', ['doc' => $s->voucher, 'type' => 'vouchers'])
    </x-slot:actions>
    @include('partials.document-status', ['doc' => $s->voucher])
    <div class="card"><div class="card-body"><div class="row g-3">
        @foreach(array_filter([
            $customer ? 'Customer' : 'Supplier' => $s->partyName(),
            'Date' => $s->settle_date->format('d M Y'),
            'Amount' => $s->currency.' '.\App\Services\Accounting\Money::format($s->amount),
            'Exchange rate' => $s->currency !== $base && $s->account ? rtrim(rtrim($s->exchange_rate, '0'), '.') : null,
            'Tax withheld' => $s->withholding_tax > 0 ? $s->currency.' '.\App\Services\Accounting\Money::format($s->withholding_tax) : null,
            'Deduction' => $s->deduction > 0 ? $s->currency.' '.\App\Services\Accounting\Money::format($s->deduction) : null,
            'Kept as advance' => $s->advance > 0 ? $s->currency.' '.\App\Services\Accounting\Money::format($s->advance) : null,
            'Cash or bank account' => $s->account?->account_name,
            'Bank charges' => $s->bank_charges > 0 ? $s->account->currency.' '.\App\Services\Accounting\Money::format($s->bank_charges) : null,
            $s->isMoneyIn() ? 'Reached the account' : 'Left the account' => $s->account ? $s->account->currency.' '.\App\Services\Accounting\Money::format($s->bank_amount) : null,
            'Description' => $s->remarks,
        ]) as $label => $value)
        <div class="col-6 col-md-3"><span class="text-muted d-block">{{ $label }}</span>{{ $value }}</div>
        @endforeach
    </div></div></div>
    @if($s->allocations->isNotEmpty())
    <div class="card"><div class="card-header"><h5 class="card-title">Settles</h5></div><div class="card-body p-0"><div class="table-responsive"><table class="table mb-0">
        <thead><tr><th>Document</th><th class="text-end">Settled ({{ $s->currency }})</th><th class="text-end">Book value (PKR)</th></tr></thead>
        <tbody>@foreach($s->allocations as $a)<tr><td><a href="{{ route($customer ? 'customer-invoices.show' : 'supplier-bills.show', $a->document_id) }}">{{ $a->document?->documentLabel() ?? '—' }}</a></td><td class="text-end">@money($a->amount)</td><td class="text-end">@money($a->base_amount)</td></tr>@endforeach</tbody>
    </table></div></div></div>
    @endif
</x-ts.page>
@endsection
