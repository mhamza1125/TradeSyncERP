@extends('index')

@section('title', 'Account: ' . $account->account_name . ' - TradeSyncERP')

@section('content')
<x-ts.page :title="$account->account_name" :status="$account->status ? 'Active' : 'Inactive'" :crumbs="['Accounts' => route('masters.accounts.index'), $account->account_name]">
    @can('accounts.edit')
    <x-slot:actions>
        <a href="{{ route('masters.accounts.edit', $account) }}" class="btn btn-primary"><i class="feather-edit-3 me-2"></i>Edit</a>
    </x-slot:actions>
    @endcan

    <div class="card"><div class="card-body">
        <x-ts.facts :items="[
            'Account name' => $account->account_name,
            'Type' => $account->account_type,
            'Bank' => optional($account->bank)->bank_name,
            'Currency' => $account->currency,
            'Balance' => \App\Services\Accounting\Money::format($balance),
        ]" />
    </div></div>
</x-ts.page>
@endsection
