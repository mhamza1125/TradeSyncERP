@extends('index')

@section('title', 'Currency: ' . $currency->currency_code . ' - TradeSyncERP')

@section('content')
<x-ts.page :title="$currency->currency_code . ' — ' . $currency->currency_name" :status="$currency->status ? 'Active' : 'Inactive'" :crumbs="['Currencies' => route('masters.currencies.index'), $currency->currency_code]">
    @can('currencies.edit')
    <x-slot:actions>
        <a href="{{ route('masters.currencies.edit', $currency) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
    </x-slot:actions>
    @endcan

    <div class="card"><div class="card-body">
        <x-ts.facts :items="[
            'Code' => $currency->currency_code,
            'Name' => $currency->currency_name,
            'Symbol' => $currency->symbol,
            'Exchange rate' => number_format($currency->exchange_rate, 4).' PKR',
            'Default currency' => $currency->is_default ? 'Yes' : 'No',
        ]" />
    </div></div>
</x-ts.page>
@endsection
